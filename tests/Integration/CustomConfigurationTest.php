<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * Verifica la precedencia de la configuración de la aplicación.
 *
 * - getPackageProviders() incorpora el proveedor al arranque.
 * - defineEnvironment() simula una configuración personalizada.
 * - testCustomNamespaceIsUsed() comprueba la traducción en el espacio elegido.
 */
final class CustomConfigurationTest extends TestCase
{
    /**
     * Registra el proveedor de forma explícita como alternativa al descubrimiento.
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PoliciesServiceProvider::class];
    }

    /**
     * Establece la opción del consumidor antes del registro del proveedor.
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('policies.translation_namespace', 'legal');
    }

    /**
     * Comprueba que el proveedor conserve y utilice el valor configurado.
     */
    public function testCustomNamespaceIsUsed(): void
    {
        self::assertSame('legal', config('policies.translation_namespace'));
        self::assertSame('Políticas legales', __('legal::messages.title', [], 'es'));
    }
}
