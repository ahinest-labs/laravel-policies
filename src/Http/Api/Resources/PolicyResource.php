<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representa los campos administrativos de una política.
 *
 * - toArray() selecciona los atributos permitidos.
 */
final class PolicyResource extends JsonResource
{
    /**
     * Evita serializar relaciones y atributos añadidos por el consumidor.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'requires_acceptance' => $this->requires_acceptance,
            'requires_reacceptance' => $this->requires_reacceptance,
            'deleted_at' => $this->deleted_at?->toIso8601String(),
        ];
    }
}
