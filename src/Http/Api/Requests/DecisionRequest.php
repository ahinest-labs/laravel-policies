<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Requests;

use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Http\Api\Middleware\RequireSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RecursiveArrayIterator;
use RecursiveIteratorIterator;

/**
 * Separa las decisiones y filtros del sujeto verificado por la aplicación.
 *
 * - rules() define los campos de cada ruta personal.
 * - subject() recupera la instancia autenticada y comprobada.
 * - context() obtiene datos opcionales del transporte con las opciones de privacidad.
 */
final class DecisionRequest extends ApiRequest
{
    /**
     * El cliente no elige al sujeto ni la hora de registro.
     */
    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'pending' => ['locale' => 'required|string'],
            'history' => [
                ...$this->pagination(),
                'policy_id' => 'integer|min:1',
                'version_id' => 'integer|min:1',
                'action' => [Rule::enum(PolicyAcceptanceAction::class)],
            ],
            'show' => [],
            default => ['metadata' => 'nullable|array'],
        };
    }

    /**
     * Los atributos de servidor son independientes de los campos del formulario.
     */
    public function subject(): Model
    {
        return $this->attributes->get(RequireSubject::class);
    }

    /**
     * Reserva también en los metadatos los nombres de identidad y auditoría.
     */
    public function context(): DecisionContext
    {
        $metadata = $this->validated('metadata');
        $entries = new RecursiveIteratorIterator(new RecursiveArrayIterator($metadata ?? []), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($entries as $key => $value) {
            if (in_array($key, ['acceptable_type', 'acceptable_id', 'user_id', 'recorded_at', 'ip_address', 'user_agent'], true)) {
                throw new InvalidArgumentException('Clave de metadatos reservada.');
            }
        }

        return new DecisionContext(
            config('policies.record_ip') === true ? $this->ip() : null,
            config('policies.record_user_agent') === true ? $this->userAgent() : null,
            $metadata
        );
    }
}
