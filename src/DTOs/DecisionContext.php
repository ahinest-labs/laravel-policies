<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\DTOs;

use InvalidArgumentException;

/**
 * Datos opcionales proporcionados por la aplicación, independientes del transporte.
 *
 * - __construct() valida la dirección y el agente antes de decidir si se guardan.
 */
final class DecisionContext
{
    /**
     * La acción limita los metadatos después de la serialización de Eloquent.
     *
     * @throws InvalidArgumentException Si algún dato es inválido o excede su límite.
     */
    public function __construct(
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
        public readonly ?array $metadata = null
    ) {
        if ($ipAddress !== null && filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException('La dirección IP no es válida.');
        }

        if ($userAgent !== null && (strlen($userAgent) > 1024 || !preg_match('//u', $userAgent))) {
            throw new InvalidArgumentException('El agente debe ser texto UTF-8 de hasta 1024 bytes.');
        }
    }
}
