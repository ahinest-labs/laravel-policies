# Plan de trabajo de v1.0.0

| Fase | Estado | Alcance |
| --- | --- | --- |
| 0 | Aprobada | Diseño y definición del alcance y de los límites de la aplicación consumidora. |
| 1 | Aprobada | Infraestructura y configuración, proveedor, idiomas, pruebas iniciales, estilo, CI y documentación. |
| 1.1 | Aprobada | Exclusiones privadas y verificación de archivos ignorados. |
| 2 | Aprobada | Modelos `Policy`, `PolicyVersion` y `PolicyAcceptance`, enumeraciones, migraciones y persistencia en SQLite y MariaDB. |
| 3 | Aprobada | Validación básica, almacenamiento privado de PDF, lectura por streams, comprobación de integridad y gestión documental de borradores. |
| 4 | Aprobada | Publicación inmediata o anticipada, vigencia dinámica, historial, archivo, retirada y protección de versiones publicadas en Eloquent y las acciones. |
| 5 | Aprobada | Aceptación, rechazo y retirada por sujeto y versión, historial acumulativo protegido en instancias Eloquent, privacidad opcional y consultas de requisitos y pendientes por idioma. |
| 5.1 | Aprobada | Aislamiento exacto de tipos e identificadores de sujetos polimórficos. |
| 6.1 | Aprobada | Gestión de políticas, contrato, servicio integrador, fachada y eventos tras la confirmación. |
| 6.2 | Aprobada | Catálogo público de versiones vigentes, vistas Blade personalizables y visualización y descarga de PDF verificados. |
| 6.3 | Aprobada | [API REST](../API.es.md) opcional para consulta pública, decisiones propias y administración con Gates. |
| 7.1 | Aprobada | Revisión de seguridad y robustez, aislamiento de versiones privadas, diagnósticos y cabeceras HTTP. |
| 7.2 | Aprobada | Rendimiento de consultas, almacenamiento de PDF e integración con discos de Laravel. |
| 7.3 | Aprobada | [GitHub Actions](https://github.com/ahinest-labs/laravel-policies/actions/workflows/tests.yml) completó las 14 combinaciones con SQLite, la integración y concurrencia en MariaDB 10.11 y el control de estilo. Se verificaron la instalación desde consumidores y la distribución. |
| 8.1 | Aprobada | Metadatos de Composer, guías e historial bilingües y propuesta de notas de v1.0.0. |
| 8.2 | Cerrada | Publicación de [v1.0.0 en GitHub](https://github.com/ahinest-labs/laravel-policies/releases/tag/v1.0.0) y disponibilidad estable en [Packagist](https://packagist.org/packages/ahinest/laravel-policies#v1.0.0). |
| 8.3 | Cerrada | Instalación pública verificada en Laravel 13.48.0. Se comprobaron la distribución, el descubrimiento del proveedor, las migraciones, el contrato, la fachada, las rutas web predeterminadas y los indicadores públicos. |

Todas las fases de v1.0.0 están completas. La [verificación de la instalación pública](ARCHITECTURE.md#instalación-pública-de-v100) identifica la revisión distribuida y el entorno utilizado.
