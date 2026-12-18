<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Fallo de limpieza que requiere conciliar el disco con la base de datos.
 *
 * - __construct() conserva la ubicación y los errores de ambas operaciones.
 */
final class DocumentCleanupException extends RuntimeException
{
    public readonly bool $committed;

    /**
     * Si la operación original falló, su excepción sigue disponible como causa.
     */
    public function __construct(
        public readonly string $disk,
        public readonly string $path,
        public readonly Throwable $cleanupFailure,
        ?Throwable $operationFailure = null
    ) {
        $this->committed = $operationFailure === null;
        parent::__construct(
            $operationFailure === null
                ? 'Cambio confirmado. No se pudo retirar el documento anterior.'
                : 'Falló la operación y no se pudo completar la compensación.',
            0,
            $operationFailure ?? $cleanupFailure
        );
    }
}
