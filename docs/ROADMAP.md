# Plan de trabajo hacia v1.0.0

| Fase | Estado | Alcance |
| --- | --- | --- |
| 0 | Aprobada | Diseño y definición del alcance y de los límites de la aplicación consumidora. |
| 1 | Aprobada | Infraestructura y configuración, proveedor, idiomas, pruebas iniciales, estilo, CI y documentación. |
| 1.1 | Aprobada | Exclusiones privadas y verificación de archivos ignorados. |
| 2 | Aprobada | Modelos `Policy`, `PolicyVersion` y `PolicyAcceptance`, enumeraciones, migraciones y persistencia en SQLite y MariaDB. |
| 3 | Implementada localmente | Validación básica, almacenamiento privado de PDF, lectura por streams, comprobación de integridad y gestión documental de borradores. |
| 4 | Pendiente | Versionado, publicación, vigencia, historial, integridad e inmutabilidad de documentos publicados. |
| 5 | Pendiente | Aceptación, rechazo, retirada por sujeto y versión, inmutabilidad del historial y consulta de aceptaciones pendientes. |
| 6 | Pendiente | Servicios, fachada, eventos, contratos, rutas web y endpoints de la API REST. |
| 7 | Pendiente | Seguridad, ampliación de pruebas y verificación de compatibilidad. |
| 8 | Pendiente | Documentación final y publicación de v1.0.0. |

La [arquitectura](ARCHITECTURE.md) delimita las responsabilidades del paquete y del consumidor. La versión objetivo todavía no se ha publicado.
