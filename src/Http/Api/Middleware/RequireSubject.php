<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Middleware;

use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Services\AcceptanceQueries;
use Closure;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege las rutas privadas incluso sin middleware del consumidor.
 *
 * - __construct() recibe el verificador de identidad y las capacidades de Laravel.
 * - handle() identifica al sujeto y exige la capacidad de la operación administrativa.
 */
final class RequireSubject
{
    /**
     * La aplicación mantiene el control del guard y de las autorizaciones.
     */
    public function __construct(private readonly AcceptanceQueries $queries, private readonly Gate $gate)
    {
    }

    /**
     * Una autorización global no suple la ausencia de la capacidad concreta.
     */
    public function handle(Request $request, Closure $next, ?string $ability = null): Response
    {
        $subject = $request->user();
        if (!$subject instanceof Model || !$subject instanceof Authenticatable || !$this->queries->persisted($subject)) {
            return ApiErrors::error(401);
        }
        if ($ability !== null && (!$this->gate->has($ability) || !$this->gate->forUser($subject)->allows($ability, [$request]))) {
            return ApiErrors::error(403);
        }
        $request->attributes->set(self::class, $subject);

        return $next($request);
    }
}
