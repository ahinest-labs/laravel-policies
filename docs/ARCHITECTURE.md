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

## Alcance aprobado para fases posteriores

El [plan de trabajo](ROADMAP.md) reserva para fases posteriores la gestión de PDF, las reglas de publicación, vigencia y aceptación, y la integración web y REST. La inmutabilidad de versiones publicadas y entradas del historial sigue pendiente. Las restricciones referenciales por sí solas no impiden modificar registros.

La aplicación consumidora conserva la responsabilidad sobre banners y bloqueo de cookies, interfaces de aceptación, restricciones de acceso, editores HTML, generación de textos legales y paneles administrativos completos.
