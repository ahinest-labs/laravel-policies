# API REST de Laravel Policies

[English](API.md) · [Español](API.es.md)

## Activar los grupos necesarios

La API está deshabilitada por defecto. Usa `POLICIES_API_ENABLED=true` para activarla. El valor inicial de `POLICIES_API_PREFIX` es `api/policies`. Las rutas web y la API se habilitan de forma independiente.

| Grupo en `config/policies.php` | Variable de entorno | Valor inicial | Middleware inicial |
| --- | --- | --- | --- |
| `api.public` | `POLICIES_API_PUBLIC_ENABLED` | `true` | `['api']` |
| `api.acceptances` | `POLICIES_API_ACCEPTANCES_ENABLED` | `false` | `['api']` |
| `api.admin` | `POLICIES_API_ADMIN_ENABLED` | `false` | `['api']` |

Este ejemplo dentro de `api` utiliza la sesión de la aplicación. Cada lista de middleware se sustituye completa. Conserva la sesión y la protección CSRF cuando uses cookies. Configura hosts y proxies de confianza, TLS, CORS, límites de peticiones y tamaño de cargas en la aplicación y su servidor.

```php
'acceptances' => ['enabled' => true, 'middleware' => ['web', 'auth:web']],
'admin' => ['enabled' => true, 'middleware' => ['web', 'auth:web']],
```

Para clientes con tokens utiliza el guard y middleware existentes de la aplicación. Ambos grupos privados exigen un modelo Eloquent `Authenticatable` persistido, resuelto por la solicitud, incluso con middleware vacío. La aplicación define los Gates de la tabla. El paquete pasa a cada Gate el sujeto autenticado y la solicitud actual. La función puede omitir el segundo parámetro. Una capacidad ausente o denegada devuelve 403. El paquete no instala roles, permisos ni guards. Por ejemplo, una aplicación con una propiedad booleana `can_read_policies` puede autorizar la consulta administrativa del catálogo en su proveedor.

Las rutas `me/*` usan exclusivamente el sujeto autenticado. Las consultas de decisiones comparan byte por byte tanto el tipo polimórfico como el identificador. Los filtros de historial solo acotan las decisiones de ese sujeto.

```php
use Illuminate\Support\Facades\Gate;

Gate::define('policies.view', static fn ($user): bool => $user->can_read_policies === true);
```

La autorización cubre la operación completa, incluidos todos los registros que devuelve un listado. Delimita el acceso y revisa los interceptores globales de Gate. Al cambiar las rutas, reconstruye las cachés con `php artisan config:cache` y después `php artisan route:cache`. Comprueba posibles colisiones con `php artisan route:list`.

## Rutas

Añade cada ruta a `/api/policies`. La primera fila usa solo el prefijo. Antepon `policies.api.` a cada nombre. El sufijo `?` indica un campo opcional. Envía los filtros GET en la URL y las escrituras como objetos JSON con `Content-Type: application/json`, excepto las dos cargas multipart. Si no hay campos, omite el cuerpo o envía `{}`. Se rechazan campos desconocidos y parámetros en la URL de las escrituras.

| Método y ruta | Sufijo del nombre | Parámetros o resultado | Acceso o Gate |
| --- | --- | --- | --- |
| `GET /` | `index` | `locale?` • Catálogo vigente | Público |
| `GET {code}/{locale}` | `show` | Versión vigente o 404 | Público |
| `GET versions/{id}/pdf` | `pdf` | PDF de la versión vigente si `web.inline_pdf` está activo | Público |
| `GET versions/{id}/download` | `download` | PDF adjunto de la versión vigente | Público |
| `GET me/pending` | `me.pending` | `locale` • Versiones pendientes | Sujeto |
| `GET me/history` | `me.history` | `policy_id?`, `version_id?`, `action?`, `page?`, `per_page?` | Sujeto |
| `GET me/versions/{id}` | `me.versions.show` | Última decisión propia o `null` (vigente sin decisión) o 404 | Sujeto |
| `POST me/versions/{id}/accept` | `me.versions.accept` | `metadata?` • Aceptar | Sujeto |
| `POST me/versions/{id}/decline` | `me.versions.decline` | `metadata?` • Rechazar | Sujeto |
| `POST me/versions/{id}/withdraw` | `me.versions.withdraw` | `metadata?` • Retirar aceptación | Sujeto |
| `GET admin/policies` | `admin.policies.index` | `code?`, `is_active?`, `with_trashed?`, `page?`, `per_page?` | `policies.view` |
| `POST admin/policies` | `admin.policies.store` | `code`, `name`, campos editables opcionales | `policies.create` |
| `GET admin/policies/{id}` | `admin.policies.show` | Política incluso con borrado lógico | `policies.view` |
| `PATCH admin/policies/{id}` | `admin.policies.update` | Solo campos editables | `policies.update` |
| `DELETE admin/policies/{id}` | `admin.policies.destroy` | Borrado lógico | `policies.delete` |
| `POST admin/policies/{id}/restore` | `admin.policies.restore` | Restaurar | `policies.delete` |
| `GET admin/policies/{id}/versions` | `admin.versions.index` | `locale?`, `status?`, `page?`, `per_page?` | `policies.versions.view` |
| `POST admin/policies/{id}/versions` | `admin.versions.store` | Multipart • `title`, `version`, `locale`, `file` | `policies.versions.manage` |
| `GET admin/versions/{id}` | `admin.versions.show` | Versión y estado | `policies.versions.view` |
| `POST admin/versions/{id}/document` | `admin.versions.replace` | Multipart • `file` | `policies.versions.manage` |
| `GET admin/versions/{id}/download` | `admin.versions.download` | PDF verificado en cualquier estado | `policies.versions.view` |
| `DELETE admin/versions/{id}` | `admin.versions.destroy` | Eliminar borrador | `policies.versions.manage` |
| `POST admin/versions/{id}/publish` | `admin.versions.publish` | `effective_at?` • Publicar | `policies.versions.publish` |
| `POST admin/versions/{id}/archive` | `admin.versions.archive` | Archivar | `policies.versions.publish` |
| `POST admin/versions/{id}/withdraw` | `admin.versions.withdraw` | Retirar publicación | `policies.versions.publish` |
| `GET admin/versions/{id}/verify` | `admin.versions.verify` | `data.valid` • Comprobación de integridad | `policies.versions.view` |

