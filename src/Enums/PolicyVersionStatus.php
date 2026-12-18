<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Enums;

/**
 * Estados persistidos de una versión, sin reglas de transición.
 */
enum PolicyVersionStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
    case Withdrawn = 'withdrawn';
}
