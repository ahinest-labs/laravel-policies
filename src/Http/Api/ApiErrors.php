<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api;

use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Exceptions\EventDispatchException;
use Ahinest\LaravelPolicies\Http\HttpDiagnostics;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Traduce fallos sin enviar excepciones ni detalles de infraestructura.
 *
 * - from() clasifica fallos y reconoce las escrituras confirmadas.
 * - status() separa errores de cliente, conflictos y fallos internos.
 * - headers() conserva solo cabeceras aplicables al estado HTTP.
 * - error() construye una respuesta de error estable.
 * - message() localiza un código público.
 */
final class ApiErrors
{
    /**
     * Una advertencia posterior a la confirmación no debe provocar un reintento.
     */
    public static function from(Throwable $error, ?Response $rendered = null, string $operation = 'middleware'): JsonResponse
    {
        if ($error instanceof EventDispatchException || ($error instanceof DocumentCleanupException && $error->committed)) {
            $warnings = [];
            if ($error instanceof EventDispatchException) {
                $warnings[] = self::message('event_failed');
            }
            if ($error instanceof DocumentCleanupException || $error->cleanupFailure !== null) {
                $warnings[] = self::message('cleanup_failed');
            }

            if ($rendered === null) {
                HttpDiagnostics::report($operation . ' committed ' . implode(' ', array_column($warnings, 'code')));
            }

            return new JsonResponse(['data' => null, 'committed' => true, 'retryable' => false, 'warnings' => $warnings]);
        }

        $status = self::status($error);
        if ($status >= 500 && $rendered === null) {
            $reason = match (true) {
                $error instanceof DocumentCleanupException => 'compensation_failed',
                $error instanceof QueryException => 'database_failed',
                default => 'internal_error',
            };
            HttpDiagnostics::report($operation . ' ' . $status . ' ' . $reason);
        }

        $response = self::error($status);
        self::headers($response, $error, $rendered);

        return $response;
    }

    /**
     * Los conflictos de bloqueo e integridad esperados no requieren un diagnóstico interno.
     */
    private static function status(Throwable $error): int
    {
        if ($error instanceof QueryException) {
            $conflict = ($error->errorInfo[0] ?? null) === '40001'
                || in_array((int) ($error->errorInfo[1] ?? 0), [5, 6, 19, 1062, 1205, 1213], true);

            return $conflict ? 409 : 503;
        }

        return match (true) {
            $error instanceof AuthenticationException => 401,
            $error instanceof AuthorizationException => 403,
            $error instanceof ModelNotFoundException => 404,
            $error instanceof HttpExceptionInterface => $error->getStatusCode(),
            $error instanceof ValidationException, $error::class === InvalidArgumentException::class => 422,
            $error::class === LogicException::class => 409,
            $error instanceof RuntimeException => 503,
            default => 500,
        };
    }

    /**
     * El manejador puede completar las cabeceras de la excepción. JSON, caché y seguridad son propios.
     */
    private static function headers(JsonResponse $response, Throwable $error, ?Response $rendered): void
    {
        $allowed = match ($response->getStatusCode()) {
            401 => ['www-authenticate'],
            405 => ['allow'],
            429 => [
                'retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset',
                'ratelimit-limit', 'ratelimit-remaining', 'ratelimit-reset', 'ratelimit', 'ratelimit-policy',
            ],
            503 => ['retry-after'],
            default => [],
        };
        $headers = $error instanceof HttpExceptionInterface ? array_change_key_case($error->getHeaders()) : [];
        $headers = array_replace($headers, $rendered?->headers->all() ?? []);
        foreach ($allowed as $name) {
            foreach ((array) ($headers[$name] ?? []) as $value) {
                if ((is_string($value) || is_int($value)) && !preg_match('/[\x00-\x1f\x7f]/', (string) $value)) {
                    $response->headers->set($name, (string) $value, false);
                }
            }
        }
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
