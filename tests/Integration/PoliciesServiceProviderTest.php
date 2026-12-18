<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Orchestra\Testbench\TestCase;

/**
 * Comprueba la integración del paquete en una aplicación de Testbench.
 *
 * - getPackageProviders() lee la declaración de descubrimiento.
 * - testProviderRegistersDefaults() verifica el registro y la configuración.
 * - testTranslationsLoadInBothLocales() comprueba ambos catálogos.
 * - testConfigPublicationPreservesExistingFiles() comprueba la copia y su protección.
 */
final class PoliciesServiceProviderTest extends TestCase
{
    /**
     * Usa los proveedores declarados por el paquete raíz, ausente de vendor.
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        $manifest = file_get_contents(__DIR__ . '/../../composer.json');

        return json_decode($manifest, true, 512, JSON_THROW_ON_ERROR)['extra']['laravel']['providers'];
    }

    /**
     * Comprueba el arranque sin configuración publicada.
     */
    public function testProviderRegistersDefaults(): void
    {
        self::assertInstanceOf(
            PoliciesServiceProvider::class,
            $this->app->getProvider(PoliciesServiceProvider::class)
        );
        self::assertSame('policies', config('policies.translation_namespace'));
    }

    /**
     * Exige textos distintos para detectar el uso accidental del idioma de reserva.
     */
    public function testTranslationsLoadInBothLocales(): void
    {
        self::assertSame('Legal policies', __('policies::messages.title', [], 'en'));
        self::assertSame('Políticas legales', __('policies::messages.title', [], 'es'));
    }

    /**
     * Verifica que Artisan publique el archivo correcto y respete la personalización.
     */
    public function testConfigPublicationPreservesExistingFiles(): void
    {
        $target = config_path('policies.php');
        $options = ['--tag' => 'policies-config'];
        self::assertFileDoesNotExist($target);

        try {
            $this->artisan('vendor:publish', $options)->assertExitCode(0);
            self::assertFileEquals(__DIR__ . '/../../config/policies.php', $target);

            $custom = "<?php return ['translation_namespace' => 'legal'];";
            file_put_contents($target, $custom);
            $this->artisan('vendor:publish', $options)->assertExitCode(0);
            self::assertStringEqualsFile($target, $custom);
        } finally {
            // Evita que la copia publicada afecte al arranque de otras pruebas.
            if (is_file($target)) {
                unlink($target);
            }
        }
    }
}
