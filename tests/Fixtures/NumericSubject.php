<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * Sujeto de prueba con clave autoincremental y sin autenticación.
 */
final class NumericSubject extends Model
{
    public $timestamps = false;
}
