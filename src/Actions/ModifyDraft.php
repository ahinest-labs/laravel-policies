<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Events\PolicyVersionDeleted;
use Ahinest\LaravelPolicies\Events\PolicyVersionUpdated;
use Ahinest\LaravelPolicies\Events\VersionEvent;
use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Ahinest\LaravelPolicies\Services\VersionLock;
use Illuminate\Http\UploadedFile;
use LogicException;
use RuntimeException;

/**
 * Cambia documentos únicamente en borradores sin publicación ni historial.
 *
 * - __construct() recibe el almacenamiento privado.
 * - replace() sustituye el archivo tras verificar la versión actual.
 * - delete() elimina el registro antes de retirar el archivo.
 * - finish() notifica el cambio confirmado aunque falle la limpieza posterior.
 * - current() detecta copias obsoletas antes de transferir archivos.
 * - assertEditable() valida el estado persistido y la ausencia de historial.
 */
final class ModifyDraft
{
    /**
     * Delega la escritura, verificación y compensación al almacenamiento.
     */
    public function __construct(private readonly PdfStorage $storage, private readonly VersionLock $lock = new VersionLock())
    {
    }

    /**
     * Devuelve una instancia actualizada. La anterior deja de ser válida para modificaciones.
     */
    public function replace(PolicyVersion $version, UploadedFile $file): PolicyVersion
    {
        $original = $this->current($version);
        $persist = function (array $metadata) use ($original): PolicyVersion {
            return $this->lock->run($original, function (PolicyVersion $draft) use ($metadata) {
                $this->assertEditable($draft);
                if (!$draft->update($metadata)) {
                    throw new RuntimeException('Se canceló la actualización del borrador.');
                }

                return $draft;
            });
        };

        $draft = $this->storage->withUpload($original->policy_id, $original->locale, $file, $persist);

        $this->finish($original, new PolicyVersionUpdated($draft));

        return $draft;
    }

    /**
     * Conserva el archivo si falla la eliminación del registro o su confirmación.
     */
    public function delete(PolicyVersion $version): void
    {
        $original = $this->current($version);
        $this->lock->run($original, function (PolicyVersion $draft): void {
            $this->assertEditable($draft);
            if (!$draft->delete()) {
                throw new RuntimeException('Se canceló la eliminación del borrador.');
            }
        });

        $this->finish($original, new PolicyVersionDeleted($original));
    }

    /**
     * La limpieza del documento anterior y la entrega se realizan fuera de la compensación de cargas.
     */
    private function finish(PolicyVersion $original, VersionEvent $event): void
    {
        $cleanup = null;
        try {
            $this->storage->removeUnreferenced($original->disk, $original->file_path);
        } catch (DocumentCleanupException $failure) {
            $cleanup = $failure;
        }

        $event->dispatch($cleanup);
    }

    /**
     * Relee la fila antes de transferir un documento nuevo.
     *
     * @throws LogicException Si el documento cambió o la versión ya no admite modificaciones.
     */
    private function current(PolicyVersion $version): PolicyVersion
    {
        $query = PolicyVersion::onWriteConnection();
        if ($query->getConnection()->transactionLevel() !== 0) {
            throw new LogicException('La modificación requiere una transacción propia.');
        }

        $current = $query->findOrFail($version->getRawOriginal('id'));
        $this->assertEditable($current);

        // Cada reemplazo recibe una ruta nueva, incluso si ambos PDF son idénticos.
        foreach (['disk', 'file_path', 'policy_id', 'locale'] as $attribute) {
            if ((string) $version->getRawOriginal($attribute) !== (string) $current->getRawOriginal($attribute)) {
                throw new LogicException('El borrador cambió. Vuelve a consultar la versión.');
            }
        }

        return $current;
    }

    /**
     * Repite el control bajo bloqueo para cubrir cambios durante la transferencia.
     */
    private function assertEditable(PolicyVersion $current): void
    {
        if ($current->status !== PolicyVersionStatus::Draft || $current->published_at !== null
            || $current->effective_at !== null || $current->ended_at !== null
            || $current->acceptances()->useWritePdo()->exists()) {
            throw new LogicException('Solo se permiten borradores sin publicación ni historial.');
        }
    }
}
