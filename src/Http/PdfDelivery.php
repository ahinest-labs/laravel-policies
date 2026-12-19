<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Comparte la entrega verificada entre las rutas web y la API.
 *
 * - __construct() recibe el contrato y el almacenamiento privado.
 * - stream() comprueba el documento al prepararlo y antes de emitir bytes.
 */
final class PdfDelivery
{
    /**
     * El llamador aplica la autorización antes de abrir el origen.
     */
    public function __construct(private readonly PoliciesContract $policies, private readonly PdfStorage $storage)
    {
    }

    /**
     * El selector conserva las restricciones de la ruta también en la comprobación final.
     *
     * @param Closure(): ?PolicyVersion $current
     */
    public function stream(Request $request, Closure $current, bool $inline = false): Response|StreamedResponse
    {
        if ($inline && config('policies.web.inline_pdf') !== true) {
            throw new NotFoundHttpException();
        }

        $version = $current();
        if ($version === null) {
            throw new NotFoundHttpException();
        }

        try {
            $copy = $this->storage->verifiedCopy($version, $this->policies->readDocument($version->id));
        } catch (Throwable $failure) {
            throw new RuntimeException('No se pudo preparar el PDF.', 0, $failure);
        }

        // Un borrador administrativo puede conservar el id y cambiar de documento.
        $unchanged = static function () use ($current, $version): bool {
            $latest = $current();

            return $latest?->id === $version->id && $latest->file_path === $version->file_path
                && $latest->checksum === $version->checksum && $latest->disk === $version->disk;
        };
        try {
            if (!$unchanged()) {
                throw new NotFoundHttpException();
            }
        } catch (Throwable $failure) {
            fclose($copy);

            throw $failure;
        }

        $disposition = $inline ? 'inline' : 'attachment';
        $locale = preg_match('/\A[a-z0-9-]{1,10}\z/', $version->locale) ? $version->locale : 'document';
        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="policy-' . $locale . '.pdf"',
            'Content-Length' => (string) $version->file_size,
            'Cache-Control' => PublicVersions::CACHE_CONTROL,
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
        ];

        if ($request->isMethod('HEAD')) {
            fclose($copy);

            return new Response('', 200, $headers);
        }

        return new StreamedResponse(static function () use ($copy, $unchanged): void {
            try {
                if ($unchanged()) {
                    // Acota cada escritura incluso si un búfer de salida procesa los bytes.
                    while (!feof($copy)) {
                        $bytes = fread($copy, 65536);
                        if ($bytes === false || ($bytes === '' && !feof($copy))) {
                            throw new RuntimeException('No se pudo leer la copia verificada.');
                        }

                        echo $bytes;
                    }
                }
            } catch (Throwable) {
                // Las cabeceras ya salieron. No insertar detalles internos en el cuerpo.
                HttpDiagnostics::report('pdf_stream_failed');
            } finally {
                fclose($copy);
            }
        }, 200, $headers);
    }
}
