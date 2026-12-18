<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Requests;

/**
 * Restringe la política a los campos editables de cada operación.
 *
 * - rules() separa filtros, creación y cambios parciales.
 */
final class PolicyRequest extends ApiRequest
{
    /**
     * El código solo forma parte del cuerpo de creación.
     */
    public function rules(): array
    {
        $editable = [
            'name' => 'sometimes|required|string|max:255',
            'description' => 'nullable|string',
            'is_active' => 'boolean',
            'requires_acceptance' => 'boolean',
            'requires_reacceptance' => 'boolean',
        ];

        return match ($this->route()->getActionMethod()) {
            'index' => [...$this->pagination(), 'code' => 'string|max:100', 'is_active' => 'boolean', 'with_trashed' => 'boolean'],
            'store' => [...$editable, 'code' => 'required|string|max:100', 'name' => 'required|string|max:255'],
            'update' => $editable,
            default => [],
        };
    }
}
