# Laravel Policies

[![Laravel 10.x](https://img.shields.io/badge/Laravel-10.x-red.svg)](https://laravel.com/docs/10.x)
[![Laravel 11.x](https://img.shields.io/badge/Laravel-11.x-red.svg)](https://laravel.com/docs/11.x)
[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)
[![PHP ^8.1](https://img.shields.io/badge/PHP-%5E8.1-777BB4.svg)](https://github.com/ahinest-labs/laravel-policies/blob/main/composer.json)

[![GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml)
[![Versión estable](https://img.shields.io/packagist/v/ahinest/laravel-policies.svg)](https://packagist.org/packages/ahinest/laravel-policies)
[![Descargas totales](https://img.shields.io/packagist/dt/ahinest/laravel-policies.svg)](https://packagist.org/packages/ahinest/laravel-policies)
[![Licencia MIT](https://img.shields.io/github/license/ahinest-labs/laravel-policies.svg)](https://github.com/ahinest-labs/laravel-policies/blob/main/LICENSE)

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

Laravel Policies permite publicar políticas legales en varios idiomas y registrar qué versión de un PDF aceptó o rechazó cada sujeto. Conserva el historial cuando se retira una aceptación o cambia el documento.

## Características

- Gestiona borradores en almacenamiento privado, verifica su integridad con SHA-256 y publica con vigencia inmediata o futura.
- Consulta la versión vigente por idioma y los requisitos pendientes de aceptación. Archiva o retira publicaciones sin perder su historial.
- Presenta los documentos con vistas Blade personalizables y ofrece descarga o visualización en el navegador.
- Integra el contrato, la fachada y los eventos de dominio o habilita los grupos necesarios de la [API REST](API.es.md).

> **Antes de desplegar**, revisa las rutas públicas. Los documentos vigentes son de lectura pública por defecto. Define `POLICIES_WEB_ENABLED=false` para deshabilitar estas rutas y reconstruye las cachés de configuración y rutas que utilices.

## Requisitos y compatibilidad

PHP `^8.1` con Fileinfo y Laravel 10–13. Laravel proporciona `illuminate/contracts`, `database`, `filesystem`, `http` y `support`. Usa PDO SQLite con claves foráneas activas o PDO MySQL para MariaDB con InnoDB. La tabla distingue la suite completa ejecutada localmente en SQLite de las 14 combinaciones validadas en GitHub Actions. Consulta los resultados en [Pruebas](#pruebas).

| Laravel local | PHP mínimo | PHP probado localmente | PHP validado en CI |
| --- | --- | --- | --- |
| 10.50.5 | 8.1 | 8.2.28, 8.3.37 | 8.1–8.3 |
| 11.57.2 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.4 |
| 12.77.0 | 8.2 | 8.2.28, 8.3.37 | 8.2–8.5 |
| 13.48.0 | 8.3 | 8.3.37 | 8.3–8.6 |

> **Aviso de seguridad.** El [soporte de seguridad de Laravel](https://laravel.com/docs/13.x/releases#support-policy) terminó el 4 de febrero de 2025 para Laravel 10 y el 12 de marzo de 2026 para Laravel 11. Las pruebas acreditan compatibilidad funcional. Composer bloquea la resolución ordinaria de esas versiones por vulnerabilidades conocidas. Las excepciones por identificador se limitan a CI aislada. No las traslades a tu aplicación.

## Instalación

```bash
composer require ahinest/laravel-policies
```

Laravel descubre `Ahinest\LaravelPolicies\Providers\PoliciesServiceProvider` automáticamente. Si el descubrimiento está desactivado, registra esta clase en `bootstrap/providers.php` (Laravel 11–13) o en el arreglo `providers` de `config/app.php` (Laravel 10).

El proveedor registra automáticamente las migraciones. Selecciona la base de datos de la aplicación antes de ejecutarlas. Revertir todas las migraciones del paquete elimina sus tablas y datos.

```bash
php artisan migrate
```

## Configuración

Para personalizar el espacio de nombres de las traducciones, publica el archivo de configuración.

```bash
php artisan vendor:publish --tag=policies-config
```

El comando crea `config/policies.php` y conserva el archivo si ya existe. Usa `translation_namespace` con una cadena única y no vacía. El valor predeterminado es `policies`. Si lo cambias, sustituye el prefijo anterior a `::` en las claves de traducción.

### Almacenamiento privado de PDF

| Clave | Variable de entorno | Predeterminado |
| --- | --- | --- |
| `policies.disk` | `POLICIES_DISK` | `local` |
| `policies.directory` | `POLICIES_DIRECTORY` | `policies` |
| `policies.max_size_kb` | `POLICIES_MAX_SIZE_KB` | `10240` (10 MiB) |

Usa un directorio exclusivo fuera de la raíz pública. Cada segmento admite letras ASCII, dígitos, guiones y guiones bajos. La aplicación debe autorizar el acceso y proteger el disco, incluidas las ACL de Windows. Conserva la configuración de los discos anteriores al cambiar de destino.

Para un almacenamiento compatible con S3, instala el [adaptador S3 de Laravel](https://laravel.com/docs/13.x/filesystem#s3-driver-configuration) en la aplicación. Define un disco privado en `config/filesystems.php` con el bucket, las credenciales, la región y el endpoint del proveedor. Asigna su nombre a `POLICIES_DISK`. El disco debe admitir consultas de existencia, escritura privada, lectura inmediata por stream y eliminación. El paquete no instala el adaptador. Para un endpoint local de MinIO, activa el direccionamiento por ruta cuando sea necesario. Mantén configurados los discos anteriores. Cada versión conserva su disco original. Reserva espacio temporal privado para una copia completa por descarga simultánea.

### Lectura pública

| Opción en `config/policies.php` | Variable de entorno | Predeterminado |
| --- | --- | --- |
| `web.enabled` | `POLICIES_WEB_ENABLED` | `true` |
| `web.prefix` | `POLICIES_WEB_PREFIX` | `policies` |
| `web.middleware` | — | `['web']` |
| `web.inline_pdf` | `POLICIES_WEB_INLINE_PDF` | `true` |

La aplicación puede sustituir la lista completa de middleware, incluso por un arreglo vacío. El grupo `web` no exige autenticación por sí solo. Añade los controles de acceso necesarios o desactiva todas las rutas web con `web.enabled`. Si utilizas cachés, ejecuta `php artisan config:cache` y después `php artisan route:cache` al cambiar la configuración. Comprueba que el prefijo y los nombres no colisionen con los de tu aplicación.

| Ruta predeterminada | Nombre estable |
| --- | --- |
| `GET /policies` | `policies.index` |
| `GET /policies/{code}/{locale}` | `policies.show` |
| `GET /policies/{code}/{locale}/pdf` | `policies.pdf` |
| `GET /policies/{code}/{locale}/download` | `policies.download` |

El listado muestra una versión vigente por política activa e idioma. Usa `/policies?locale=es` para filtrarlo. Sin coincidencias se muestra un listado vacío. La ficha y los PDF devuelven 404 si no hay una versión vigente para el código e idioma indicados. No se busca otro idioma. El idioma de los textos de la interfaz depende de Laravel.

Los códigos de letras ASCII, dígitos, guiones y guiones bajos se usan directamente. Para los demás, `PolicyCode::segment()` devuelve `~` y los bytes UTF-8 en hexadecimal minúsculo. Por ejemplo, `a/b` se representa como `~612f62`. Se conserva el código original. Usa siempre el método al construir enlaces desde Blade o al entregar la URL a tu frontend.

```blade
<a href="{{ route('policies.show', ['code' => \Ahinest\LaravelPolicies\Http\PolicyCode::segment($policy->code), 'locale' => 'en']) }}">
    {{ $policy->name }}
</a>
```

Publica las vistas con `php artisan vendor:publish --tag=policies-views`. Personaliza `layout.blade.php`, `index.blade.php`, `show.blade.php` y `metadata.blade.php` en `resources/views/vendor/policies`. Se pueden sustituir por separado. El listado recibe `$items`, la ficha recibe `$item` y `$inline`. Cada elemento contiene `title`, `type`, `locale`, `version`, `effectiveAt` y `route`. Usa por ejemplo `route('policies.download', $item['route'])`. Conserva el escape de Blade. Las vistas son autónomas y usan el espacio de traducciones configurado.

#### Visualización y descarga

Con `web.inline_pdf=false` se oculta el visor y la ruta `policies.pdf` devuelve 404. La descarga sigue disponible como adjunto. La vista integrada usa un `iframe` y depende del visor nativo y de la configuración del navegador. La validación básica y la huella no descartan contenido activo o malicioso. Si se deben visualizar documentos no confiables, utiliza un origen aislado sin las credenciales de la aplicación y evalúa los archivos antes de publicarlos.

El servidor abre el PDF privado una vez y comprueba tamaño y SHA-256 sobre una copia temporal que después transmite. Se necesita espacio temporal protegido por cada transferencia. Con discos remotos hay que leer el objeto completo antes del primer byte. No se generan enlaces al disco ni se implementan descargas parciales. Un documento ausente, alterado o ilegible devuelve 404 sin detalles de almacenamiento.

Se revisa la vigencia tras preparar la copia y al comenzar el envío. Si ya salieron las cabeceras, solo se puede interrumpir el cuerpo. No se pueden retirar bytes ya enviados ni copias guardadas. Respeta `Cache-Control: private, no-store` en proxies y CDN. `readDocument()` es una operación interna y no sustituye estos controles.

## API REST opcional

La [guía de la API](API.es.md) detalla las 26 rutas, sus parámetros, Gates, ejemplos para SPA y advertencias tras la confirmación. La API está deshabilitada por defecto. Con `POLICIES_API_ENABLED=true` se habilita el catálogo de versiones vigentes en `/api/policies`. Usa `POLICIES_API_PUBLIC_ENABLED=false` para excluirlo. Las rutas web conservan su propio interruptor.

Activa por separado `POLICIES_API_ACCEPTANCES_ENABLED` y `POLICIES_API_ADMIN_ENABLED`. Configura el middleware y el guard de tu aplicación. Ambos grupos requieren un sujeto autenticado persistido. La administración exige además un Gate explícito por operación. Reconstruye las cachés de configuración y rutas después de los cambios.

Las rutas personales ocultan borradores y publicaciones futuras sin historial propio con 404. Una versión que perdió vigencia conserva el 409 al aceptar o rechazar. Laravel recibe diagnósticos resumidos de los fallos internos capturados por el paquete. Revisa el contexto que añade el manejador de tu aplicación y restringe el acceso a los registros.

## Uso

Con la configuración predeterminada, ejecuta estas llamadas después del arranque de Laravel.

```php
config('policies.translation_namespace'); // 'policies'
__('policies::messages.title', [], 'en'); // 'Legal policies'
__('policies::messages.title', [], 'es'); // 'Políticas legales'
```

### Persistencia

Usa una sesión UTC en MariaDB (`+00:00`). Las fechas de publicación, vigencia y finalización se normalizan a UTC con precisión de segundos. Laravel puede usar otra zona horaria. Después de migrar, crea una política con un código de tu elección.

```php
use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Facades\Policies;

$api = app(PoliciesContract::class);
$policy = $api->createPolicy([
    'code' => 'site-terms',
    'name' => 'Site terms',
    'requires_acceptance' => true,
]);

Policies::find('site-terms')->is($policy); // true
$policy->versions()->count(); // 0
```

- `Policy` reserva su código único incluso después del borrado lógico.
- `PolicyVersion` es única por política, versión e idioma. Su estado inicial es `PolicyVersionStatus::Draft`. Solo almacena metadatos del documento.
- `PolicyAcceptance` conserva acciones repetidas mediante `PolicyAcceptanceAction`. Su relación `acceptable()` admite identificadores numéricos, UUID y ULID. El modelo del sujeto define su tipo de clave. Los metadatos JSON se recuperan como un arreglo.

Las claves foráneas impiden eliminar físicamente políticas con versiones y versiones con decisiones.

### Contrato y fachada

El proveedor registra `PoliciesManager` como instancia compartida de `PoliciesContract`. Inyecta el contrato en clases que Laravel resuelva o importa la fachada `Ahinest\LaravelPolicies\Facades\Policies`. Ambos accesos delegan en las mismas acciones. La aplicación autoriza cada operación, incluidas las consultas administrativas y la lectura de archivos.

`createPolicy()` exige `code` (1–100 caracteres) y `name` (1–255), sin espacios exteriores. Admite `description` (texto UTF-8 de hasta 65535 bytes o `null`) y los booleanos estrictos `is_active`, `requires_acceptance` y `requires_reacceptance`. Sus valores iniciales son `true`, `false` y `false`. `updatePolicy()` admite cambios parciales excepto `code`. Los atributos desconocidos, los tipos inválidos y los códigos ya reservados producen `InvalidArgumentException`. El índice único también protege frente a altas concurrentes, que pueden producir un error de base de datos.

`find()` y `all()` incluyen políticas inactivas. Usa `withTrashed: true` para incluir las eliminadas. Desactivar o eliminar lógicamente oculta la vigencia y deja sin pendientes a la política. Se conservan versiones, PDF y decisiones. Restaurar conserva la activación previa. Al volver a estar disponible, la política se evalúa con las fechas, los indicadores y el historial actuales. No se ofrece borrado físico de políticas.

### Firmas públicas

Los 27 métodos están disponibles en el contrato y en la fachada. `Model` es un sujeto Eloquent persistido. El contrato declara `mixed` para `readDocument()`. Su PHPDoc y la fachada precisan que devuelve un recurso de lectura (`resource`) que debes cerrar. Comprueba los permisos antes de abrirlo o entregar el contenido.

```text
createPolicy(array $attributes): Policy
updatePolicy(Policy $policy, array $attributes): Policy
deletePolicy(Policy $policy): void
restorePolicy(Policy $policy): Policy
find(string $code, bool $withTrashed = false): ?Policy
all(bool $withTrashed = false): Collection<int, Policy>

createDraft(int $policyId, string $title, string $version, string $locale, UploadedFile $file): PolicyVersion
replaceDraft(PolicyVersion $version, UploadedFile $file): PolicyVersion
deleteDraft(PolicyVersion $version): void
publish(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null): PolicyVersion
archive(PolicyVersion $version): PolicyVersion
withdrawVersion(PolicyVersion $version): PolicyVersion
verifyDocument(int $versionId): bool
readDocument(int $versionId): mixed

current(string $code, string $locale, ?DateTimeInterface $at = null): ?PolicyVersion
currentAll(?DateTimeInterface $at = null): Collection<int, PolicyVersion>
scheduled(?string $code = null, ?string $locale = null): Collection<int, PolicyVersion>
versions(string $code, ?string $locale = null): Collection<int, PolicyVersion>

accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
withdrawAcceptance(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
latestDecision(Model $subject, PolicyVersion $version): ?PolicyAcceptance
hasAccepted(Model $subject, PolicyVersion $version): bool
hasAcceptedCurrent(Model $subject, string $code, string $locale): bool
satisfiesRequirement(Model $subject, string $code, string $locale): bool
pending(Model $subject, string $locale): Collection<int, PolicyVersion>
acceptanceHistory(Model $subject, ?Policy $policy = null, ?PolicyVersion $version = null, ?PolicyAcceptanceAction $action = null): Collection<int, PolicyAcceptance>
```

### Documentos en borrador

Usa la política activa del ejemplo anterior y una carga autorizada `Illuminate\Http\UploadedFile` en `$upload`. Ejecuta las acciones fuera de cualquier transacción de base de datos existente. El ejemplo lee los primeros cinco bytes después de verificar la integridad.

```php
$draft = $api->createDraft($policy->id, 'Site terms', '1.0', 'en', $upload);

if ($api->verifyDocument($draft->id)) {
    $stream = $api->readDocument($draft->id);
    try {
        $header = fread($stream, 5); // %PDF-
    } finally {
        fclose($stream);
    }
}
```

Cada carga comprueba legibilidad, tamaño real (1 KB = 1024 bytes), MIME del contenido, cabecera PDF, posición de las referencias y marcador final. Esta comprobación básica puede admitir PDF maliciosos o defectuosos. La aplicación es responsable de cualquier análisis adicional. La ruta generada usa un UUID y un idioma normalizado, por ejemplo `es-mx` para `ES_MX`.

`verifyDocument($versionId)` compara el tamaño y la huella SHA-256 en el disco original. Devuelve `false` si el archivo falta o cambió. `readDocument($versionId)` abre otro stream sin verificarlo. Ciérralo después de usarlo. Para entregar bytes verificados utiliza las rutas PDF.

`replaceDraft($draft, $upload)` devuelve la versión actualizada. Usa esa instancia para los cambios posteriores. `deleteDraft($draft)` elimina la fila e intenta retirar el archivo. Ambas operaciones exigen una copia actual del borrador sin fecha de publicación ni historial de decisiones.

El almacenamiento y la base de datos no comparten una transacción atómica. El paquete intenta descartar la copia nueva si falla la persistencia y retira la anterior solo después de confirmar el cambio. Ante `DocumentCleanupException`, comprueba la versión guardada y concilia los archivos sin referencias antes de reintentar.

### Publicación y vigencia

Tras autorizar la operación, usa el borrador del ejemplo anterior. La política debe estar activa y sin borrado lógico. La publicación verifica el archivo y el SHA-256 bajo bloqueo de base de datos. Ejecuta estas acciones fuera de una transacción existente.

```php
$published = Policies::publish($draft);
$current = $api->current('site-terms', 'en');
$history = $api->versions('site-terms', 'en');
```

El ejemplo publica con vigencia inmediata. Para otro borrador, pasa un `DateTimeInterface` futuro como segundo argumento de `publish()`. La versión queda en estado `published` al publicarla y entra en vigor en `effective_at`. Se rechazan fechas anteriores y dos publicaciones con el mismo segundo de vigencia para la misma política e idioma. No se requiere un programador de tareas.

| Consulta del contrato | Resultado |
| --- | --- |
| `current($code, $locale, $at = null)` | Versión vigente o `null` en el instante indicado, por defecto ahora. |
| `currentAll($at = null)` | Como máximo una versión vigente por política e idioma. |
| `scheduled($code = null, $locale = null)` | Publicaciones futuras, primero la más próxima. |
| `versions($code, $locale = null)` | Todas las publicaciones, primero las más recientes, incluidos los estados terminales y las políticas inactivas o eliminadas. Restringe esta consulta administrativa. |

`archive($version)` exige una versión publicada que no esté vigente. `withdrawVersion($version)` permite retirar también una versión vigente. Ambas operaciones conservan el PDF, las fechas originales y las decisiones existentes. `archived` y `withdrawn` son definitivos. El archivo nunca es automático.

Prevalece la última entrada en vigor, independientemente del número de versión. Una cancelación previa al inicio conserva la anterior. Terminar una versión al entrar en vigor o después deja un intervalo sin vigencia hasta la próxima entrada. Las consultas por fecha usan la visibilidad actual de la política y devuelven el estado almacenado. No reconstruyen la activación histórica de la política ni fechas finales ausentes.

Usa las acciones para todas las transiciones. Las comprobaciones de instancia de Eloquent impiden editar o eliminar una versión publicada. Query Builder, las escrituras masivas, las operaciones silenciosas que omiten eventos y el SQL directo pueden eludir protecciones. Restringe el acceso directo a la base de datos y al disco. Ante un conflicto, vuelve a consultar la versión antes de decidir si reintentas la operación.

### Decisiones y requisitos de aceptación

Las consultas y el registro de decisiones comparan byte por byte el tipo polimórfico y el identificador del sujeto. Las diferencias de mayúsculas o acentos distinguen sujetos incluso si la intercalación del historial las ignora. La aplicación debe poder distinguir las claves en su propia tabla de sujetos. No se requiere migración ni conversión de claves.

La aplicación debe autorizar cada operación, identificar al sujeto mediante un modelo Eloquent persistido (`$subject`) y conservar la versión concreta que le presentó (`$published` del ejemplo anterior). Usa datos de confianza. Mantén estables las claves numéricas, UUID o ULID y los alias del mapa polimórfico de Eloquent. Ejecuta las acciones fuera de una transacción existente.

```php
use Ahinest\LaravelPolicies\DTOs\DecisionContext;

$context = new DecisionContext(metadata: ['source' => 'portal']);
$decision = $api->accept($subject, $published, $context);

$accepted = $api->hasAcceptedCurrent($subject, 'site-terms', 'en');
$pending = $api->pending($subject, 'en');
```

Si la versión sigue vigente, `$accepted` vale `true` y `$pending` excluye esa versión. La aceptación puede ser voluntaria. Registrar una aceptación o una retirada no determina automáticamente sus efectos legales.

`accept()`, `decline()` y `withdrawAcceptance()` devuelven una entrada `PolicyAcceptance` y reciben `($subject, $version, $context = null)`. `accept()` y `decline()` comprueban la vigencia después de bloquear la política y la versión en la conexión de escritura. Si cambió, lanzan `LogicException`. Vuelve a presentar el documento vigente antes de solicitar otra decisión. `withdrawAcceptance()` retira una aceptación efectiva de la versión indicada, incluso histórica.

Repetir la última acción del mismo sujeto y versión devuelve la fila original sin cambiar su contexto. Los reintentos de aceptación y rechazo también requieren vigencia. Tras una acción diferente se añade una entrada con hora UTC del servidor. InnoDB serializa los cambios por política. Ante un error de bloqueo, consulta de nuevo el estado antes de reintentar.

| Consulta del contrato | Resultado |
| --- | --- |
| `latestDecision($subject, $version)` | Última decisión de esa versión o `null`. |
| `hasAccepted($subject, $version)` | La última acción de esa versión es `accepted`. |
| `hasAcceptedCurrent($subject, $code, $locale)` | Aceptación explícita de la versión vigente. |
| `satisfiesRequirement($subject, $code, $locale)` | No hay un requisito pendiente para ese código e idioma. |
| `pending($subject, $locale)` | Versiones vigentes obligatorias pendientes con sus políticas cargadas en bloque. |
| `acceptanceHistory($subject, $policy = null, $version = null, $action = null)` | Historial por `recorded_at` e `id` descendentes. Combina filtros `Policy`, `PolicyVersion` y `PolicyAcceptanceAction`. |

Sin versión vigente, incluso si la política está inactiva o eliminada, `hasAcceptedCurrent()` devuelve falso y `satisfiesRequirement()` devuelve verdadero. Las políticas con `requires_acceptance` falso tampoco generan pendientes. Para las obligatorias se aplican los indicadores actuales.

- Con `requires_reacceptance` verdadero se exige aceptación explícita de la versión vigente.
- Con `requires_reacceptance` falso prevalece la decisión explícita más reciente sobre la vigente. Si falta, cuenta la última decisión de versiones anteriores de la misma política e idioma. Un rechazo o retirada posterior impide recuperar una aceptación más antigua. Se excluyen versiones futuras y no se crean aceptaciones implícitas en el historial.

`DecisionContext` recibe opcionalmente `ipAddress` (IPv4 o IPv6 válida), `userAgent` (UTF-8 de hasta 1024 bytes) y `metadata` (arreglo de hasta 8192 bytes de JSON). `policies.record_ip` (`POLICIES_RECORD_IP`) y `policies.record_user_agent` (`POLICIES_RECORD_USER_AGENT`) valen `false` por defecto. Activa cada opción con `true` solo si necesitas conservar ese dato. La acción recibe el contexto explícitamente. La API REST lo construye desde la petición según estas opciones. Los metadatos se guardan independientemente de ambas opciones. Selecciona solo campos necesarios y restringe el acceso al historial.

Las instancias persistidas de `PolicyAcceptance` impiden cambios y eliminaciones. Las inserciones directas omiten las reglas de registro. El SQL directo, las operaciones masivas y otras vías que omitan las protecciones del modelo pueden alterar el historial.

## Eventos de Laravel

Registra listeners por clase mediante `Illuminate\Support\Facades\Event::listen()`. Los eventos pertenecen a `Ahinest\LaravelPolicies\Events` y contienen valores de solo lectura. Las fechas son cadenas ISO 8601 en UTC. `effectiveAt` es `null` en borradores. Los eventos de decisiones omiten la identidad del sujeto y su contexto.

| Eventos | Propiedades |
| --- | --- |
| `PolicyCreated`, `PolicyUpdated`, `PolicyDeleted`, `PolicyRestored` | `policyId`, `code` |
| `PolicyVersionCreated`, `PolicyVersionUpdated`, `PolicyVersionDeleted`, `PolicyVersionPublished`, `PolicyVersionArchived`, `PolicyVersionWithdrawn` | `policyId`, `versionId`, `locale`, `version`, `effectiveAt` |
| `PolicyAccepted`, `PolicyDeclined`, `PolicyAcceptanceWithdrawn` | `policyId`, `versionId`, `acceptanceId`, `recordedAt` |

Las acciones abren su propia transacción. Invócalas fuera de transacciones externas. Emiten una vez tras confirmar el cambio, también al llamarlas directamente. Una reversión, un rechazo de la operación o un reintento sin cambios no emiten eventos de éxito. `PolicyDeclined` representa un rechazo registrado. Una publicación programada se notifica al publicarla. No hay un evento automático al entrar en vigor. Las escrituras directas por Eloquent o SQL omiten estos eventos del paquete.

La entrega es síncrona y no tiene garantía de entrega duradera. Un corte entre la confirmación y la emisión puede perder la notificación. Si falla un listener, `Ahinest\LaravelPolicies\Exceptions\EventDispatchException` conserva `event` y la causa en `getPrevious()`. El cambio está confirmado y otros listeners pueden haber actuado. Concilia los efectos antes de reintentar.

`DocumentCleanupException::$committed` vale `true` si falló la limpieza del PDF anterior tras confirmar el reemplazo o borrado. El evento se intenta entregar igualmente. Si también falla la entrega, `EventDispatchException::$cleanupFailure` contiene la excepción de limpieza. Con `committed` en `false` falló una compensación sin confirmación conocida. No hay evento de éxito. Revisa la base de datos y el disco antes de retirar archivos.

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

Las siete combinaciones locales de la tabla superaron las 95 pruebas de integración en SQLite (3.39.2 con PHP 8.2.28 y 3.54.1 con PHP 8.3.37). [GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml) completó las 14 combinaciones de la matriz, la integración y la concurrencia en MariaDB 10.11 y la comprobación de estilo.

Para MariaDB utiliza una instancia local desechable de la serie 10.11 con una base vacía `laravel_policies_test` y un usuario `policies_test` limitado a esa base. Define `POLICIES_TEST_MARIADB_PORT` y `POLICIES_TEST_MARIADB_PASSWORD` en el proceso de pruebas. Las conexiones usan UTC. Ejecuta la integración y las dos pruebas de bloqueo con esas variables.

```bash
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/Integration
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/MariaDB/PublicationLockTest.php
php vendor/bin/phpunit --fail-on-skipped --fail-on-empty-test-suite tests/MariaDB/AcceptanceLockTest.php
```

Con PHP 8.3.37 y Laravel 13.48.0 pasaron las 95 pruebas de integración en MariaDB 10.11.19 y las dos de concurrencia entre sesiones independientes. Estas últimas comprueban la protección de la publicación frente a cambios del borrador y el reintento idempotente de una decisión.

En aplicaciones aisladas de Laravel 10–13 con PHP 8.3.37 se instaló la distribución local sin las dependencias de desarrollo del paquete. Se comprobaron el descubrimiento del proveedor, las migraciones y su reversión, la publicación de configuración y vistas, el contrato y la fachada, las cachés de configuración y rutas, la web, la API, la entrega de un PDF y su aceptación. En Laravel 10 y 11 se partió de versiones de dependencias fijadas para pruebas de compatibilidad.

Una comprobación independiente con el adaptador S3 de Laravel y MinIO verificó acceso privado, reemplazo y limpieza de borradores, publicación, entrega HTTP y detección de objetos dañados o no disponibles. AWS S3 no se probó directamente.

## Seguridad y responsabilidades de la aplicación

- Autentica a los sujetos y autoriza cada operación. Las vistas web son públicas por defecto. La API REST requiere activación explícita.
- Protege la base de datos, el disco y las copias temporales. El SQL directo y las operaciones masivas pueden eludir las protecciones de Eloquent. La validación del PDF y SHA-256 no sustituyen el análisis de contenido malicioso.
- Implementa las interfaces de aceptación y retirada, los banners y el control de cookies. Define qué datos conservar, por cuánto tiempo y quién puede consultarlos. La aplicación es responsable del cumplimiento normativo. El paquete no lo garantiza automáticamente.

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
