<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Controllers;

use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Http\Api\Requests\ApiRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Comparte la envoltura JSON y la adaptación de excepciones del dominio.
 *
 * - callAction() ejecuta la operación seleccionada por Laravel.
 * - data() envuelve el resultado explícito de la operación.
 * - page() limita la consulta antes de serializarla.
 */
abstract class ApiController
{
    /**
     * Intercepta también advertencias posteriores al commit antes del manejador de la aplicación.
     */
    public function callAction(string $method, array $parameters): Response
    {
        // El enrutador entrega los segmentos como texto. ApiResponse ya comprobó el rango.
        if (isset($parameters['id'])) {
            $parameters['id'] = (int) $parameters['id'];
        }

        try {
            return $this->{$method}(...array_values($parameters));
        } catch (Throwable $failure) {
            return ApiErrors::from($failure, operation: $method);
        }
    }

    /**
     * Evita depender de la envoltura global de recursos de la aplicación.
     */
    protected function data(JsonResource|array|null $data, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $data], $status);
    }

    /**
     * Conserva el orden y los filtros definidos por cada listado.
     *
     * @param class-string<JsonResource> $resource
     */
    protected function page(ApiRequest $request, Builder $query, string $resource): JsonResponse
    {
        $page = $query->paginate((int) $request->validated('per_page', 20), ['*'], 'page', (int) $request->validated('page', 1));

        return new JsonResponse([
            'data' => $resource::collection($page->getCollection()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }
}
