<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Integra la configuración, las traducciones y las migraciones en Laravel.
 *
 * - register() conserva los ajustes de la aplicación.
 * - boot() registra idiomas, migraciones y la publicación de la configuración.
 */
final class PoliciesServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__ . '/../../config/policies.php';

    /**
     * Completa las claves que la aplicación no haya definido.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG_PATH, 'policies');
    }

    /**
     * Registra los recursos una vez disponible la configuración combinada.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');

        $this->loadTranslationsFrom(
            __DIR__ . '/../../lang',
            $this->app['config']->get('policies.translation_namespace')
        );

        // Solo Artisan necesita conocer el destino de la copia publicable.
        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_PATH => config_path('policies.php'),
            ], 'policies-config');
        }
    }
}
