# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies provides Eloquent models and migrations for legal policies, document versions and a history of decisions by subject. It includes provider discovery, publishable configuration and translations. Version 1.0.0 has not been released.

This phase covers persistence only. PDF handling, publication and effective date rules, acceptance workflows, immutability of published versions and history, and HTTP endpoints are pending. The application remains responsible for consent screens, cookies and access control.

## Requirements and compatibility

PHP `^8.1` with `illuminate/support` and `illuminate/database` 10–13. Laravel provides both components. Use SQLite with foreign keys enabled or MariaDB with InnoDB. The table shows local infrastructure tests and the configured CI matrix. Persistence checks are listed under [Testing](#testing).

| Laravel | Minimum PHP | PHP tested locally | PHP configured in CI |
| --- | --- | --- | --- |
| 10.50.5 | 8.1 | 8.2.28, 8.3.37 | 8.1–8.3 |
| 11.57.2 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.4 |
| 12.77.0 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.5 |
| 13.48.0 | 8.3 | 8.3.37 | 8.3–8.6 |

> **Security warning.** Laravel 10 and 11 are outside security support. Composer blocks normal dependency resolution for these versions. Their isolated tests use exceptions for known advisories. Keep these exceptions out of consumer applications. GitHub Actions runs are pending.

## Local installation

In a Laravel 13 application with PHP 8.3, add this entry to the root `repositories` array in `composer.json`. Adjust the relative path. The alias identifies the local copy.

```json
{
    "type": "path",
    "url": "../laravel-policies",
    "options": {
        "symlink": false,
        "versions": { "ahinest/laravel-policies": "dev-main" }
    }
}
```

```bash
composer require ahinest/laravel-policies:dev-main
```

Laravel discovers `Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider` automatically. If discovery is disabled, register this class in `bootstrap/providers.php` (Laravel 11–13) or the `providers` array in `config/app.php` (Laravel 10).

The provider registers migrations automatically. Review pending migrations and run the following command on the intended database. Rolling back the package migrations deletes the three tables and their data.

```bash
php artisan migrate
```

## Configuration

To customize the translation namespace, publish the configuration file.

```bash
php artisan vendor:publish --tag=policies-config
```

This creates `config/policies.php` and preserves an existing file. Set `translation_namespace` to a unique, non-empty string. The default is `policies`. If you change it, replace the prefix before `::` in translation keys.

## Usage

With the default configuration, run these calls after Laravel boots.

```php
config('policies.translation_namespace'); // 'policies'
__('policies::messages.title', [], 'en'); // 'Legal policies'
__('policies::messages.title', [], 'es'); // 'Políticas legales'
```

### Persistence

Use UTC for the application, the MariaDB session (`+00:00`) and all timestamps supplied to the models. After migration, create a policy using a code of your choice.

```php
use Ahinest\LaravelPolicies\Models\Policy;

$policy = Policy::create(['code' => 'site-terms', 'name' => 'Site terms']);
$policy->versions()->count(); // 0
```

- `Policy` reserves its unique code even after soft deletion.
- `PolicyVersion` is unique per policy, version and locale. Its status defaults to `PolicyVersionStatus::Draft`. It stores document metadata only.
- `PolicyAcceptance` stores repeated actions using `PolicyAcceptanceAction`. Its `acceptable()` relation supports numeric IDs, UUIDs and ULIDs. The subject model defines its own key type. JSON metadata is returned as an array.

Foreign keys prevent physical deletion of policies with versions and versions with decisions.

## Testing

From the package root, use PHP 8.3 and Composer 2.11. Pint has its own dependencies.

```bash
composer validate --strict
composer install
composer check-platform-reqs
composer test
composer -d tools/pint install
composer lint
```

Persistence tests use in-memory SQLite by default. For MariaDB, use a disposable local instance with an empty `laravel_policies_test` database and a `policies_test` user restricted to that database. Set `POLICIES_TEST_MARIADB_PORT` and `POLICIES_TEST_MARIADB_PASSWORD` for the test process. Each test runs and rolls back migrations.

On PHP 8.3.37, persistence tests passed on SQLite 3.54.1 (Laravel 10.50.5 and 13.48.0) and MariaDB 10.11.19 (Laravel 13.48.0).

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
