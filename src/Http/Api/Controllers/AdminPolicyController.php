<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Controllers;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Http\Api\Requests\PolicyRequest;
use Ahinest\LaravelPolicies\Http\Api\Resources\PolicyResource;
use Ahinest\LaravelPolicies\Models\Policy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Adapta las operaciones administrativas sobre políticas.
 *
 * - __construct() inyecta el contrato.
 * - index() filtra y pagina.
 * - store() registra una política.
 * - show() consulta una política por identidad.
 * - update() modifica atributos permitidos.
 * - destroy() solicita el borrado lógico.
 * - restore() recupera una política.
 * - policy() permite resolver también filas borradas.
 */
final class AdminPolicyController extends ApiController
{
    /**
     * Las escrituras pasan por las acciones del paquete.
     */
    public function __construct(private readonly PoliciesContract $policies)
    {
    }

    /**
     * Mantiene un orden estable aunque se repitan los nombres.
     */
    public function index(PolicyRequest $request): JsonResponse
    {
        $query = Policy::onWriteConnection()->orderBy('id');
        if ($request->boolean('with_trashed')) {
            $query->withTrashed();
        }
        foreach ($request->validated() as $key => $value) {
            if (in_array($key, ['code', 'is_active'], true)) {
                $query->where($key, $value);
            }
        }

        return $this->page($request, $query, PolicyResource::class);
    }

    /**
     * Solo la creación permite asignar un código.
     */
    public function store(PolicyRequest $request): JsonResponse
    {
        return $this->data(new PolicyResource($this->policies->createPolicy($request->validated())), 201);
    }

    /**
     * Incluye el instante de borrado si procede.
     */
    public function show(PolicyRequest $request, int $id): JsonResponse
    {
        return $this->data(new PolicyResource($this->policy($id)));
    }

    /**
     * Delega la actualización parcial.
     */
    public function update(PolicyRequest $request, int $id): JsonResponse
    {
        return $this->data(new PolicyResource($this->policies->updatePolicy($this->policy($id), $request->validated())));
    }

    /**
     * Conserva el historial y la reserva del código.
     */
    public function destroy(PolicyRequest $request, int $id): Response
    {
        $this->policies->deletePolicy($this->policy($id));

        return new Response('', 204);
    }

    /**
     * Recupera la misma identidad.
     */
    public function restore(PolicyRequest $request, int $id): JsonResponse
    {
        return $this->data(new PolicyResource($this->policies->restorePolicy($this->policy($id))));
    }

    /**
     * La autorización administrativa precede a esta consulta.
     */
    private function policy(int $id): Policy
    {
        return Policy::onWriteConnection()->withTrashed()->findOrFail($id);
    }
}
