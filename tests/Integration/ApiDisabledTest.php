<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

/**
 * Comprueba los valores de fábrica de la API.
 *
 * - getPackageProviders() registra el proveedor.
 * - testDisabled() comprueba que la instalación solo publica rutas web.
 */
final class ApiDisabledTest extends TestCase
{
    /**
     * Carga la configuración sin sobrescribirla.
     */
    protected function getPackageProviders($app): array
    {
        return [PoliciesServiceProvider::class];
    }

    /**
     * La activación global tampoco habilita por defecto los grupos privados.
     */
    public function testDisabled(): void
    {
        self::assertFalse(config('policies.api.enabled'));
        self::assertFalse(config('policies.api.acceptances.enabled'));
        self::assertFalse(config('policies.api.admin.enabled'));
        self::assertTrue(config('policies.api.public.enabled'));
        self::assertTrue(Route::has('policies.index'));
        foreach (Route::getRoutes() as $route) {
            self::assertFalse(str_starts_with((string) $route->getName(), 'policies.api.'));
        }
    }
}
