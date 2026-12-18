# Arquitectura de Laravel Policies

## Integración con Laravel

Composer carga `Ahinest\LaravelPolicies\` desde `src/`. Laravel descubre `Providers\PoliciesServiceProvider` mediante `extra.laravel.providers`. El proveedor usa `illuminate/support`. Eloquent y las migraciones requieren `illuminate/database`. Laravel proporciona ambos componentes.

1. `register()` combina `config/policies.php` con las opciones de la aplicación mediante `mergeConfigFrom`. El valor del consumidor tiene prioridad.
2. `boot()` asocia `lang/` al espacio de traducciones indicado por `policies.translation_namespace`. El valor por defecto es `policies`. Laravel selecciona el idioma y gestiona el idioma de reserva.
3. En consola, la etiqueta `policies-config` permite copiar la configuración al directorio de configuración de la aplicación. La instalación y el arranque no publican archivos por sí solos.

La clave `policies::messages.title` está disponible en español e inglés con el espacio predeterminado. Al cambiarlo se debe actualizar el prefijo en las llamadas al traductor.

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
- `published_at` y `effective_at` son fechas opcionales. Incluye `created_at` y `updated_at`. Los índices de consulta son `(policy_id, locale, status, effective_at)` y `(status, effective_at)`.

### `policy_acceptances` · `PolicyAcceptance`

- `policy_version_id` referencia la versión mediante `policyVersion()`. Ambas claves foráneas del paquete restringen la eliminación física si hay filas dependientes.
- `acceptable()` usa `MorphTo`. El tipo es la clase o alias de Eloquent en `acceptable_type` (255). `acceptable_id` (64) conserva como texto una clave numérica, UUID o ULID. El modelo del sujeto debe declarar correctamente su tipo de clave. La aplicación controla la existencia del sujeto y la estabilidad del alias.
- `action` (20) usa el cast `PolicyAcceptanceAction` con valores `accepted`, `declined` y `withdrawn`. Ambos enums son cadenas en la base de datos. Las escrituras SQL directas omiten los casts.
- `recorded_at` indica el instante de la acción. Eloquent asigna `created_at` al insertar. Se omiten `updated_at` y `deleted_at`. Son opcionales `ip_address` (45), `user_agent` (texto) y `metadata` (JSON convertido a un arreglo).
- Los índices `(acceptable_type, acceptable_id, recorded_at)`, `(policy_version_id, action, recorded_at)` y `(action, recorded_at)` admiten repeticiones, incluso en el mismo segundo. Para ordenar empates se puede usar `id`.

## Fechas y motores

Usar UTC en Laravel y en la sesión de MariaDB (`+00:00`). Convertir los instantes a UTC antes de asignarlos. Los campos temporales tienen precisión de segundos y no conservan el huso original. SQLite requiere claves foráneas activas. En MariaDB se usa InnoDB con `utf8mb4`. La comparación de códigos, versiones e idiomas depende de la intercalación de la base de datos.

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
- `ModifyDraft::replace($version, $file)` devuelve otra instancia de la misma fila con la nueva ubicación y huella. `ModifyDraft::delete($version)` elimina la fila. Ambas operaciones consultan el estado persistido, exigen `draft`, `published_at` nulo y ausencia de historial. Las acciones dependen de que la aplicación conserve la evidencia de publicación.
- La segunda lectura usa `lockForUpdate()` y compara ubicación, política e idioma con los valores originales de la instancia. Una ruta nueva invalida copias anteriores. MariaDB usa el bloqueo de fila de InnoDB. SQLite arbitra las escrituras a nivel de base de datos y puede devolver un error de bloqueo. Tras un conflicto se debe consultar de nuevo la versión antes de decidir si se reintenta.

### Integridad, errores y limpieza

`PdfStorage::exists($versionId)`, `readStream($versionId)` y `verify($versionId)` consultan el disco y la ruta registrados. Conservar la definición de los discos históricos aunque cambie el predeterminado. El consumidor cierra el stream de lectura. La verificación es independiente, compara bytes y SHA-256, y devuelve falso si falta el archivo o hay diferencias. Los fallos al abrir el stream se propagan. La huella depende de que la aplicación proteja los metadatos.

Las acciones requieren una transacción propia. La transferencia se realiza fuera del bloqueo. Ante un fallo de escritura o persistencia, `removeUnreferenced()` intenta retirar la copia nueva. Tras confirmar un reemplazo o una eliminación retira el archivo anterior. Antes de borrar se comprueban referencias en la conexión de escritura. Si la limpieza falla, `DocumentCleanupException` conserva `disk`, `path`, `cleanupFailure` y la causa previa. Tratar estos datos como internos. Revisar el estado confirmado antes de reintentar.

El disco y la base de datos no comparten una transacción. Un corte de proceso, una respuesta ambigua del servidor o un error de limpieza pueden dejar objetos sin referencia. La aplicación debe conciliar las filas y el almacenamiento antes de eliminar sobrantes. Las escrituras directas por SQL o Eloquent omiten estos controles.

### Discos remotos

Para S3 o servicios compatibles, la aplicación instala el adaptador de su versión de Laravel y define el disco en `config/filesystems.php`, con credenciales, región, bucket y endpoint del proveedor. Debe permitir comprobar existencia, escribir, leer y eliminar en el prefijo autorizado, mantener el acceso privado y soportar la lectura inmediata de la copia. Verificar permisos, visibilidad y compatibilidad del proveedor antes de usarlo. En Windows verificar las ACL de la raíz local, ya que los bits de permisos Unix no las representan.

## Alcance aprobado para fases posteriores

El [plan de trabajo](ROADMAP.md) reserva para fases posteriores las reglas de publicación, vigencia y aceptación, y la integración web y REST. La inmutabilidad integral de versiones publicadas y entradas del historial sigue pendiente.

La aplicación consumidora conserva la responsabilidad sobre banners y bloqueo de cookies, interfaces de aceptación, restricciones de acceso, editores HTML, generación de textos legales y paneles administrativos completos.
