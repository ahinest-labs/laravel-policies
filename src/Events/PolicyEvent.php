<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Events;

use Ahinest\LaravelPolicies\Models\Policy;

/**
 * Identifica la política sin conservar una instancia mutable de Eloquent.
 *
 * - __construct() copia la identidad estable de la política.
 */
abstract class PolicyEvent extends DomainEvent
{
    public readonly int $policyId;
    public readonly string $code;

    /**
     * Mantiene el código disponible incluso después del borrado lógico.
     */
    public function __construct(Policy $policy)
    {
        $this->policyId = $policy->id;
        $this->code = $policy->code;
    }
}
