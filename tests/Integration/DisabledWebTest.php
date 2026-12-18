<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

/**
 * Comprueba que las rutas sean opcionales desde el arranque.
 *
 * - getPackageProviders() registra el proveedor.
 * - defineEnvironment() desactiva la exposición pública.
 * - testDisabledRoutes() descarta nombres y rutas accesibles.
 */
final class DisabledWebTest extends TestCase
{
    /**
     * Carga el proveedor sin depender del descubrimiento.
     */
    protected function getPackageProviders($app): array
    {
        return [PoliciesServiceProvider::class];
    }

    /**
     * Simula una configuración parcial de la aplicación.
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('policies.web.enabled', false);
    }

    /**
     * Ninguna acción pública debe estar disponible ni siquiera para URLs conocidas.
     */
    public function testDisabledRoutes(): void
    {
        foreach (['index' => '', 'show' => '/terms/es', 'pdf' => '/terms/es/pdf', 'download' => '/terms/es/download'] as $name => $uri) {
            self::assertFalse(Route::has('policies.' . $name));
            $this->get('/policies' . $uri)->assertNotFound();
        }
    }
}
