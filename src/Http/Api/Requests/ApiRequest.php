<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Aplica listas cerradas de campos y distingue filtros, JSON y cargas.
 *
 * - rules() declara los campos disponibles en cada operación.
 * - pagination() acota tamaño y desplazamiento.
 * - withValidator() rechaza entradas ajenas al contrato de transporte.
 */
abstract class ApiRequest extends FormRequest
{
    /**
     * El middleware de la ruta ya ha resuelto la autorización.
     */
    abstract public function rules(): array;

    /**
     * Límites compartidos por el historial y los listados administrativos.
     */
    protected function pagination(): array
    {
        return ['page' => 'integer|min:1|max:1000000', 'per_page' => 'integer|min:1|max:100'];
    }

    /**
     * No se mezclan parámetros de consulta con datos de escritura.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fields = $this->rules();
            if (array_diff_key($this->all(), $fields)) {
                $validator->errors()->add('request', 'unknown');
            }

            if ($this->isMethodSafe()) {
                return;
            }

            $multipart = isset($fields['file']);
            if ($this->query->count() > 0
                || ($multipart && !str_starts_with(strtolower($this->header('Content-Type', '')), 'multipart/form-data'))
                || (!$multipart && ($this->getContent() !== '' || $this->all() !== [])
                    && (!$this->isJson() || !is_object(json_decode($this->getContent()))))) {
                $validator->errors()->add('request', 'format');
            }
        });
    }
}
