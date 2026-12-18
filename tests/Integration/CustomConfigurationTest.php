<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Illuminate\Support\Facades\Route;
use Orchestra\Testbench\TestCase;

/**
 * Verifica la precedencia de la configuración de la aplicación.
 *
 * - getPackageProviders() incorpora el proveedor al arranque.
 * - defineEnvironment() simula una configuración personalizada.
 * - testCustomNamespaceIsUsed() comprueba la traducción en el espacio elegido.
 * - testWebOptions() comprueba la sustitución parcial de opciones y middleware.
 * - testPublishedViews() verifica las vistas publicables y conserva la personalización.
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
        $app['config']->set('policies.web.prefix', 'legal/docs');
        $app['config']->set('policies.web.middleware', ['consumer']);
    }

    /**
     * Comprueba que el proveedor conserve y utilice el valor configurado.
     */
    public function testCustomNamespaceIsUsed(): void
    {
        self::assertSame('legal', config('policies.translation_namespace'));
        self::assertSame('Políticas legales', __('legal::messages.title', [], 'es'));
    }

    /**
     * La aplicación puede definir su propio grupo sin heredar el middleware web.
     */
    public function testWebOptions(): void
    {
        self::assertTrue(config('policies.web.inline_pdf'));
        $route = Route::getRoutes()->getByName('policies.download');
        self::assertSame('legal/docs/{code}/{locale}/download', $route->uri());
        self::assertSame(['consumer'], $route->middleware());
        $this->get('/policies')->assertNotFound();
    }

    /**
     * Publica únicamente en el directorio de vistas vacío de la aplicación de prueba.
     */
    public function testPublishedViews(): void
    {
        $directory = resource_path('views/vendor/policies');
        $files = ['layout.blade.php', 'metadata.blade.php', 'index.blade.php', 'show.blade.php'];
        $options = ['--tag' => 'policies-views'];
        foreach ($files as $file) {
            self::assertFileDoesNotExist($directory . '/' . $file);
        }

        try {
            $this->artisan('vendor:publish', $options)->assertExitCode(0);
            foreach ($files as $file) {
                self::assertFileEquals(__DIR__ . '/../../resources/views/' . $file, $directory . '/' . $file);
            }
            file_put_contents($directory . '/show.blade.php', 'Vista personalizada');
            $this->artisan('vendor:publish', $options)->assertExitCode(0);
            self::assertStringEqualsFile($directory . '/show.blade.php', 'Vista personalizada');
        } finally {
            foreach ($files as $file) {
                if (is_file($directory . '/' . $file)) {
                    unlink($directory . '/' . $file);
                }
            }
        }
    }
}
