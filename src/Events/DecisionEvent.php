<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Events;

use Ahinest\LaravelPolicies\Models\PolicyAcceptance;

/**
 * Referencia una entrada sin divulgar la identidad ni el contexto del sujeto.
 *
 * - __construct() copia las claves internas y el instante de registro.
 */
abstract class DecisionEvent extends DomainEvent
{
    public readonly int $versionId;
    public readonly int $acceptanceId;
    public readonly string $recordedAt;

    /**
     * La aplicación autoriza cualquier lectura adicional del historial.
     */
    public function __construct(public readonly int $policyId, PolicyAcceptance $decision)
    {
        $this->versionId = $decision->policy_version_id;
        $this->acceptanceId = $decision->id;
        $this->recordedAt = $decision->recorded_at->toIso8601String();
    }
}
