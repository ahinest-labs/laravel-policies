<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Events;

use Ahinest\LaravelPolicies\Models\PolicyVersion;

/**
 * Identifica el documento sin exponer la ubicación ni el contenido del PDF.
 *
 * - __construct() copia los identificadores, el idioma, la etiqueta y la vigencia.
 */
abstract class VersionEvent extends DomainEvent
{
    public readonly int $policyId;
    public readonly int $versionId;
    public readonly string $locale;
    public readonly string $version;
    public readonly ?string $effectiveAt;

    /**
     * La fecha es ISO 8601 en UTC y permanece nula para los borradores.
     */
    public function __construct(PolicyVersion $version)
    {
        $this->policyId = $version->policy_id;
        $this->versionId = $version->id;
        $this->locale = $version->locale;
        $this->version = $version->version;
        $this->effectiveAt = $version->effective_at?->toIso8601String();
    }
}
