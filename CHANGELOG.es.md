# Laravel Policies — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## Sin publicar

### Añadido

- Modelos Eloquent para políticas, versiones por idioma y decisiones de sujetos polimórficos, con enumeraciones de cadena y metadatos JSON.
- Migraciones registradas automáticamente para SQLite y MariaDB. Ejecuta `php artisan migrate` para crear las tablas. Las claves foráneas impiden el borrado en cascada y el historial admite decisiones repetidas.
- Descubrimiento del proveedor en Laravel y publicación opcional de configuración con `policies-config`.
- Traducciones en inglés y español con espacio de nombres configurable.
- Pruebas de infraestructura y matriz de compatibilidad para Laravel 10–13. Laravel 10 y 11 requieren excepciones en pruebas aisladas por avisos de seguridad conocidos.
