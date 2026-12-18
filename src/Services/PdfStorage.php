<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Filesystem\Factory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Lee documentos privados y coordina el almacenamiento con la persistencia.
 *
 * - __construct() recibe los servicios de configuración, discos, rutas y validación.
 * - exists(), readStream() y verify() consultan la ubicación persistida.
 * - verifiedCopy() prepara una copia temporal privada de los bytes comprobados.
 * - withUpload() entrega metadatos verificados a la acción y compensa fallos.
 * - removeUnreferenced() limpia archivos sin referencias.
 * - disk() valida la ubicación antes del acceso.
 * - referenced() protege ubicaciones reservadas en la base de datos.
 * - matches() compara bytes y huella sin cargar el documento en memoria.
 * - matchesStream() comparte la verificación entre el disco y la copia temporal.
 */
final class PdfStorage
{
    /**
     * Usa el administrador de discos de la aplicación, incluido el adaptador remoto que elija.
     */
    public function __construct(
        private readonly Repository $config,
        private readonly Factory $filesystems,
        private readonly DocumentPath $paths,
        private readonly PdfValidator $validator
    ) {
    }

    /**
     * Comprueba la presencia del archivo de una versión existente.
     */
    public function exists(int $versionId): bool
    {
        $version = PolicyVersion::findOrFail($versionId);

        return $this->disk($version->disk, $version->file_path)->fileExists($version->file_path);
    }

    /**
     * Abre el contenido sin verificarlo ni publicarlo. El consumidor debe cerrar el recurso.
     *
     * @return resource
     */
    public function readStream(int $versionId): mixed
    {
        $version = PolicyVersion::onWriteConnection()->findOrFail($versionId);
        $stream = $this->disk($version->disk, $version->file_path)->readStream($version->file_path);
        if (!is_resource($stream)) {
            throw new RuntimeException('No se pudo abrir el documento de la versión.');
        }

        return $stream;
    }

    /**
     * Consume y cierra el origen incluso si no admite reposicionamiento. El receptor cierra la copia.
     *
     * @internal
     * @param resource $source
     * @return resource
     */
    public function verifiedCopy(PolicyVersion $version, mixed $source): mixed
    {
        $copy = null;
        try {
            $copy = tmpfile();
            // Una copia local optimizada puede llegar al último byte sin activar todavía el indicador EOF.
            if ($copy === false || stream_copy_to_stream($source, $copy, $version->file_size) !== $version->file_size
                || fread($source, 1) !== '' || !feof($source) || !rewind($copy)
                || !$this->matchesStream($copy, $version->file_size, $version->checksum) || !rewind($copy)) {
                throw new RuntimeException('No se pudo preparar una copia íntegra del documento.');
            }

            return $copy;
        } catch (Throwable $failure) {
            if (is_resource($copy)) {
                fclose($copy);
            }

            throw $failure;
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }

    /**
     * Devuelve falso ante ausencia o alteración. Los fallos de lectura se propagan.
     */
    public function verify(int $versionId): bool
    {
        $version = PolicyVersion::onWriteConnection()->findOrFail($versionId);
        $disk = $this->disk($version->disk, $version->file_path);

        return $disk->fileExists($version->file_path)
            && $this->matches($disk, $version->file_path, $version->file_size, $version->checksum);
    }

    /**
     * Escribe y comprueba una clave nueva antes de iniciar la transacción de la acción.
     *
     * @internal
     * @param Closure(array): PolicyVersion $persist Operación que confirma los metadatos.
     */
    public function withUpload(int $policyId, string $locale, UploadedFile $file, Closure $persist): PolicyVersion
    {
        $metadata = $this->validator->validate($file);
        $name = $this->config->get('policies.disk');
        if (!is_string($name) || trim($name) === '' || strlen($name) > 100) {
            throw new InvalidArgumentException('Nombre de disco inválido.');
        }

        $path = $this->paths->generate($policyId, $locale);
        $disk = $this->disk($name, $path);
        if ($disk->exists($path) || $this->referenced($name, $path)) {
            throw new RuntimeException('La ubicación del documento ya está ocupada.');
        }

        try {
            if (!$disk->putFileAs(dirname($path), $file, basename($path), ['visibility' => 'private'])) {
                throw new RuntimeException('No se pudo escribir el documento.');
            }

            if (!$this->matches($disk, $path, $metadata['file_size'], $metadata['checksum'])) {
                throw new RuntimeException('La copia almacenada no coincide con la carga.');
            }

            return $persist(['disk' => $name, 'file_path' => $path, ...$metadata]);
        } catch (Throwable $failure) {
            // Una escritura fallida también puede dejar un objeto parcial.
            $this->removeUnreferenced($name, $path, $failure);

            throw $failure;
        }
    }

    /**
     * Conserva archivos compartidos o referenciados tras un resultado de commit incierto.
     *
     * @internal
     * @throws DocumentCleanupException Si la limpieza necesita intervención del consumidor.
     */
    public function removeUnreferenced(string $name, string $path, ?Throwable $failure = null): void
    {
        try {
            if ($this->referenced($name, $path)) {
                return;
            }

            $disk = $this->disk($name, $path);
            if (!$disk->delete($path)) {
                throw new RuntimeException('El disco no confirmó la eliminación del archivo.');
            }
        } catch (Throwable $cleanup) {
            throw new DocumentCleanupException($name, $path, $cleanup, $failure);
        }
    }

    /**
     * Consulta la conexión de escritura para incluir vínculos recién confirmados.
     */
    private function referenced(string $name, string $path): bool
    {
        return PolicyVersion::onWriteConnection()->where('disk', $name)->where('file_path', $path)->exists();
    }

    /**
     * Evita la selección implícita del disco predeterminado y los destinos públicos.
     */
    private function disk(string $name, string $path): FilesystemAdapter
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Falta el disco del documento.');
        }

        $disk = $this->filesystems->disk($name);
        if (!$disk instanceof FilesystemAdapter || ($disk->getConfig()['visibility'] ?? null) === 'public') {
            throw new RuntimeException('Se necesita un disco privado de Laravel.');
        }

        $this->paths->check($disk, $path);

        return $disk;
    }

    /**
     * Lee como máximo un byte adicional para detectar contenido anexado.
     */
    private function matches(FilesystemAdapter $disk, string $path, int $size, string $checksum): bool
    {
        $stream = $disk->readStream($path);
        if (!is_resource($stream)) {
            throw new RuntimeException('No se pudo leer el documento para verificar su integridad.');
        }

        try {
            return $this->matchesStream($stream, $size, $checksum);
        } finally {
            fclose($stream);
        }
    }

    /**
     * Requiere el final real del archivo y la huella registrada para esa versión.
     *
     * @param resource $stream
     */
    private function matchesStream(mixed $stream, int $size, string $checksum): bool
    {
        $hash = hash_init('sha256');
        $bytes = hash_update_stream($hash, $stream, $size + 1);

        return $bytes === $size && feof($stream) && hash_equals($checksum, hash_final($hash));
    }
}
