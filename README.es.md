# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies ofrece modelos Eloquent y migraciones para políticas legales, versiones de documentos e historial de decisiones por sujeto. Incluye descubrimiento del proveedor, configuración publicable y traducciones. La versión 1.0.0 aún no se ha publicado.

Esta fase cubre solo la persistencia. Quedan pendientes la gestión de PDF, las reglas de publicación y vigencia, los procesos de aceptación, la inmutabilidad de versiones publicadas e historial y los endpoints HTTP. La aplicación conserva la responsabilidad sobre las pantallas de consentimiento, las cookies y el control de acceso.

## Requisitos y compatibilidad

PHP `^8.1` con `illuminate/support` e `illuminate/database` 10–13. Laravel proporciona ambos componentes. Usa SQLite con claves foráneas activas o MariaDB con InnoDB. La tabla recoge las pruebas locales de infraestructura y la matriz de CI configurada. Las verificaciones de persistencia figuran en [Pruebas](#pruebas).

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

El proveedor registra las migraciones automáticamente. Revisa las migraciones pendientes y ejecuta el siguiente comando en la base de datos prevista. Revertir las migraciones del paquete elimina las tres tablas y sus datos.

```bash
php artisan migrate
```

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

### Persistencia

Usa UTC en la aplicación, en la sesión de MariaDB (`+00:00`) y en las fechas que asignes a los modelos. Después de migrar, crea una política con un código de tu elección.

```php
use Ahinest\LaravelPolicies\Models\Policy;

$policy = Policy::create(['code' => 'site-terms', 'name' => 'Site terms']);
$policy->versions()->count(); // 0
```

- `Policy` reserva su código único incluso después del borrado lógico.
- `PolicyVersion` es única por política, versión e idioma. Su estado inicial es `PolicyVersionStatus::Draft`. Solo almacena metadatos del documento.
- `PolicyAcceptance` conserva acciones repetidas mediante `PolicyAcceptanceAction`. Su relación `acceptable()` admite identificadores numéricos, UUID y ULID. El modelo del sujeto define su tipo de clave. Los metadatos JSON se recuperan como un arreglo.

Las claves foráneas impiden eliminar físicamente políticas con versiones y versiones con decisiones.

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

Las pruebas de persistencia usan SQLite en memoria por defecto. Para MariaDB, usa una instancia local desechable con una base vacía `laravel_policies_test` y un usuario `policies_test` limitado a esa base. Define `POLICIES_TEST_MARIADB_PORT` y `POLICIES_TEST_MARIADB_PASSWORD` para el proceso de pruebas. Cada prueba ejecuta y revierte las migraciones.

Con PHP 8.3.37, las pruebas de persistencia pasaron en SQLite 3.54.1 (Laravel 10.50.5 y 13.48.0) y en MariaDB 10.11.19 (Laravel 13.48.0).

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
