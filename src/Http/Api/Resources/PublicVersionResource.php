<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;

/**
 * Representa una versión vigente y los enlaces disponibles.
 *
 * - toArray() selecciona los atributos permitidos.
 */
final class PublicVersionResource extends JsonResource
{
    /**
     * Evita serializar relaciones y atributos añadidos por el consumidor.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->policy->code,
            'title' => $this->title,
            'locale' => $this->locale,
            'version' => $this->version,
            'effective_at' => $this->effective_at?->toIso8601String(),
            'links' => [
                'pdf' => config('policies.web.inline_pdf') === true && Route::has('policies.api.pdf')
                    ? route('policies.api.pdf', ['id' => $this->id]) : null,
                'download' => Route::has('policies.api.download') ? route('policies.api.download', ['id' => $this->id]) : null,
            ],
        ];
    }
}
