<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

/**
 * Comprueba la autonomía de grupos y prefijos.
 *
 * - getPackageProviders() activa el proveedor.
 * - defineEnvironment() configura una API personal sin catálogo.
 * - testPrivateOnly() comprueba nombres y middleware.
 */
final class ApiConfigurationTest extends TestCase
{
    /**
     * Registra la integración habitual.
     */
    protected function getPackageProviders($app): array
    {
        return [PoliciesServiceProvider::class];
    }

    /**
     * Sustituye la lista de middleware y omite la administración.
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('policies.api', [
            'enabled' => true,
            'prefix' => 'v3/legal',
            'public' => ['enabled' => false],
            'acceptances' => ['enabled' => true, 'middleware' => ['auth:web']],
        ]);
    }

    /**
     * Las rutas web conservan su propio espacio de nombres.
     */
    public function testPrivateOnly(): void
    {
        self::assertTrue(Route::has('policies.index'));
        self::assertFalse(Route::has('policies.api.index'));
        self::assertFalse(Route::has('policies.api.admin.policies.index'));
        self::assertSame('/v3/legal/me/history', route('policies.api.me.history', [], false));
        $route = Route::getRoutes()->getByName('policies.api.me.history');
        self::assertContains('auth:web', $route->middleware());
        self::assertNotContains('api', $route->middleware());
        $this->get('/v3/legal/me/history')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->getJson('/v3/legal/admin/policies')->assertNotFound();
    }
}
