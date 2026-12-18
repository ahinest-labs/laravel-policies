<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

/**
 * Sujeto de prueba con clave UUID o ULID suministrada por la aplicación.
 */
final class StringSubject extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';
}
