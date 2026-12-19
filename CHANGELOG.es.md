# Laravel Policies — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Sin publicar

### Añadido

- [API REST opcional](API.es.md) con 26 rutas para catálogo y PDF vigentes, decisiones propias e historial paginado y administración por Gates. La API y los dos grupos privados requieren activación explícita.
- Respuestas JSON en español e inglés y advertencias que confirman la escritura cuando falla la entrega de eventos o la limpieza documental. No repitas una operación confirmada.

- Rutas públicas de solo lectura para políticas vigentes y entrega de PDF verificados por stream. **Las rutas y el visor están habilitados por defecto.** Revisa el acceso antes de desplegar o define `POLICIES_WEB_ENABLED=false`. Reconstruye las cachés de configuración y rutas después de los cambios.
- Páginas Blade en español e inglés, filtro de idioma, segmentos reversibles para los códigos de política y vistas personalizables mediante `policies-views`.
- La entrega verifica una copia temporal privada y vuelve a comprobar la vigencia. Reserva espacio temporal para solicitudes simultáneas. Define `POLICIES_WEB_INLINE_PDF=false` para conservar la descarga sin el visor integrado.
- `PoliciesContract`, `PoliciesManager` y la fachada `Policies` ofrecen una interfaz compartida para catálogo, documentos, publicaciones e historial de aceptaciones.
- Creación y actualización validadas, borrado lógico, restauración y consultas administrativas de políticas. Se conservan versiones, PDF y decisiones tras el borrado lógico.
- Trece eventos de Laravel notifican cambios confirmados. `EventDispatchException` distingue un fallo de entrega de un fallo de escritura y conserva cualquier error simultáneo de limpieza documental.
- `RecordDecision` registra aceptación, rechazo y retirada para un sujeto y una versión concretos. Los reintentos consecutivos devuelven la misma entrada. El registro de IP y User Agent está desactivado por defecto.
- `AcceptanceQueries` distingue la aceptación explícita del cumplimiento de un requisito y permite consultar versiones pendientes por idioma e historial filtrado.
- Vigencia inmediata o programada, archivo y retirada explícitos y consultas de vigencia e historial.
- Verificación de integridad del PDF al publicar, serialización de cambios por política y protección contra edición y borrado de instancias Eloquent publicadas.
- Una migración añade `policy_versions.ended_at` para distinguir cancelaciones anticipadas de retiradas posteriores. Ejecuta `php artisan migrate` antes de usar las acciones. No se pueden deducir fechas históricas ausentes.
- Almacenamiento privado de PDF en discos configurables de Laravel, validación básica del contenido con Fileinfo de PHP, lectura por streams y verificación SHA-256.
- Creación, reemplazo y eliminación de documentos en borrador con detección de copias obsoletas y limpieza ante fallos. Puede ser necesario conciliar los archivos y la base de datos.
- Modelos Eloquent para políticas, versiones por idioma y decisiones de sujetos polimórficos, con enumeraciones de cadena y metadatos JSON.
- Migraciones registradas automáticamente para SQLite y MariaDB. Ejecuta `php artisan migrate` para crear las tablas. Las claves foráneas impiden el borrado en cascada y el historial admite decisiones repetidas.
- Descubrimiento del proveedor en Laravel y publicación opcional de configuración con `policies-config`.
- Traducciones en inglés y español con espacio de nombres configurable.
- Matriz de 14 combinaciones de PHP y Laravel 10–13 con SQLite. CI incluye un trabajo independiente para la integración y la concurrencia real en MariaDB 10.11. Laravel 10 y 11 están fuera de soporte de seguridad y requieren excepciones específicas en CI aislada.

### Cambios

- El catálogo predeterminado filtra el idioma en SQL. Se reducen las consultas al entregar documentos por ID y las evaluaciones de decisiones históricas al consultar requisitos y pendientes en MariaDB. No se requieren migraciones.
- La entrega de PDF envía la copia verificada en bloques de hasta 64 KiB para limitar el pico de memoria al procesar la salida.
- Los códigos de política son inmutables tras la creación en las escrituras de instancia Eloquent. `DocumentCleanupException::$committed` identifica la limpieza posterior a un cambio confirmado.
- Las instancias persistidas de `PolicyAcceptance` rechazan cambios y eliminaciones. La lectura y la escritura de `recorded_at` usan UTC. Las decisiones no requieren cambios de esquema.
- Usa `PublishVersion` y `EndPublication` para las transiciones. Las escrituras ordinarias de instancia se limitan a borradores. Las fechas de negocio usan UTC con precisión de segundos.

### Corregido

- Las decisiones personales devuelven 404 ante borradores y publicaciones futuras sin historial propio. Se conserva el conflicto 409 al perder vigencia una publicación.
- La conversión de errores a JSON conserva las cabeceras pertinentes de autenticación y límites de solicitudes.
- Los fallos internos de API y PDF y las advertencias tras la confirmación se comunican a Laravel con diagnósticos resumidos. Un fallo del diagnóstico conserva el resultado de la operación.

- Las consultas de aceptación y los reintentos ahora exigen coincidencia exacta del tipo polimórfico y el identificador. Las intercalaciones que ignoran mayúsculas o acentos podían devolver la decisión de otro sujeto. No se requiere migración.
