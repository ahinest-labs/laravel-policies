# Laravel Policies — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## v1.0.0 — 2026-12-18

### Funcionalidades

- Catálogo de políticas legales con versiones por idioma, borradores de PDF privados, publicación inmediata o futura, archivo y retirada. La vigencia se calcula en UTC sin tareas programadas.
- Historial de aceptaciones, rechazos y retiradas por sujeto y versión. Las consultas distinguen la aceptación explícita de los requisitos satisfechos y permiten consultar pendientes por idioma.
- Integración mediante `PoliciesContract`, la fachada `Policies` y eventos de dominio después de confirmar los cambios. Incluye vistas Blade personalizables, traducciones en inglés y español y una [API REST opcional](API.es.md) con 26 rutas.

### Seguridad y rendimiento

- Las consultas de decisiones comparan exactamente el tipo y el identificador de cada sujeto. Los bloqueos de base de datos protegen las transiciones y los reintentos idempotentes.
- El catálogo filtra por idioma en SQL. MariaDB limita la evaluación de requisitos a las versiones vigentes. La entrega por ID reduce las consultas y transmite la copia verificada por tamaño y SHA-256 en bloques de hasta 64 KiB.
- Las rutas web y el visor están activos por defecto. La API está desactivada. Revisa el acceso antes del despliegue. La aplicación controla la autenticación, la autorización, el análisis de archivos, las cookies y el cumplimiento normativo.

### Compatibilidad y límites

- Laravel 10–13 y PHP desde 8.1 según la [matriz de compatibilidad](README.es.md#requisitos-y-compatibilidad). Laravel 10 y 11 ya no reciben correcciones de seguridad.
- Integración comprobada con SQLite y MariaDB 10.11 y almacenamiento privado local y compatible con S3 mediante MinIO. AWS S3 queda sin verificar directamente.
- El almacenamiento y la base de datos no comparten una transacción. Si una escritura confirmada genera advertencias de limpieza o de entrega de eventos, revisa sus efectos sin repetir la operación.
