<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

/**
 * Aísla la persistencia de las conexiones habituales de la aplicación.
 *
 * - getPackageProviders() registra el proveedor del paquete.
 * - defineEnvironment() selecciona el motor de pruebas y UTC.
 * - setUp() ejecuta las migraciones y programa su reversión.
 * - createPolicy() crea un tipo sin requisitos de aceptación.
 * - createVersion() guarda los datos de una versión de ejemplo.
 * - assertIntegrityViolation() exige un error de integridad de la base de datos.
 */
abstract class PersistenceTestCase extends TestCase
{
    /**
     * Deja que el proveedor registre la ruta de migraciones.
     *
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [PoliciesServiceProvider::class];
    }

    /**
     * Usa SQLite en memoria salvo que se indique un puerto local dedicado a MariaDB.
     */
    protected function defineEnvironment($app): void
    {
        $port = getenv('POLICIES_TEST_MARIADB_PORT');
        $app['config']->set('app.timezone', 'UTC');
        $app['config']->set('database.default', 'policies_test');
        $app['config']->set('database.connections.policies_test', $port === false ? [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'foreign_key_constraints' => true,
        ] : [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => $port,
            'database' => 'laravel_policies_test',
            'username' => 'policies_test',
            'password' => getenv('POLICIES_TEST_MARIADB_PASSWORD'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'timezone' => '+00:00',
            'strict' => true,
        ]);
    }

    /**
     * Comprueba que no haya tablas previas y revierte solo el lote de la prueba.
     */
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['policies', 'policy_versions', 'policy_acceptances'] as $table) {
            self::assertFalse(Schema::hasTable($table));
        }

        $this->artisan('migrate')->assertExitCode(0);
        $this->beforeApplicationDestroyed(function (): void {
            $this->artisan('migrate:rollback')->assertExitCode(0);

            foreach (['policy_acceptances', 'policy_versions', 'policies'] as $table) {
                self::assertFalse(Schema::hasTable($table));
            }
        });
    }

    /**
     * Usa un código libre para evitar depender de un catálogo.
     */
    protected function createPolicy(string $code = 'custom-policy'): Policy
    {
        return Policy::create(['code' => $code, 'name' => 'Condiciones generales']);
    }

    /**
     * Registra únicamente metadatos ficticios, sin acceder al sistema de archivos.
     */
    protected function createVersion(Policy $policy, string $locale = 'es', string $version = '1.0'): PolicyVersion
    {
        return $policy->versions()->create([
            'title' => 'Condiciones generales',
            'version' => $version,
            'locale' => $locale,
            'disk' => 'local',
            'file_path' => 'policies/terms.pdf',
            'file_size' => 4294967296,
            'checksum' => str_repeat('a', 64),
        ]);
    }

    /**
     * Distingue una restricción incumplida de un error de sintaxis o de conexión.
     */
    protected function assertIntegrityViolation(callable $operation): void
    {
        try {
            $operation();
            self::fail('La base de datos permitió una operación que viola la integridad.');
        } catch (QueryException $exception) {
            self::assertSame('23000', (string) $exception->getCode());
        }
    }
}
