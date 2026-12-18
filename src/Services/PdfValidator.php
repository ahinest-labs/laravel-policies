<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use finfo;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RuntimeException;
use SplFileObject;

/**
 * Inspecciona el archivo temporal sin confiar en los datos del cliente.
 *
 * - __construct() recibe la configuración de Laravel.
 * - validate() comprueba la carga y calcula tamaño y SHA-256.
 * - checkStructure() reconoce la cabecera y las referencias finales del PDF.
 */
final class PdfValidator
{
    /**
     * Consulta el límite vigente en cada validación.
     */
    public function __construct(private readonly Repository $config)
    {
    }

    /**
     * Lee por bloques el contenido real. No analiza scripts ni objetos incrustados.
     *
     * @return array{file_size: int, checksum: string}
     * @throws InvalidArgumentException Si el documento no cumple los requisitos mínimos.
     */
    public function validate(UploadedFile $file): array
    {
        $limit = filter_var($this->config->get('policies.max_size_kb'), FILTER_VALIDATE_INT);
        if (!$limit || $limit < 1 || $limit > intdiv(PHP_INT_MAX, 1024)) {
            throw new InvalidArgumentException('El límite de tamaño en KB debe ser un entero positivo.');
        }

        if (!$file->isValid() || !$file->isFile() || !$file->isReadable()) {
            throw new InvalidArgumentException('La carga no es un archivo legible.');
        }

        $input = $file->openFile('rb');
        $size = $input->fstat()['size'];
        if ($size < 1 || $size > $limit * 1024) {
            throw new InvalidArgumentException('El tamaño del documento está fuera del intervalo permitido.');
        }

        $this->checkStructure($input, $size);
        $input->rewind();
        $hash = hash_init('sha256');
        $bytes = 0;
        while ($bytes < $size) {
            $chunk = $input->fread(min(65536, $size - $bytes));
            if ($chunk === false || $chunk === '') {
                throw new RuntimeException('Lectura incompleta de la carga.');
            }
            $bytes += strlen($chunk);
            hash_update($hash, $chunk);
        }

        return ['file_size' => $bytes, 'checksum' => hash_final($hash)];
    }

    /**
     * Admite una tabla de referencias clásica o un objeto de referencias comprimidas.
     */
    private function checkStructure(SplFileObject $input, int $size): void
    {
        $head = $input->fread(8192);
        if (!$head || (new finfo(FILEINFO_MIME_TYPE))->buffer($head) !== 'application/pdf'
            || !preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/', $head)) {
            throw new InvalidArgumentException('El contenido no tiene una cabecera PDF válida.');
        }

        $input->fseek(max(0, $size - 4096));
        $tail = $input->fread(4096);
        if (!$tail || !preg_match('/startxref\s+(\d+)\s+%%EOF\s*\z/', $tail, $match)) {
            throw new InvalidArgumentException('Falta el cierre del documento PDF.');
        }

        $offset = (int) $match[1];
        if ($offset < 9 || $offset >= $size || $input->fseek($offset) !== 0) {
            throw new InvalidArgumentException('Posición de referencias PDF inválida.');
        }

        $xref = $input->fread(4096);
        if (!$xref || !preg_match('~\A(?:xref\s+\d+\s+\d+\s+\d{10}\s+\d{5}\s+[fn]|\d+\s+\d+\s+obj\s*<<.*?/Type\s*/XRef\b)~s', $xref)) {
            throw new InvalidArgumentException('No se reconocen las referencias del PDF.');
        }
    }
}
