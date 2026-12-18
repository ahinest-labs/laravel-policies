<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api;

use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Exceptions\EventDispatchException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Traduce fallos sin enviar excepciones ni detalles de infraestructura.
 *
 * - from() clasifica fallos y reconoce las escrituras confirmadas.
 * - error() construye una respuesta de error estable.
 * - message() localiza un código público.
 */
final class ApiErrors
{
    /**
     * Una advertencia posterior a la confirmación no debe provocar un reintento.
     */
    public static function from(Throwable $error): JsonResponse
    {
        if ($error instanceof EventDispatchException || ($error instanceof DocumentCleanupException && $error->committed)) {
            $warnings = [];
            if ($error instanceof EventDispatchException) {
                $warnings[] = self::message('event_failed');
            }
            if ($error instanceof DocumentCleanupException || $error->cleanupFailure !== null) {
                $warnings[] = self::message('cleanup_failed');
            }

            return new JsonResponse(['data' => null, 'committed' => true, 'retryable' => false, 'warnings' => $warnings]);
        }

        if ($error instanceof QueryException) {
            $conflict = ($error->errorInfo[0] ?? null) === '40001'
                || in_array((int) ($error->errorInfo[1] ?? 0), [5, 6, 19, 1062, 1205, 1213], true);

            return self::error($conflict ? 409 : 503);
        }

        return self::error(match (true) {
            $error instanceof AuthenticationException => 401,
            $error instanceof AuthorizationException => 403,
            $error instanceof ModelNotFoundException => 404,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            $error instanceof ValidationException, $error::class === InvalidArgumentException::class => 422,
            $error::class === LogicException::class => 409,
            $error instanceof RuntimeException => 503,
            default => 500,
        });
    }

    /**
     * No se incluyen valores ni nombres de campos arbitrarios del cliente.
     */
    public static function error(int $status): JsonResponse
    {
        $code = match ($status) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            422 => 'invalid_input',
            429 => 'rate_limited',
            503 => 'unavailable',
            default => 'request_failed',
        };

        return new JsonResponse(['error' => self::message($code)], $status);
    }

    /**
     * Las aplicaciones pueden cambiar el espacio de traducciones.
     */
    private static function message(string $code): array
    {
        return ['code' => $code, 'message' => __(config('policies.translation_namespace') . '::api.' . $code)];
    }
}
