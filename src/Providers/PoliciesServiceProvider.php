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
 * - boot() registra idiomas, migraciones, vistas, rutas y recursos publicables.
 */
final class PoliciesServiceProvider extends ServiceProvider
{
    private const CONFIG_PATH = __DIR__ . '/../../config/policies.php';
    private const VIEWS_PATH = __DIR__ . '/../../resources/views';

    /**
     * Comparte la implementación entre la inyección de dependencias y la fachada.
     */
    public function register(): void
    {
        $this->app->singleton(PoliciesContract::class, PoliciesManager::class);
        if (!$this->app->configurationIsCached()) {
            $defaults = require self::CONFIG_PATH;
            $config = $this->app['config'];
            $settings = array_replace($defaults, $config->get('policies', []));
            // Una lista de middleware del consumidor sustituye a la predeterminada, incluso si está vacía.
            $settings['web'] = array_replace($defaults['web'], $settings['web']);
            $settings['api'] = array_replace($defaults['api'], $settings['api']);
            foreach (['public', 'acceptances', 'admin'] as $group) {
                $settings['api'][$group] = array_replace($defaults['api'][$group], $settings['api'][$group]);
            }
            $config->set('policies', $settings);
        }
    }

    /**
     * Registra los recursos una vez disponible la configuración combinada.
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../../database/migrations');
        $this->loadViewsFrom(self::VIEWS_PATH, 'policies');

        $this->loadTranslationsFrom(
            __DIR__ . '/../../lang',
            $this->app['config']->get('policies.translation_namespace')
        );

        if ($this->app['config']->get('policies.web.enabled') === true) {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/web.php');
        }

        if ($this->app['config']->get('policies.api.enabled') === true) {
            $this->loadRoutesFrom(__DIR__ . '/../../routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([
                self::CONFIG_PATH => config_path('policies.php'),
            ], 'policies-config');
            $this->publishes([
                self::VIEWS_PATH => resource_path('views/vendor/policies'),
            ], 'policies-views');
        }
    }
}
