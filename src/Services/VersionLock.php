<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Closure;
use LogicException;

/**
 * Coordina la escritura del documento y los cambios de estado de una versión.
 *
 * - run() bloquea primero la política y después la versión en una transacción propia.
 */
final class VersionLock
{
    /**
     * Usa la copia recibida solo para identificar el documento esperado.
     *
     * @template T
     * @param Closure(PolicyVersion, Policy): T $operation Recibe las filas persistidas bajo bloqueo.
     * @return T
     */
    public function run(PolicyVersion $expected, Closure $operation): mixed
    {
        $connection = (new PolicyVersion())->getConnection();
        if ($connection->transactionLevel() !== 0) {
            throw new LogicException('El cambio de versión requiere una transacción propia.');
        }

        return $connection->transaction(function () use ($expected, $operation) {
            $policy = Policy::onWriteConnection()->withTrashed()->lockForUpdate()
                ->findOrFail($expected->getRawOriginal('policy_id'));
            $current = PolicyVersion::onWriteConnection()->lockForUpdate()
                ->findOrFail($expected->getRawOriginal('id'));

            // La ubicación cambia incluso cuando el reemplazo tiene el mismo contenido.
            foreach (['policy_id', 'locale', 'title', 'version', 'disk', 'file_path', 'file_size', 'checksum'] as $key) {
                if ((string) $expected->getRawOriginal($key) !== (string) $current->getRawOriginal($key)) {
                    throw new LogicException('La versión cambió. Vuelve a consultarla.');
                }
            }

            return $operation($current, $policy);
        });
    }
}
