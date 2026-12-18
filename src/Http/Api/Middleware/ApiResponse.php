<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Middleware;

use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Http\PublicVersions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Delimita el tratamiento HTTP a las rutas de la API.
 *
 * - handle() exige JSON para errores y evita almacenar las respuestas.
 */
final class ApiResponse
{
    /**
     * Laravel puede haber convertido la excepción del middleware o del Form Request en respuesta.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');
        try {
            $id = $request->route('id');
            $response = $id !== null && (string) (int) $id !== $id ? ApiErrors::error(404) : $next($request);
            if (($response->exception ?? null) instanceof Throwable) {
                // La canalización de Laravel ya remitió esta excepción al manejador.
                $response = ApiErrors::from($response->exception, $response);
            }
        } catch (Throwable $failure) {
            $response = ApiErrors::from($failure);
        }

        $response->headers->set('Cache-Control', PublicVersions::CACHE_CONTROL);
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
