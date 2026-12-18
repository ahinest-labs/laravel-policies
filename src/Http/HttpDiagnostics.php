<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http;

use Throwable;

/**
 * Informa de fallos capturados por el paquete sin transmitir la excepción original.
 *
 * - report() envía solo categorías internas al manejador de Laravel.
 */
final class HttpDiagnostics
{
    /**
     * El mensaje se construye con códigos fijos, sin entradas HTTP, modelos, rutas ni causas encadenadas.
     */
    public static function report(string $category): void
    {
        try {
            report('Laravel Policies HTTP - ' . $category);
        } catch (Throwable) {
            // El fallo del manejador no debe cambiar la respuesta ni volver a invocar al propio manejador.
            return;
        }
    }
}
