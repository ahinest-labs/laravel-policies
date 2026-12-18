<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use SplFileInfo;

/**
 * Construye y delimita las claves de almacenamiento de los documentos.
 *
 * - __construct() recibe la configuración del directorio.
 * - locale() normaliza un identificador de idioma.
 * - generate() asigna un nombre independiente de la carga.
 * - check() protege el acceso a las rutas nuevas y persistidas.
 */
final class DocumentPath
{
    /**
     * El directorio configurado solo interviene al generar nuevas claves.
     */
    public function __construct(private readonly Repository $config)
    {
    }

    /**
     * Admite idioma y una región o escritura opcional dentro de los diez caracteres del esquema.
     */
    public function locale(string $locale): string
    {
        $locale = strtolower(str_replace('_', '-', trim($locale)));
        if (!preg_match('/\A[a-z]{2,3}(?:-(?:[a-z]{2}|[a-z]{4}|[0-9]{3}))?\z/', $locale)) {
            throw new InvalidArgumentException('Idioma inválido para el documento.');
        }

        return $locale;
    }

    /**
     * Omite el código de política, el título, la versión y el nombre original.
     */
    public function generate(int $policyId, string $locale): string
    {
        $directory = $this->config->get('policies.directory');
        if (!is_string($directory)) {
            throw new InvalidArgumentException('Directorio de documentos inválido.');
        }

        return rtrim($directory, '/') . '/' . $policyId . '/' . $this->locale($locale) . '/' . Str::uuid() . '.pdf';
    }

    /**
     * Rechaza rutas externas y enlaces locales antes de acceder al disco mediante Laravel.
     */
    public function check(FilesystemAdapter $disk, string $path): void
    {
        $segments = explode('/', $path);
        $filename = array_pop($segments);
        if (strlen($path) > 1024 || count($segments) < 3 || !str_ends_with($filename, '.pdf')
            || !Str::isUuid(substr($filename, 0, -4))) {
            throw new InvalidArgumentException('Ruta de documento inválida.');
        }

        foreach ($segments as $segment) {
            if (!preg_match('/\A[a-zA-Z0-9_-]{1,255}\z/', $segment)) {
                throw new InvalidArgumentException('Segmento de directorio inválido.');
            }
        }

        // El disco simulado de Laravel es local y puede no declarar driver.
        if (($disk->getConfig()['driver'] ?? 'local') !== 'local') {
            return;
        }

        $root = (new SplFileInfo($disk->path('')))->getRealPath();
        $relative = '';
        foreach ([...$segments, $filename] as $segment) {
            $relative .= ($relative === '' ? '' : '/') . $segment;
            $entry = new SplFileInfo($disk->path($relative));
            $resolved = $entry->getRealPath();
            if ($entry->isLink() || ($resolved !== false && ($root === false
                || !str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)))) {
                throw new RuntimeException('El documento debe permanecer dentro de la raíz del disco, sin enlaces.');
            }
        }
    }
}
