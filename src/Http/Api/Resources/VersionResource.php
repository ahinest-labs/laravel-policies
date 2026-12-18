<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representa una versión sin rutas ni huellas documentales.
 *
 * - toArray() selecciona los atributos permitidos.
 */
final class VersionResource extends JsonResource
{
    /**
     * Evita serializar relaciones y atributos añadidos por el consumidor.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'policy_id' => $this->policy_id,
            'title' => $this->title,
            'version' => $this->version,
            'locale' => $this->locale,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toIso8601String(),
            'effective_at' => $this->effective_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
        ];
    }
}
