<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Fixtures;

use Illuminate\Foundation\Auth\User;

/**
 * Sujeto autenticable de prueba con clave textual definida por la aplicación.
 */
final class ApiUser extends User
{
    public $timestamps = false;
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id'];
}
