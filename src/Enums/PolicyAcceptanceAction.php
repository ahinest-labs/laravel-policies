<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Enums;

/**
 * Acciones que puede representar una entrada del historial.
 */
enum PolicyAcceptanceAction: string
{
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Withdrawn = 'withdrawn';
}
