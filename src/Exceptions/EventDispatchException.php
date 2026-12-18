<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Exceptions;

use Ahinest\LaravelPolicies\Events\DomainEvent;
use RuntimeException;
use Throwable;

/**
 * La escritura se confirmó y falló la entrega posterior a Laravel.
 *
 * - __construct() distingue el error de entrega de un fallo adicional de limpieza.
 */
final class EventDispatchException extends RuntimeException
{
    /**
     * Conserva la causa para que el consumidor pueda conciliar los efectos de sus listeners.
     */
    public function __construct(
        public readonly DomainEvent $event,
        Throwable $failure,
        public readonly ?DocumentCleanupException $cleanupFailure = null
    ) {
        parent::__construct('Cambio confirmado. Falló la entrega del evento.', 0, $failure);
    }
}
