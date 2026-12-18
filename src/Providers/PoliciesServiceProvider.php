<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Providers;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Services\PoliciesManager;
use Illuminate\Support\ServiceProvider;

/**
 * Integra la configuración, las traducciones y las migraciones en Laravel.
 *
 * - register() vincula el contrato y conserva los ajustes de la aplicación.
 * - boot() registra idiomas, migraciones y la publicación de la configuración.
 */
final class PoliciesServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__ . '/../../config/policies.php';

    /**
     * Comparte la implementación entre la inyección de dependencias y la fachada.
     */
    public function register(): void
    {
        $this->app->singleton(PoliciesContract::class, PoliciesManager::class);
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
