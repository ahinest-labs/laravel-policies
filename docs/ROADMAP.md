# Plan de trabajo hacia v1.0.0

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
| 6.3 | Implementada localmente | [API REST](../API.es.md) opcional para consulta pública, decisiones propias y administración con Gates. |
| 7.1 | Aprobada | Revisión de seguridad y robustez, aislamiento de versiones privadas, diagnósticos y cabeceras HTTP. |
| 7.2 | Aprobada | Rendimiento de consultas, almacenamiento de PDF e integración con discos de Laravel. |
| 7.3 | Pendiente de CI | Matriz de 14 combinaciones con SQLite, integración y concurrencia en MariaDB 10.11, instalación desde consumidores y distribución. |
| 8 | Pendiente | Documentación final y publicación de v1.0.0. |

La [arquitectura](ARCHITECTURE.md) delimita las responsabilidades del paquete y del consumidor. La versión objetivo todavía no se ha publicado.
