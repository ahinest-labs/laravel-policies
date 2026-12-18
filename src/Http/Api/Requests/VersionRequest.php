<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Requests;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Illuminate\Validation\Rule;

/**
 * Limita el transporte de borradores y transiciones.
 *
 * - rules() reserva la fecha de vigencia para publicación y el PDF para cargas.
 */
final class VersionRequest extends ApiRequest
{
    /**
     * La acción conserva la validación del contenido y tamaño del PDF.
     */
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'index' => [...$this->pagination(), 'locale' => 'string', 'status' => [Rule::enum(PolicyVersionStatus::class)]],
            'store' => [
                'title' => 'required|string|max:255',
                'version' => 'required|string|max:50',
                'locale' => 'required|string',
                'file' => 'required|file',
            ],
            'replace' => ['file' => 'required|file'],
            'publish' => ['effective_at' => ['string', 'date', 'regex:/\A\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:Z|[+-]\d\d:\d\d)\z/']],
            default => [],
        };
    }
}
