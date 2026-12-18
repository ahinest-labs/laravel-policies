# Arquitectura de Laravel Policies

## Integración disponible en la fase 1

Composer carga `Ahinest\LaravelPolicies\` desde `src/`. Laravel descubre `Providers\PoliciesServiceProvider` mediante `extra.laravel.providers`. La única dependencia de ejecución además de PHP es `illuminate/support`, que aporta la clase base del proveedor. La aplicación Laravel aporta el contenedor, la configuración, el traductor y Artisan.

1. `register()` combina `config/policies.php` con las opciones de la aplicación mediante `mergeConfigFrom`. El valor del consumidor tiene prioridad.
2. `boot()` asocia `lang/` al espacio de traducciones indicado por `policies.translation_namespace`. El valor por defecto es `policies`. Laravel selecciona el idioma y gestiona el idioma de reserva.
3. En consola, la etiqueta `policies-config` permite copiar la configuración al directorio de configuración de la aplicación. La instalación y el arranque no publican archivos por sí solos.

La clave `policies::messages.title` está disponible en español e inglés con el espacio predeterminado. Al cambiarlo se debe actualizar el prefijo en las llamadas al traductor.

## Alcance aprobado para fases posteriores

Se prevén tres modelos. `Policy` identificará una política legal y su tipo. `PolicyVersion` representará una versión del documento, su publicación y vigencia. `PolicyAcceptance` registrará la decisión de un usuario para una versión concreta. Los motores objetivo son SQLite y MariaDB.

El [plan de trabajo](ROADMAP.md) reserva el almacenamiento PDF, la integridad e inmutabilidad, las decisiones de los usuarios y la integración web y REST para fases posteriores. La fase actual no necesita conexión a base de datos ni disco de documentos.

La aplicación consumidora conserva la responsabilidad sobre banners y bloqueo de cookies, interfaces de aceptación, restricciones de acceso, editores HTML, generación de textos legales y paneles administrativos completos.
