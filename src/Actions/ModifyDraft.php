<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Illuminate\Http\UploadedFile;
use LogicException;
use RuntimeException;

/**
 * Cambia documentos únicamente en borradores sin publicación ni historial.
 *
 * - __construct() recibe el almacenamiento privado.
 * - replace() sustituye el archivo tras verificar la versión actual.
 * - delete() elimina el registro antes de retirar el archivo.
 * - current() valida el estado persistido y detecta copias obsoletas.
 */
final class ModifyDraft
{
    /**
     * Delega la escritura, verificación y compensación al almacenamiento.
     */
    public function __construct(private readonly PdfStorage $storage)
    {
    }

    /**
     * Devuelve una instancia actualizada. La anterior deja de ser válida para modificaciones.
     */
    public function replace(PolicyVersion $version, UploadedFile $file): PolicyVersion
    {
        $original = $this->current($version);
        $persist = function (array $metadata) use ($original): PolicyVersion {
            return $original->getConnection()->transaction(function () use ($original, $metadata) {
                $draft = $this->current($original, true);
                if (!$draft->update($metadata)) {
                    throw new RuntimeException('Se canceló la actualización del borrador.');
                }

                return $draft;
            });
        };

        $draft = $this->storage->withUpload($original->policy_id, $original->locale, $file, $persist);

        // La limpieza posterior al commit nunca debe compensar el documento recién confirmado.
        $this->storage->removeUnreferenced($original->disk, $original->file_path);

        return $draft;
    }

    /**
     * Conserva el archivo si falla la eliminación del registro o su confirmación.
     */
    public function delete(PolicyVersion $version): void
    {
        $original = $this->current($version);
        $original->getConnection()->transaction(function () use ($original): void {
            if (!$this->current($original, true)->delete()) {
                throw new RuntimeException('Se canceló la eliminación del borrador.');
            }
        });

        $this->storage->removeUnreferenced($original->disk, $original->file_path);
    }

    /**
     * Relee la fila antes de la carga y bajo bloqueo al confirmar el cambio.
     *
     * @throws LogicException Si el documento cambió o la versión ya no admite modificaciones.
     */
    private function current(PolicyVersion $version, bool $lock = false): PolicyVersion
    {
        $query = PolicyVersion::onWriteConnection();
        if ($lock) {
            $query->lockForUpdate();
        } elseif ($query->getConnection()->transactionLevel() !== 0) {
            throw new LogicException('La modificación requiere una transacción propia.');
        }

        $current = $query->findOrFail($version->getRawOriginal('id'));
        if ($current->status !== PolicyVersionStatus::Draft || $current->published_at !== null
            || $current->acceptances()->exists()) {
            throw new LogicException('Solo se permiten borradores sin publicación ni historial.');
        }

        // Cada reemplazo recibe una ruta nueva, incluso si ambos PDF son idénticos.
        foreach (['disk', 'file_path', 'policy_id', 'locale'] as $attribute) {
            if ((string) $version->getRawOriginal($attribute) !== (string) $current->getRawOriginal($attribute)) {
                throw new LogicException('El borrador cambió. Vuelve a consultar la versión.');
            }
        }

        return $current;
    }
}
