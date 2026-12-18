# Laravel Policies — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Sin publicar

### Añadido

- Vigencia inmediata o programada, archivo y retirada explícitos y consultas de vigencia e historial.
- Verificación de integridad del PDF al publicar, serialización de cambios por política y protección contra edición y borrado de instancias Eloquent publicadas.
- Una migración añade `policy_versions.ended_at` para distinguir cancelaciones anticipadas de retiradas posteriores. Ejecuta `php artisan migrate` antes de usar las acciones. No se pueden deducir fechas históricas ausentes.
- Almacenamiento privado de PDF en discos configurables de Laravel, validación básica del contenido con Fileinfo de PHP, lectura por streams y verificación SHA-256.
- Creación, reemplazo y eliminación de documentos en borrador con detección de copias obsoletas y limpieza ante fallos. Puede ser necesario conciliar los archivos y la base de datos.
- Modelos Eloquent para políticas, versiones por idioma y decisiones de sujetos polimórficos, con enumeraciones de cadena y metadatos JSON.
- Migraciones registradas automáticamente para SQLite y MariaDB. Ejecuta `php artisan migrate` para crear las tablas. Las claves foráneas impiden el borrado en cascada y el historial admite decisiones repetidas.
- Descubrimiento del proveedor en Laravel y publicación opcional de configuración con `policies-config`.
- Traducciones en inglés y español con espacio de nombres configurable.
- Pruebas de infraestructura y matriz de compatibilidad para Laravel 10–13. Laravel 10 y 11 requieren excepciones en pruebas aisladas por avisos de seguridad conocidos.

### Cambios

- Usa `PublishVersion` y `EndPublication` para las transiciones. Las escrituras ordinarias de instancia se limitan a borradores. Las fechas de negocio usan UTC con precisión de segundos.
