# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies es un paquete para políticas legales en aplicaciones Laravel. La versión en desarrollo ofrece descubrimiento del proveedor, configuración publicable y traducciones. La versión 1.0.0 aún no se ha publicado.

El almacenamiento de PDF, el versionado, la publicación, el registro de aceptaciones y los endpoints HTTP quedan para fases posteriores. La aplicación conserva la responsabilidad sobre las pantallas de consentimiento, las cookies y el control de acceso.

## Requisitos y compatibilidad

PHP `^8.1` e `illuminate/support` 10–13. El mínimo efectivo de PHP depende de la versión de Laravel. Esta fase no requiere base de datos.

| Laravel | PHP mínimo | PHP probado localmente | PHP configurado en CI |
| --- | --- | --- | --- |
| 10.50.5 | 8.1 | 8.2.28, 8.3.37 | 8.1–8.3 |
| 11.57.2 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.4 |
| 12.77.0 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.5 |
| 13.48.0 | 8.3 | 8.3.37 | 8.3–8.6 |

> **Aviso de seguridad.** Laravel 10 y 11 ya no reciben soporte de seguridad. Composer bloquea la resolución normal de estas versiones. Sus pruebas aisladas utilizan excepciones para avisos conocidos. Evita trasladar esas excepciones a las aplicaciones consumidoras. La ejecución en GitHub Actions está pendiente.

## Instalación local

En una aplicación Laravel 13 con PHP 8.3, añade esta entrada al arreglo `repositories` de `composer.json`. Ajusta la ruta relativa. El alias identifica la copia local.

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

Laravel descubre `Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider` automáticamente. Si el descubrimiento está desactivado, registra esta clase en `bootstrap/providers.php` (Laravel 11–13) o en el arreglo `providers` de `config/app.php` (Laravel 10).

## Configuración

Para personalizar el espacio de nombres de las traducciones, publica el archivo de configuración.

```bash
php artisan vendor:publish --tag=policies-config
```

El comando crea `config/policies.php` y conserva el archivo si ya existe. Usa `translation_namespace` con una cadena única y no vacía. El valor predeterminado es `policies`. Si lo cambias, sustituye el prefijo anterior a `::` en las claves de traducción.

## Uso

Con la configuración predeterminada, ejecuta estas llamadas después del arranque de Laravel.

```php
config('policies.translation_namespace'); // 'policies'
__('policies::messages.title', [], 'en'); // 'Legal policies'
__('policies::messages.title', [], 'es'); // 'Políticas legales'
```

## Pruebas

Desde la raíz del paquete, usa PHP 8.3 y Composer 2.11. Pint tiene sus propias dependencias.

```bash
composer validate --strict
composer install
composer check-platform-reqs
composer test
composer -d tools/pint install
composer lint
```

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
