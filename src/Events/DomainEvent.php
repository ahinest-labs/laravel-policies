<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Events;

use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Exceptions\EventDispatchException;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * Delimita la entrega de eventos nativos después de una operación confirmada.
 *
 * - dispatch() distingue errores de entrega y limpieza de una reversión.
 */
abstract class DomainEvent
{
    /**
     * Las acciones invocan este método al salir de la transacción y de la compensación de cargas.
     *
     * @internal
     * @throws EventDispatchException Si falla la entrega, conservando también el posible fallo de limpieza.
     * @throws DocumentCleanupException Si solo falló la limpieza posterior a la confirmación.
     */
    final public function dispatch(?DocumentCleanupException $cleanupFailure = null): void
    {
        try {
            Event::dispatch($this);
        } catch (Throwable $failure) {
            throw new EventDispatchException($this, $failure, $cleanupFailure);
        }

        if ($cleanupFailure !== null) {
            throw $cleanupFailure;
        }
    }
}