## Referencia de campos

- `{id}` es el identificador positivo de política o versión indicado en la ruta (de 1 a 19 dígitos decimales, sin ceros iniciales y dentro del rango entero de PHP). Usa la versión concreta presentada al sujeto. Aceptar o rechazar una versión que perdió vigencia devuelve 409. Es posible retirar una aceptación histórica. Repetir una decisión idéntica devuelve la entrada existente según las reglas del dominio. Si no hay decisión propia, la consulta individual devuelve `null` para versiones vigentes y 404 para las demás.
- En `me/versions/{id}`, la consulta y las tres decisiones devuelven el mismo 404 para un ID inexistente, un borrador, una publicación futura o una programación cancelada antes de entrar en vigor si el sujeto no tiene historial propio. Una publicación que alcanzó su fecha de vigencia y luego fue sustituida o retirada conserva el 409 al aceptar o rechazar. La retirada exige una aceptación propia y conserva la idempotencia.
- Para `{code}`, usa `PolicyCode::segment()`. Conserva letras ASCII, dígitos, guiones y guiones bajos. Los demás códigos se representan con `~` seguido de los bytes UTF-8 en hexadecimal minúsculo. El JSON contiene el código original. Los idiomas como `es`, `en-US` o `zh_Hant` se normalizan sin sustituciones.
- `page` comienza en 1 (1–1.000.000) y `per_page` en 20 (1–100). El historial comienza por las decisiones más recientes. Filtra por `accepted`, `declined` o `withdrawn`. El estado de versión admite `draft`, `published`, `archived` o `withdrawn`. Los indicadores de consulta de políticas admiten 0 o 1. Por defecto el listado omite las políticas borradas.
- La creación requiere `code` único e inmutable (1–100 caracteres) y `name` (1–255). Se pueden editar `name`, `description` con valor nulo permitido (hasta 65.535 bytes UTF-8) y los booleanos JSON `is_active`, `requires_acceptance`, `requires_reacceptance`. El borrado conserva la reserva del código.
- Envía el PDF como `file` con `multipart/form-data`. Crear un borrador exige también `title` (1–255 caracteres), `version` (1–50 caracteres) y `locale`. Solo se reemplazan o eliminan borradores. La publicación tiene vigencia inmediata salvo que se indique fecha ISO con segundos y zona, por ejemplo `2027-06-01T10:00:00Z`. La vigencia no puede preceder a la publicación. Solo se puede archivar una publicación no vigente.
- `metadata` admite un arreglo u objeto JSON o un valor nulo, hasta 8192 bytes tras la serialización de Eloquent. Minimiza los datos y trata su contenido como entrada sin verificar. No envíes `acceptable_type`, `acceptable_id`, `user_id`, `recorded_at`, `ip_address` ni `user_agent`, tampoco dentro de metadatos. El servidor asigna la hora. La API solo obtiene la IP y el User Agent (hasta 1024 bytes UTF-8) si se habilitan `record_ip` y `record_user_agent` respectivamente. Ambos están desactivados por defecto.

## Integración con una SPA

```bash
curl https://example.test/api/policies/terms/es
```

