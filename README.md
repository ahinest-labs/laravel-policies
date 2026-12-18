# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies is a package for legal policies in Laravel applications. The current development version provides provider discovery, publishable configuration and translations. Version 1.0.0 has not been released.

PDF storage, versioning, publication, acceptance records and HTTP endpoints are planned for later phases. The application remains responsible for consent screens, cookies and access control.

## Requirements and compatibility

PHP `^8.1` and `illuminate/support` 10–13. The effective PHP minimum depends on the Laravel version. No database is required in this phase.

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

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
