# Arquitectura de Laravel Policies

## Integración con Laravel

Composer carga `Ahinest\LaravelPolicies\` desde `src/`. Laravel descubre `Providers\PoliciesServiceProvider` mediante `extra.laravel.providers`. El proveedor usa `illuminate/support`. Eloquent y las migraciones requieren `illuminate/database`. Laravel proporciona ambos componentes.

1. `register()` combina `config/policies.php` con las opciones de la aplicación si la configuración no está en caché. Los valores del consumidor tienen prioridad y `web`, `api` y sus grupos admiten sustituciones parciales. La lista de middleware se reemplaza completa.
2. `boot()` asocia `lang/` al espacio de traducciones indicado por `policies.translation_namespace`. El valor por defecto es `policies`. Laravel selecciona el idioma y gestiona el idioma de reserva.
3. En consola, las etiquetas `policies-config` y `policies-views` permiten copiar la configuración y las vistas respectivamente. La instalación y el arranque no publican archivos por sí solos.

La clave `policies::messages.title` está disponible en español e inglés con el espacio predeterminado. Al cambiarlo se debe actualizar el prefijo en las llamadas al traductor.

## Validación de compatibilidad

Las fases técnicas 0 a 7.3 están aprobadas. El [workflow definitivo de GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml) completó satisfactoriamente las 14 combinaciones de SQLite, el trabajo de MariaDB 10.11 y la comprobación de estilo. La [matriz](../.github/workflows/tests.yml) resuelve cada fila por separado. Las versiones exactas de Laravel, Testbench y PHPUnit de la tabla corresponden a las siete ejecuciones locales.

| Laravel local | PHP validado en CI | PHP ejecutado localmente | Testbench | PHPUnit |
| --- | --- | --- | --- | --- |
| 10.50.5 | 8.1, 8.2, 8.3 | 8.2.28, 8.3.37 | 8.41.1 | 10.5.67 |
| 11.57.2 | 8.2, 8.3, 8.4 | 8.2.28, 8.3.37 | 9.20.1 | 11.5.58 |
| 12.77.0 | 8.2, 8.3, 8.4, 8.5 | 8.2.28, 8.3.37 | 10.14.1 | 11.5.58 |
| 13.48.0 | 8.3, 8.4, 8.5, 8.6 | 8.3.37 | 11.4.1 | 12.5.50 |

La suite usa SQLite en memoria por defecto. En el trabajo de MariaDB 10.11, Laravel 13 y PHP 8.3, cada conexión emplea PDO MySQL y una sesión en UTC (`+00:00`). Las dos pruebas de bloqueo abren una segunda conexión a la misma base InnoDB. Se invocan por separado para que una prueba omitida o una selección vacía provoque un fallo. Las mediciones de rendimiento y la integración con MinIO se mantienen fuera de estos trabajos.

Laravel 10 y 11 carecen de soporte de seguridad. La [política de las pruebas antiguas](CODING_STANDARDS.md#laravel-10-y-11) limita las excepciones por identificador a la resolución en CI aislada y conserva visibles los avisos durante la auditoría.

Las cuatro aplicaciones consumidoras instalaron por copia el contenido de una distribución local de Git, sin Testbench ni PHPUnit. En PHP 8.3.37 se verificaron el descubrimiento automático, la publicación de configuración y vistas, las cuatro rutas web y las 26 de API con todas las opciones activadas, las cachés de configuración y rutas y el ciclo de migración y reversión. El contrato y la fachada resolvieron el mismo servicio. La prueba publicó un PDF, registró su aceptación y comprobó los bytes descargados.

## Instalación pública de v1.0.0

La fase 8.2 se cerró con la [publicación de v1.0.0](https://github.com/ahinest-labs/laravel-policies/releases/tag/v1.0.0). En [Packagist](https://packagist.org/packages/ahinest/laravel-policies#v1.0.0), las referencias de origen y distribución corresponden al [commit `f5491c41c948b37b4ef177843b397159bdc1d3fc`](https://github.com/ahinest-labs/laravel-policies/commit/f5491c41c948b37b4ef177843b397159bdc1d3fc).

Para cerrar la fase 8.3 se ejecutó `composer require ahinest/laravel-policies` en una aplicación nueva con Laravel 13.48.0, PHP 8.3.37 y Composer 2.11.4, sin repositorios locales ni referencias de desarrollo al paquete. Composer seleccionó `^1.0` e instaló v1.0.0 desde el ZIP público. Los 88 archivos instalados coincidieron byte por byte con los archivos previstos del commit. Quedaron fuera las instrucciones privadas, las pruebas, las herramientas y las dependencias instaladas.

Laravel descubrió el proveedor automáticamente y resolvió el contrato y la fachada con la misma instancia de `PoliciesManager`. Las cuatro migraciones se aplicaron en SQLite. Con la configuración predeterminada se registraron las rutas web `policies.index`, `policies.show`, `policies.pdf` y `policies.download` y la API permaneció desactivada. Los 11 indicadores distintos de los dos README respondieron con HTTP 200 y contenido SVG.

## Contrato de persistencia

El proveedor registra `database/migrations` con `loadMigrationsFrom()`. El consumidor ejecuta `php artisan migrate` sobre la conexión predeterminada. Las migraciones crean primero las políticas, después las versiones y finalmente las decisiones. La reversión elimina las tablas y sus datos en orden inverso. No se necesita publicar las migraciones.

Las tres tablas tienen una clave primaria `id` bigint autoincremental. En SQLite se usa la representación entera nativa. Los modelos declaran los campos asignables y excluyen la clave primaria y las marcas de tiempo administradas. La aplicación debe seleccionar los datos fiables antes de asignarlos.

### `policies` · `Policy`

- `code` (100) admite códigos libres. Su índice único también cubre las filas eliminadas lógicamente. `name` (255) es obligatorio y `description` es texto opcional.
- `is_active` vale verdadero al crear la política. `requires_acceptance` y `requires_reacceptance` valen falso. Eloquent convierte los tres campos a booleanos.
- Incluye `created_at`, `updated_at` y `deleted_at`. La relación `versions()` devuelve todas las versiones.

### `policy_versions` · `PolicyVersion`

- `policy_id` referencia la política. `policy()` respeta el borrado lógico. Para consultar una política eliminada se puede usar `policy()->withTrashed()`. `acceptances()` incluye todas las acciones.
- `title` (255), `version` (50) y `locale` (10) describen la versión. La combinación `(policy_id, version, locale)` es única.
- `disk` (100), `file_path` (1024), `file_size` (bigint sin signo, en bytes) y `checksum` (64 caracteres para SHA-256) almacenan metadatos. Guardar la fila no lee ni valida archivos.
- `status` es una cadena de hasta 20 caracteres con valor inicial `draft`. El cast `PolicyVersionStatus` admite `draft`, `published`, `archived` y `withdrawn`.
- `published_at` indica la publicación, `effective_at` el inicio previsto y `ended_at` el archivo o la retirada. Las tres fechas son nulas en un borrador. Incluye `created_at` y `updated_at`. Los índices de consulta son `(policy_id, locale, status, effective_at)` y `(status, effective_at)`.

### `policy_acceptances` · `PolicyAcceptance`

- `policy_version_id` referencia la versión mediante `policyVersion()`. Ambas claves foráneas del paquete restringen la eliminación física si hay filas dependientes.
- `acceptable()` usa `MorphTo`. El tipo es la clase o alias de Eloquent en `acceptable_type` (255). `acceptable_id` (64) conserva como texto una clave numérica, UUID o ULID. El modelo del sujeto debe declarar correctamente su tipo de clave. La aplicación controla la existencia del sujeto y la estabilidad del alias.
- `action` (20) usa el cast `PolicyAcceptanceAction` con valores `accepted`, `declined` y `withdrawn`. Ambos enums son cadenas en la base de datos. Las escrituras SQL directas omiten los casts.
- `recorded_at` indica el instante de la acción. Eloquent asigna `created_at` al insertar. Se omiten `updated_at` y `deleted_at`. Son opcionales `ip_address` (45), `user_agent` (texto) y `metadata` (JSON convertido a un arreglo).
- Los índices `(acceptable_type, acceptable_id, recorded_at)`, `(policy_version_id, action, recorded_at)` y `(action, recorded_at)` admiten repeticiones, incluso en el mismo segundo. Para ordenar empates se puede usar `id`.

## Fechas y motores

La publicación acepta una fecha de vigencia `DateTimeInterface`. La hora de las decisiones procede del servidor. El cast `UtcDateTime` recupera las tres fechas de publicación y `recorded_at` como Carbon en UTC con precisión de segundos, aunque Laravel use otro huso. La sesión de MariaDB debe trabajar en `+00:00` para que sus columnas TIMESTAMP no efectúen otra conversión. El paquete no cambia la configuración global. Las marcas administrativas de Eloquent conservan el comportamiento de la aplicación. SQLite requiere claves foráneas activas. En MariaDB se usa InnoDB con `utf8mb4`. La comparación de códigos, versiones e idiomas depende de la intercalación de la base de datos.

## Gestión documental

El contenedor resuelve las acciones y los servicios por constructor. Se usan `illuminate/http` para `UploadedFile`, `illuminate/contracts` para la configuración y el administrador de discos, e `illuminate/filesystem` para el adaptador. La aplicación autoriza cada operación antes de llamar al paquete.

| Configuración | Entorno | Predeterminado | Alcance |
| --- | --- | --- | --- |
| `policies.disk` | `POLICIES_DISK` | `local` | Disco privado de Laravel para nuevas cargas. |
| `policies.directory` | `POLICIES_DIRECTORY` | `policies` | Directorio relativo. Los segmentos admiten letras ASCII, números, guion y guion bajo. |
| `policies.max_size_kb` | `POLICIES_MAX_SIZE_KB` | `10240` | Entero positivo en unidades de 1024 bytes. |

### Validación y ubicación

1. `PdfValidator::validate($file)` comprueba el estado de la carga, la lectura y el tamaño real. Fileinfo determina el MIME del contenido. Se comprueban la cabecera PDF 1.0–1.7 o 2.0, el cierre `%%EOF`, el desplazamiento `startxref` y el inicio de una tabla u objeto de referencias. Devuelve `file_size` y `checksum` SHA-256 calculados por bloques. Es una comprobación básica que puede rechazar variantes no reconocidas y no descarta contenido malicioso.
2. `DocumentPath::locale()` acepta dos o tres letras y una región o escritura opcional. Normaliza mayúsculas y guiones bajos, por ejemplo `ES_MX` pasa a `es-mx`. `generate()` forma `directorio/policy_id/locale/uuid.pdf`. `check()` limita segmentos y longitud, y comprueba enlaces y límites físicos en discos locales. Los documentos anteriores a esta convención requieren una ubicación compatible.
3. `PdfStorage::withUpload()` es una operación interna. Rechaza discos declarados públicos, nombres ocupados y rutas ya referenciadas. Solicita visibilidad privada, escribe mediante Laravel Filesystem y relee el resultado por stream antes de persistir metadatos. El directorio debe ser exclusivo del paquete y estar protegido frente a escrituras externas. La comprobación de existencia y la escritura son operaciones separadas. El UUID reduce el riesgo de colisión pero el adaptador genérico no garantiza creación exclusiva frente a escritores externos.

### Acciones sobre borradores

- `CreateDraft::execute($policyId, $title, $version, $locale, $file)` devuelve una `PolicyVersion` en estado `draft`. Comprueba la política antes de transferir el archivo y vuelve a consultarla bajo bloqueo dentro de la transacción. La política debe existir, estar activa y conservarse sin borrado lógico.
- `ModifyDraft::replace($version, $file)` devuelve otra instancia de la misma fila con la nueva ubicación y huella. `ModifyDraft::delete($version)` elimina la fila. Ambas operaciones consultan el estado persistido, exigen `draft`, las tres fechas de negocio nulas y ausencia de historial.
- La segunda lectura usa `lockForUpdate()` y compara ubicación, política e idioma con los valores originales de la instancia. Una ruta nueva invalida copias anteriores. MariaDB usa el bloqueo de fila de InnoDB. SQLite arbitra las escrituras a nivel de base de datos y puede devolver un error de bloqueo. Tras un conflicto se debe consultar de nuevo la versión antes de decidir si se reintenta.

### Integridad, errores y limpieza

`PdfStorage::exists($versionId)`, `readStream($versionId)` y `verify($versionId)` consultan el disco y la ruta registrados. Conservar la definición de los discos históricos aunque cambie el predeterminado. El consumidor cierra el stream de lectura. La verificación es independiente, compara bytes y SHA-256, y devuelve falso si falta el archivo o hay diferencias. Los fallos al abrir el stream se propagan. La huella depende de que la aplicación proteja los metadatos.

Las acciones requieren una transacción propia. La transferencia se realiza fuera del bloqueo. Ante un fallo de escritura o persistencia, `removeUnreferenced()` intenta retirar la copia nueva. Tras confirmar un reemplazo o una eliminación retira el archivo anterior. Antes de borrar se comprueban referencias en la conexión de escritura. Si la limpieza falla, `DocumentCleanupException` conserva `disk`, `path`, `cleanupFailure` y la causa previa. Tratar estos datos como internos. Revisar el estado confirmado antes de reintentar.

El disco y la base de datos no comparten una transacción. Un corte de proceso, una respuesta ambigua del servidor o un error de limpieza pueden dejar objetos sin referencia. La aplicación debe conciliar las filas y el almacenamiento antes de eliminar sobrantes. Las escrituras directas por SQL o Eloquent omiten estos controles.

### Discos remotos

Para S3 o servicios compatibles, la aplicación instala el adaptador de su versión de Laravel y define el disco en `config/filesystems.php`, con credenciales, región, bucket y endpoint del proveedor. Debe permitir comprobar existencia, escribir, leer y eliminar en el prefijo autorizado, mantener el acceso privado y soportar la lectura inmediata de la copia. Verificar permisos, visibilidad y compatibilidad del proveedor antes de usarlo. En Windows verificar las ACL de la raíz local, ya que los bits de permisos Unix no las representan.

La comprobación con MinIO utilizó un endpoint local, direccionamiento por ruta (`use_path_style_endpoint`) y un disco privado con el adaptador S3 instalado solo en el consumidor. Se verificaron la compensación de una carga fallida y la lectura desde el disco original tras cambiar el destino de las cargas nuevas. La falta de un objeto, una alteración del mismo tamaño y la interrupción del servicio impidieron la descarga por API. Las políticas IAM, el cifrado y las particularidades de AWS S3 requieren validación en el entorno de destino.

## Publicación y terminación

| Acción | Transición | Condiciones |
| --- | --- | --- |
| `PublishVersion::execute($version, $effectiveAt = null)` | `draft → published` | Política activa sin borrado lógico, borrador inédito, archivo presente con tamaño y SHA-256 correctos. |
| `EndPublication::archive($version)` | `published → archived` | La publicación no puede estar vigente. Programar una sucesora no autoriza archivar la actual. |
| `EndPublication::withdraw($version)` | `published → withdrawn` | Admite publicaciones programadas, vigentes o sustituidas. |

Las acciones devuelven una instancia actualizada. Los dos estados terminales son definitivos. No se modifica el PDF ni su ubicación, huella, tamaño, identidad, fechas originales o decisiones asociadas. El archivo y la retirada son explícitos. Una publicación nueva no cambia el estado de las anteriores.

La fecha de publicación se toma tras verificar el documento. La vigencia predeterminada es ese mismo instante. Se rechazan fechas anteriores y se reserva cada segundo de vigencia por política e idioma, incluso tras terminar una publicación. Una fecha futura conserva el estado `published` sin adelantar la sustitución.

### Consulta dinámica

El servicio `VersionQueries` usa la conexión de escritura para consultar los datos más recientes.

- `current($code, $locale, $at = null)` devuelve una versión o `null`. `currentAll($at = null)` devuelve una colección con una versión como máximo por política e idioma. Sin referencia se usa ahora.
- `scheduled($code = null, $locale = null)` lista las publicaciones futuras no terminadas, primero la más próxima. Las consultas de vigencia y programación excluyen políticas actualmente inactivas o eliminadas.
- `history($code, $locale = null)` incluye publicaciones programadas, anteriores y terminales, incluso si la política está inactiva o eliminada. Es una consulta administrativa ordenada por publicación e identificador descendentes. La aplicación debe autorizar el acceso.

Para cada política e idioma, una subconsulta selecciona la última entrada con publicación y vigencia no posteriores a la referencia. Se ordena por `effective_at` y se desempata por `id`, ambos descendentes. El número de versión es una etiqueta. Se excluyen las cancelaciones con `ended_at < effective_at` porque nunca desplazaron a la anterior. Solo después de elegir la entrada se comprueba si seguía abierta en la fecha solicitada. Si terminó en ese instante o antes, hay un intervalo sin vigencia. No se busca una publicación anterior. Una retirada exactamente al inicio se considera una terminación en ese mismo segundo.

La migración adicional incorpora únicamente `ended_at`. El estado identifica cuál de los dos finales ocurrió y no hay reaperturas, por lo que basta una fecha. Sin ella sería imposible distinguir una cancelación anticipada de una retirada posterior. Revertir esta migración pierde esa información. Una fila terminal antigua sin fecha queda fuera de la vigencia y puede impedir recuperar una anterior. No se inventan fechas con `updated_at`. Solo las publicaciones con fechas completas permiten reconstruir la secuencia. La consulta devuelve el estado persistido actual y no reconstruye cambios históricos de activación, código o borrado de la política.

### Concurrencia e inmutabilidad

Las acciones se invocan fuera de una transacción externa. `VersionLock::run()` bloquea primero la política y después la versión, usando la conexión de escritura. Comprueba la identidad y los metadatos originales frente a la fila bloqueada. `CreateDraft` también bloquea primero la política. `ModifyDraft` mantiene la transferencia fuera de la transacción y vuelve a verificar el borrador bajo estos mismos bloqueos al confirmar.

`PublishVersion` verifica el PDF con `PdfStorage::verify()` dentro del bloqueo. Otras publicaciones de la política esperan antes de comprobar los conflictos. Una latencia elevada del disco prolongará el bloqueo. InnoDB proporciona exclusión por filas. SQLite puede rechazar al escritor concurrente con un error de bloqueo. Después de un conflicto hay que volver a consultar los datos. Los bloqueos de base de datos no impiden cambios externos en el disco.

Una instancia de `PolicyVersion` se crea como borrador. Las escrituras y eliminaciones ordinarias comprueban los atributos y la fila persistida e incluyen la condición de borrador en el SQL. Las transiciones autorizadas usan actualizaciones condicionadas dentro de las acciones. Query Builder, actualizaciones y eliminaciones masivas y SQL directo pueden eludir las protecciones de instancia. Las operaciones silenciosas omiten eventos, incluido el control de creación. Aunque las escrituras que pasan por `setKeysForSaveQuery()` conservan el filtro, no se garantiza la protección de todas las vías silenciosas. Restringir permisos de escritura y acceso directo al disco y a la base de datos.

## Decisiones de aceptación

La aplicación identifica y autoriza al sujeto y conserva la referencia a la versión que presentó. Entrega un modelo Eloquent persistido y una instancia de `PolicyVersion` obtenida de una fuente de confianza. Debe mantener estables el tipo polimórfico y la clave del sujeto. No hay clave foránea hacia tablas del consumidor. Si varios orígenes comparten un tipo, sus identificadores deben ser únicos entre ellos.

### Registro y concurrencia

`RecordDecision` recibe `($subject, $version, $context = null)` en sus tres métodos y devuelve una instancia de `PolicyAcceptance`.

- `accept()` y `decline()` admiten decisiones voluntarias y obligatorias. Verifican con `VersionQueries::current()` que la versión solicitada siga vigente, incluso antes de devolver un reintento. Un cambio de vigencia produce `LogicException`. La aplicación debe presentar de nuevo el documento correspondiente.
- `withdraw()` exige que la última acción de esa versión sea `accepted`, salvo un reintento de la propia retirada. Se admite después de la sustitución, archivo, retirada de la publicación, desactivación o borrado lógico de la política. Si el requisito se satisface por una versión anterior, se retira la aceptación de aquella versión.
- Las tres acciones leen la última decisión por sujeto y versión. Repetirla devuelve su fila original, con la misma fecha y contexto. Tras una acción diferente se añade una entrada nueva. La idempotencia consecutiva no identifica reintentos antiguos separados por otros cambios.

`VersionLock` abre una transacción propia y bloquea la política y la versión en ese orden en la conexión de escritura. La acción comprueba la identidad persistida del sujeto con sus alcances y su alias de Eloquent. Una identidad ausente, modificada o inválida produce `InvalidArgumentException`. En la misma conexión, InnoDB conserva un bloqueo compartido sobre el sujeto. Otra conexión solo permite comprobar su existencia, sin atomicidad entre bases. La aplicación debe coordinar en ese caso el ciclo de vida del sujeto.

El bloqueo de la política serializa los registros incluso cuando todavía no hay historial. Tras las lecturas, la acción toma un único instante del servidor para la vigencia y `recorded_at`. El cast `UtcDateTime` lo conserva en UTC con precisión de segundos. Si Eloquent cancela la inserción se lanza `RuntimeException` y se revierte la operación. Ante un error de bloqueo, volver a consultar antes de reintentar. No se crea un índice único porque impediría aceptar otra vez después de una decisión diferente.

### Estado y requisitos

`AcceptanceQueries` consulta la conexión de escritura. Ordena por `recorded_at DESC, id DESC`. La identidad exige que coincidan byte por byte tanto `acceptable_type` como `acceptable_id`. La consulta conserva las igualdades ordinarias para que el motor pueda usar el índice `policy_acceptances_subject` y compara además con `HEX()` cada columna y su parámetro textual. Así distingue mayúsculas, acentos y otras diferencias que la intercalación puede ignorar. El mismo filtro se aplica al historial, los requisitos y los reintentos de registro.

El ajuste funciona sobre las filas existentes en SQLite y MariaDB sin migración ni normalización de claves. La tabla de sujetos de la aplicación debe permitir almacenar y recuperar sus propias claves distintas. Las consultas directas que omitan el servicio conservan las reglas de comparación de la base de datos.

| Método | Resultado |
| --- | --- |
| `latest($subject, $version)` | Última decisión de esa versión o `null`. |
| `hasAccepted($subject, $version)` | Verdadero si la última acción es `accepted`, incluso para una versión histórica. |
| `hasAcceptedCurrent($subject, $code, $locale)` | Aceptación explícita de la versión vigente. Sin vigencia devuelve falso. |
| `satisfiesRequirement($subject, $code, $locale)` | Verdadero si no hay obligación pendiente. Incluye la ausencia de versión vigente o de política disponible. |
| `pending($subject, $locale)` | Colección de versiones vigentes obligatorias pendientes con su relación `policy`. |
| `history($subject, $policy = null, $version = null, $action = null)` | Historial completo o intersección de filtros por `Policy`, `PolicyVersion` y `PolicyAcceptanceAction`, incluso tras el borrado lógico de la política. |

El método interno `VersionQueries::currentForLocale()` aplica la misma selección temporal que `current()`. Las consultas de requisitos solo consideran políticas activas, sin borrado lógico y con `requires_acceptance` verdadero. Dos subconsultas obtienen la última acción explícita y, si `requires_reacceptance` es falso, la última acción de versiones anteriores de la misma política e idioma. La primera prevalece. Si falta, un rechazo o retirada posterior en el historial anterior impide recuperar una aceptación más antigua. No se copian decisiones ni se anticipan versiones futuras. Se usan los indicadores actuales, sin reconstruir ajustes pasados. El listado valida al sujeto, consulta las versiones pendientes y carga sus políticas en bloque.

En MariaDB, `DISTINCT` en la selección de requisitos evita que el optimizador fusione esa tabla derivada con la consulta exterior y evalúe las decisiones para cada fila histórica. El identificador de versión ya es único. Se conservan el orden de las decisiones, las comparaciones de identidad mediante `HEX()` y los índices existentes.

### Contexto y conservación

`DecisionContext` admite IP válida IPv4 o IPv6, User Agent UTF-8 de hasta 1024 bytes y un arreglo de metadatos de hasta 8192 bytes de JSON. Las acciones reciben el contexto sin consultar HTTP. La API lo construye a partir de las opciones de privacidad. `policies.record_ip` y `policies.record_user_agent` solo se activan con el booleano verdadero. Los metadatos se guardan independientemente de esas opciones. La aplicación debe seleccionar campos permitidos, minimizar datos personales y restringir la lectura del historial.

`PolicyAcceptance::setKeysForSaveQuery()` impide actualizar o eliminar instancias persistidas, incluidas las operaciones silenciosas que pasan por ese método. Las inserciones directas omiten las reglas de la acción. SQL directo, operaciones masivas y otras vías que omitan el modelo pueden alterar el historial. Se conservan las claves foráneas restrictivas sin disparadores ni cambios de esquema. El registro de una decisión o su retirada no determina automáticamente sus efectos legales.

## Integración pública

`PoliciesServiceProvider::register()` vincula [PoliciesContract](../src/Contracts/PoliciesContract.php) como instancia compartida de `Services\PoliciesManager`. La inyección por constructor y `Facades\Policies` resuelven ese contrato. Las [firmas públicas](../README.es.md#firmas-públicas) conservan los tipos y los argumentos de las acciones y consultas. El integrador delega cada llamada sin abrir transacciones ni duplicar notificaciones.

| Operaciones | Responsable |
| --- | --- |
| `createPolicy`, `updatePolicy`, `deletePolicy`, `restorePolicy`, `find`, `all` | `ManagePolicy` |
| `createDraft`, `replaceDraft`, `deleteDraft` | `CreateDraft` y `ModifyDraft` |
| `publish`, `archive`, `withdrawVersion` | `PublishVersion` y `EndPublication` |
| `verifyDocument`, `readDocument` | `PdfStorage` |
| `current`, `currentAll`, `scheduled`, `versions` | `VersionQueries` |
| `accept`, `decline`, `withdrawAcceptance` | `RecordDecision` |
| `latestDecision`, `hasAccepted`, `hasAcceptedCurrent`, `satisfiesRequirement`, `pending`, `acceptanceHistory` | `AcceptanceQueries` |

El consumidor autoriza las operaciones y selecciona los datos de entrada. `readDocument(int $versionId)` abre un recurso interno sin comprobar permisos del usuario, vigencia ni integridad. El consumidor debe autorizar primero la versión exacta, verificarla cuando corresponda y cerrar el recurso. Las rutas públicas no admiten un identificador de versión arbitrario.

### Catálogo

`ManagePolicy` admite `code` solo al crear, `name`, `description` y los tres indicadores booleanos del esquema. El código y el nombre son obligatorios al crear y se recortan en los extremos. La descripción admite `null` y hasta 65535 bytes UTF-8. Los indicadores exigen booleanos. Se rechazan claves ajenas, incluso identificadores y fechas. La consulta de unicidad incluye eliminadas y el índice único arbitra altas concurrentes. `Policy` protege el código también en escrituras de instancia que pasan por `setKeysForSaveQuery()`. El SQL directo y las operaciones masivas pueden eludir el control.

`find` y `all` incluyen inactivas y admiten `withTrashed` para incluir eliminadas. Las escrituras requieren transacción propia. Actualizar, eliminar y restaurar releen con bloqueo de escritura la misma fila de política que bloquean los cambios de versión y las decisiones. Solo se aplican los atributos enviados. Para modificar una política eliminada hay que restaurarla primero.

Desactivar o eliminar lógicamente excluye las versiones de las consultas de vigencia, programación y pendientes. No se admiten nuevas aceptaciones ni rechazos. Se mantienen los archivos, las fechas, el historial y la posibilidad de retirar una aceptación existente. Restaurar conserva `is_active`. Cuando la política vuelve a estar disponible, la vigencia y los requisitos se calculan con los datos actuales, incluso si una publicación programada entró en vigor durante la ausencia.

### Eventos de dominio

Los eventos de `Ahinest\LaravelPolicies\Events` contienen únicamente valores escalares de solo lectura. Las fechas usan ISO 8601 en UTC. Se omiten el sujeto, los metadatos personales y las rutas de archivos.

| Clases | Propiedades |
| --- | --- |
| `PolicyCreated`, `PolicyUpdated`, `PolicyDeleted`, `PolicyRestored` | `policyId`, `code` |
| `PolicyVersionCreated`, `PolicyVersionUpdated`, `PolicyVersionDeleted`, `PolicyVersionPublished`, `PolicyVersionArchived`, `PolicyVersionWithdrawn` | `policyId`, `versionId`, `locale`, `version`, `effectiveAt` |
| `PolicyAccepted`, `PolicyDeclined`, `PolicyAcceptanceWithdrawn` | `policyId`, `versionId`, `acceptanceId`, `recordedAt` |

Las acciones invocan el despachador nativo una vez al salir de la transacción confirmada. El registro idempotente devuelve la decisión anterior sin notificación. Actualizar sin cambios, eliminar una política ya eliminada o restaurar una que sigue disponible tampoco genera eventos. Las reversiones y validaciones fallidas no emiten éxito. La publicación futura se comunica al confirmar, sin evento adicional al llegar `effectiveAt`. Las operaciones directas de modelos no generan estos eventos de dominio.

`CreateDraft` y `ModifyDraft` emiten fuera de `withUpload()` para que una excepción de entrega nunca inicie compensaciones. Al reemplazar o borrar se intenta primero limpiar el archivo antiguo. Si la limpieza falla después del commit, se intenta emitir igualmente y se propaga `DocumentCleanupException` con `committed` verdadero. El valor falso indica un fallo de compensación sin confirmación conocida. Ante un resultado incierto hay que conciliar disco y base de datos.

Si el despachador o un listener síncrono lanza una excepción, `EventDispatchException` identifica el evento confirmado, encadena la causa y conserva en `cleanupFailure` la posible excepción de limpieza. Los efectos de listeners previos pueden persistir y los siguientes pueden no ejecutarse. No hay entrega duradera, reintento automático ni garantía de ejecución única de listeners. Un corte tras confirmar puede impedir la emisión. El consumidor gestiona la recuperación y cualquier listener en cola.

## Lectura web de documentos publicados

El proveedor registra el espacio de vistas `policies` con `loadViewsFrom()`. Si `policies.web.enabled` es verdadero, `loadRoutesFrom()` incorpora `routes/web.php` cuando Laravel no tiene ya las rutas en caché. Los controladores usan el contrato a través de `PublicVersions` y de la entrega PDF. Se aplican `web.prefix` y `web.middleware` a todo el grupo. La [guía de integración](../README.es.md#lectura-pública) detalla opciones, comandos y personalización.

| Ruta GET predeterminada | Nombre | Operación |
| --- | --- | --- |
| `/policies` | `policies.index` | Catálogo vigente con filtro opcional `?locale=es`. |
| `/policies/{code}/{locale}` | `policies.show` | `current()` y ficha pública. |
| `/policies/{code}/{locale}/pdf` | `policies.pdf` | Visualización nativa si `web.inline_pdf` es verdadero. |
| `/policies/{code}/{locale}/download` | `policies.download` | Descarga como adjunto independientemente del visor. |

`PolicyCode::segment()` conserva cadenas no vacías formadas por letras ASCII, dígitos, guiones y guiones bajos. Las demás se representan mediante `~` seguido de los bytes UTF-8 en hexadecimal minúsculo. `decode()` rechaza formas alternativas, tamaños excesivos y codificaciones inválidas. El código nunca se usa como ruta de archivo. Se comprueba su igualdad exacta frente a la fila para impedir que una intercalación insensible introduzca alias. El idioma sigue la normalización de `DocumentPath` sin sustituciones.

Con el servicio predeterminado, el catálogo por idioma aplica el filtro de `VersionQueries::currentForLocale()` en SQL antes de hidratar los modelos. Los contratos personalizados conservan su selección mediante `currentAll()`. En ambos casos se comprueba la igualdad estricta del idioma y se cargan las políticas activas en bloque desde la conexión de escritura. Las vistas reciben arreglos con título, nombre del tipo, idioma, etiqueta de versión, fecha UTC y parámetros de enlace. Los textos se escapan con Blade. La aplicación puede sustituir las cuatro plantillas bajo `resources/views/vendor/policies`. El idioma de la interfaz depende de Laravel y es independiente del idioma del documento.

### Integridad y carrera con la retirada

La entrega lee la copia verificada en bloques de hasta 64 KiB. Así se limita el tamaño de cada escritura cuando PHP procesa la salida con un búfer. Si la aplicación o un intermediario retiene el cuerpo completo, necesita memoria adicional.

1. `PdfController` resuelve la versión pública y delega en `PdfDelivery`, que abre el origen una vez con `readDocument($version->id)`. `PdfStorage::verifiedCopy()` copia hasta el tamaño esperado a un archivo temporal y comprueba el final del origen con una lectura adicional. Cierra el origen incluso ante errores. Verifica los bytes y el SHA-256 de la copia con la misma función que usa la publicación.
2. Se vuelve a consultar la vigencia tras preparar la copia. La ausencia, alteración, indisponibilidad o sustitución del documento impide responder con su contenido. Se devuelve un 404 sin detalles del almacenamiento. Para HEAD se cierra la copia sin transmitir el cuerpo.
3. El callback de la respuesta vuelve a consultar la vigencia antes del primer byte y transmite la misma copia verificada. La cierra al terminar o ante un fallo. No se mantiene una transacción abierta durante la transferencia. Si ya salieron las cabeceras, una retirada detectada impide emitir el cuerpo pero no puede cambiar el estado HTTP. Una retirada posterior al inicio no recupera los bytes enviados.

Las respuestas indican `private, no-store`. El PDF usa un nombre ASCII derivado del idioma validado, `application/pdf`, `nosniff`, una política restrictiva de contenido y restricciones al mismo origen para la integración. El visor nativo y estos controles no descartan contenido activo. La aplicación decide si los documentos pueden ser públicos, aplica el middleware y protege el directorio temporal. Para documentos no confiables se recomienda deshabilitar la vista integrada o utilizar un origen aislado. Cada solicitud necesita espacio temporal y una lectura completa del almacenamiento, también para adaptadores remotos.

## API REST opcional

El proveedor carga `routes/api.php` mediante `loadRoutesFrom()` cuando `api.enabled` está activo. Cada grupo admite activación y middleware propios. Las rutas estáticas preceden al detalle por código e idioma. Los nombres `policies.api.*` y el prefijo son independientes de la web. La [referencia HTTP](../API.es.md) detalla parámetros, respuestas y capacidades.

`RequireSubject` exige una identidad autenticada y persistida en la conexión de escritura antes de validar las solicitudes privadas. Las rutas administrativas comprueban además la existencia y autorización del Gate asignado a cada operación. La aplicación resuelve el guard. Los Form Requests restringen los campos y los API Resources seleccionan la salida. Los controladores delegan las escrituras en `PoliciesContract`.

`AcceptanceQueries::historyQuery()` reutiliza los predicados de identidad exacta y los filtros del historial para paginar en SQL. La consulta personal de una versión histórica requiere una decisión propia. La decisión se registra sobre el ID presentado, con la comprobación de vigencia de la acción y sin cambios en las reglas de retirada.

`PublicVersions::byId()` obtiene idioma y código en una consulta y exige que el ID coincida con la publicación vigente. Cada comprobación vuelve a leer los datos desde la conexión de escritura. `PdfDelivery` comparte la copia verificada y vuelve a comprobar identidad, ubicación y huella antes de enviar el documento. La descarga administrativa admite documentos no vigentes con `policies.versions.view`. En la API un fallo al preparar el PDF devuelve 503 y la web conserva su respuesta 404.

`ApiErrors` traduce fallos sin serializar las excepciones. Si tras la confirmación falla un evento o la limpieza documental, devuelve 200 con `committed=true`, `retryable=false` y advertencias diferenciadas. Una compensación fallida sin escritura confirmada mantiene la respuesta de error.

### Aislamiento y diagnóstico HTTP

Las decisiones por ID distinguen la visibilidad de la validez de la acción. Sin historial propio, los borradores, las publicaciones futuras y las canceladas antes de entrar en vigor devuelven el mismo 404 que un ID ausente. Si se alcanzó la fecha de vigencia sin cancelación previa, la acción comprueba el estado bajo bloqueo y conserva el 409 ante sustitución o retirada. El esquema no reconstruye los intervalos históricos de activación de la política ni demuestra que el sujeto vio el documento. La retirada de una aceptación depende del historial propio.

La conversión de excepciones conserva solo cabeceras permitidas por estado, descarta caracteres de control y mantiene la política de contenido y caché del paquete. Las excepciones ya procesadas por la canalización de Laravel no se reportan de nuevo. Para errores internos capturados, fallos al transmitir PDF y advertencias posteriores al commit, `HttpDiagnostics` envía a `report()` un resumen sin la excepción original, el modelo ni los datos de entrada. Una limpieza y un evento fallidos tras la misma escritura producen un solo diagnóstico con ambos códigos. Si el manejador falla, se conserva la respuesta prevista. El consumidor controla el contexto adicional del manejador, el acceso a registros y su conservación.

Los controles de instancia de Eloquent descritos para códigos, versiones e historial no constituyen restricciones generales de base de datos. Limitar los escritores autorizados y evitar escrituras masivas o SQL directo que omitan las acciones y sus bloqueos.

## Responsabilidades del consumidor

La aplicación consumidora conserva la responsabilidad sobre banners y bloqueo de cookies, interfaces de aceptación, restricciones de acceso, editores HTML, generación de textos legales y paneles administrativos completos.
