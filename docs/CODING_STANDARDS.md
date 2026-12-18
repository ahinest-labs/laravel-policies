# Estándares de desarrollo

## Código y documentación

- Aplicar SOLID con responsabilidades acotadas. Reutilizar la API pública de Laravel. Introducir una abstracción solo para resolver una necesidad actual.
- Usar PSR-4 y PSR-12, identificadores técnicos en inglés, tipos explícitos y sintaxis compatible con PHP 8.1. Mantener las firmas legibles en una línea.
- Escribir en español el PHPDoc de cada clase y método. Enumerar los métodos y su propósito en la clase. Detallar efectos y restricciones que la firma no exprese. Los comentarios internos explican la intención.
- Mantener la documentación técnica en español y las guías e historiales públicos sincronizados en inglés y español. Separar las funciones disponibles del [trabajo pendiente](ROADMAP.md).

## Comprobaciones

Usar Composer 2.11 para reproducir la política de CI. Desde la raíz, ejecutar `composer validate --strict`, `composer install`, `composer check-platform-reqs` y `composer test` con PHP 8.3 como entorno de referencia. El proveedor se prueba con Testbench. La prueba de publicación crea y retira su archivo en la aplicación de prueba.

Instalar Pint por separado con `composer -d tools/pint install` y ejecutar `composer lint` con PHP 8.3. Pint 1.33 exige PHP 8.3 y queda fuera de la resolución del consumidor y de PHPUnit.

| Laravel | PHP en CI | Testbench | PHPUnit |
| --- | --- | --- | --- |
| 10.50.5 | 8.1, 8.2, 8.3 | 8.x | ^10.5 |
| 11.57.2 | 8.2, 8.3, 8.4 | 9.x | ^11.5 |
| 12.x | 8.2, 8.3, 8.4, 8.5 | 10.x | ^11.5 |
| 13.x | 8.3, 8.4, 8.5, 8.6 | 11.x | ^12.5.8 |

La [matriz](../.github/workflows/tests.yml) aplica restricciones temporales de Composer y comprueba las versiones instaladas. Para verificar una combinación se debe ejecutar la suite en el intérprete real. Una resolución con `config.platform.php` solo prueba que Composer encuentra dependencias.

## Laravel 10 y 11

Composer bloquea la resolución ordinaria de estas líneas por avisos de seguridad. Las pruebas aisladas de 10.50.5 y 11.57.2 permiten 35 avisos de `laravel/framework`. Solo Laravel 10 requiere también dos excepciones para `nesbot/carbon` 2.73.0. La [lista de identificadores](../.github/legacy-advisories.json) se aplica a una copia temporal del manifiesto mediante [`policy.advisories.ignore-id`](https://getcomposer.org/doc/06-config.md#policy-advisories-ignore-id) con `on-audit` en falso. Los avisos siguen presentes en `composer audit` y los nuevos bloquean la resolución.

Los mantenedores de Ahinest Labs deben revisar cada identificador al cambiar dependencias y retirarlo cuando exista una solución compatible o deje de aplicar. Limitar estas pruebas a entornos desechables sin secretos ni datos reales. Las dependencias afectadas conservan vulnerabilidades conocidas. Una prueba satisfactoria solo acredita la integración cubierta. No trasladar las excepciones a aplicaciones ni a la biblioteca.