```json
{
  "data": {
    "id": 42,
    "code": "terms",
    "title": "Condiciones",
    "locale": "es",
    "version": "2",
    "effective_at": "2026-03-01T10:00:00+00:00",
    "links": {
      "pdf": "https://example.test/api/policies/versions/42/pdf",
      "download": "https://example.test/api/policies/versions/42/download"
    }
  }
}
```

```bash
curl -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"metadata":{"channel":"spa"}}' https://example.test/api/policies/me/versions/42/accept

curl -H "Authorization: Bearer $ADMIN_TOKEN" -F 'file=@terms.pdf' \
  -F 'title=Condiciones' -F 'version=3' -F 'locale=es' \
  https://example.test/api/policies/admin/policies/7/versions
```

Conserva el ID presentado hasta que el usuario decida. Ante un 409 actualiza el catálogo y vuelve a presentar el documento antes de enviar otra decisión. Incluye las credenciales de la aplicación y la cabecera CSRF requerida para sesiones. Evita tokens en las URL. Usa los enlaces PDF recibidos. Para enlaces protegidos mediante tokens solicita el PDF con la cabecera de autorización. Desactivar el visor devuelve 404 y un enlace `pdf` nulo. Se mantiene la descarga. Si se desactiva el grupo público, ambos enlaces de pendientes son nulos.

Las rutas PDF devuelven `application/pdf`, sin envoltorio JSON. Las rutas públicas exigen el ID vigente para la política y el idioma. Un ID anterior devuelve 404. La descarga administrativa admite cualquier estado con el Gate correspondiente. Si falla la preparación de la copia verificada, la API devuelve 503.

Las consultas JSON, actualizaciones, transiciones y decisiones devuelven 200 con `data`. La creación de políticas y borradores devuelve 201. La eliminación devuelve 204 sin cuerpo, salvo las advertencias tras la confirmación descritas más abajo. Ejemplo de historial paginado.

```json
{
  "data": [
    {
      "id": 83,
      "version_id": 42,
      "action": "accepted",
      "recorded_at": "2026-03-02T09:30:00+00:00"
    }
  ],
  "meta": {
    "current_page": 1,
    "per_page": 20,
    "last_page": 1,
    "total": 1
  }
}
```

## Errores y escrituras confirmadas

En rutas reconocidas, los errores incluyen `error.code` estable y `error.message` traducido según el idioma de Laravel (inglés o español). Usa el código para decidir cómo actuar. Los fallos del enrutador y middleware previos pueden seguir el formato de la aplicación.

```json
{
  "error": {
    "code": "forbidden",
    "message": "Acceso denegado."
  }
}
```

| HTTP | Código | Significado |
| --- | --- | --- |
| 401 | `unauthenticated` | Falta un sujeto autenticado persistido |
| 403 | `forbidden` | Capacidad ausente o denegada |
| 404 | `not_found` | Recurso inexistente o no disponible para esta ruta o sujeto |
| 409 | `conflict` | Vigencia, estado o concurrencia |
| 422 | `invalid_input` | Entrada inválida o código reservado |
| 429 | `rate_limited` | Límite de solicitudes |
| 500 | `request_failed` | Error interno |
| 503 | `unavailable` | Almacenamiento, integridad o servicio no disponible |

Al convertir excepciones a JSON se conservan, si existen, `WWW-Authenticate` en 401, `Allow` en 405, `Retry-After` en 429 y 503 y las cabeceras de límites admitidas en 429. La API mantiene `application/json`, `nosniff` y `private, no-store`. La aplicación decide los métodos de autenticación y los límites.

**Si la escritura quedó confirmada con advertencias, no repitas la operación.** HTTP 200 sustituye la respuesta de éxito habitual, incluso en eliminaciones. Actualiza el recurso o listado y concilia los efectos de los listeners (`event_failed`) o los archivos obsoletos (`cleanup_failed`). Pueden aparecer ambas advertencias. Un fallo de operación seguido de un fallo de compensación devuelve 503 sin confirmación. Investiga resultados inciertos antes de reintentar.

```json
{
  "data": null,
  "committed": true,
  "retryable": false,
  "warnings": [
    {
      "code": "event_failed",
      "message": "Escritura confirmada. Falló la entrega del evento. No repitas la operación."
    }
  ]
}
```

Protege el almacenamiento y los archivos temporales. Cada solicitud de PDF requiere una lectura completa y espacio temporal para una copia verificada con SHA-256. Un cambio de publicación o reemplazo puede interrumpir la entrega tras enviar las cabeceras. Comprueba la longitud recibida. La huella no detecta contenido PDF malicioso. Revisa los archivos y desactiva la vista integrada para material no confiable. Consulta la [guía de almacenamiento y rutas web](README.es.md#configuración).
