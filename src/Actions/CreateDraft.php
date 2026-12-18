<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Events\PolicyVersionCreated;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\DocumentPath;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Crea una versión documental de una política activa.
 *
 * - __construct() recibe el almacenamiento y las reglas de ruta.
 * - execute() valida los datos y confirma la nueva versión en borrador.
 */
final class CreateDraft
{
    /**
     * Comparte las reglas de idioma con la generación de rutas.
     */
    public function __construct(private readonly PdfStorage $storage, private readonly DocumentPath $paths)
    {
    }

    /**
     * El disco y la huella proceden exclusivamente del documento almacenado.
     *
     * @throws LogicException Si el consumidor ya abrió una transacción.
     */
    public function execute(int $policyId, string $title, string $version, string $locale, UploadedFile $file): PolicyVersion
    {
        $connection = (new Policy())->getConnection();
        if ($connection->transactionLevel() !== 0) {
            throw new LogicException('La creación requiere una transacción propia.');
        }

        $title = trim($title);
        $version = trim($version);
        if ($title === '' || mb_strlen($title) > 255 || $version === '' || mb_strlen($version) > 50) {
            throw new InvalidArgumentException('Título o número de versión inválido.');
        }

        $locale = $this->paths->locale($locale);
        Policy::onWriteConnection()->where('is_active', true)->findOrFail($policyId);

        $persist = function (array $metadata) use ($connection, $policyId, $title, $version, $locale): PolicyVersion {
            return $connection->transaction(function () use ($policyId, $title, $version, $locale, $metadata) {
                // La política pudo desactivarse o eliminarse durante la transferencia.
                $policy = Policy::onWriteConnection()->where('is_active', true)->lockForUpdate()->findOrFail($policyId);
                $draft = $policy->versions()->make([
                    ...$metadata,
                    'title' => $title,
                    'version' => $version,
                    'locale' => $locale,
                    'status' => PolicyVersionStatus::Draft,
                ]);

                if (!$draft->save()) {
                    throw new RuntimeException('Se canceló la creación del borrador.');
                }

                return $draft;
            });
        };

        $draft = $this->storage->withUpload($policyId, $locale, $file, $persist);
        (new PolicyVersionCreated($draft))->dispatch();

        return $draft;
    }
}
