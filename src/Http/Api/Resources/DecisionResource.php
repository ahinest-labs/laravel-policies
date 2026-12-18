<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representa la decisión propia sin identidad ni datos de auditoría.
 *
 * - toArray() selecciona los atributos permitidos.
 */
final class DecisionResource extends JsonResource
{
    /**
     * Evita serializar relaciones y atributos añadidos por el consumidor.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version_id' => $this->policy_version_id,
            'action' => $this->action->value,
            'recorded_at' => $this->recorded_at?->toIso8601String(),
        ];
    }
}
