<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Controllers;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Http\PublicVersions;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Entrega documentos vigentes sin publicar el disco ni las rutas originales.
 *
 * - __construct() comparte el contrato, la selección pública y la verificación documental.
 * - inline() permite la visualización nativa cuando está habilitada.
 * - download() solicita la descarga del documento.
 * - deliver() verifica la copia y vuelve a comprobar la vigencia antes de transmitir.
 * - unavailable() oculta los detalles de fallos de lectura o integridad.
 */
final class PdfController
{
    /**
     * El contrato abre el origen una sola vez. El almacenamiento verifica la copia privada.
     */
    public function __construct(
        private readonly PoliciesContract $policies,
        private readonly PublicVersions $versions,
        private readonly PdfStorage $storage
    ) {
    }

    /**
     * El acceso directo al visor también respeta la opción de la aplicación.
     */
    public function inline(Request $request, string $code, string $locale): Response|StreamedResponse
    {
        if (config('policies.web.inline_pdf') !== true) {
            return $this->unavailable();
        }

        return $this->deliver($request, $code, $locale, 'inline');
    }

    /**
     * Usa siempre la disposición de descarga, incluso con el visor deshabilitado.
     */
    public function download(Request $request, string $code, string $locale): Response|StreamedResponse
    {
        return $this->deliver($request, $code, $locale, 'attachment');
    }

    /**
     * Una retirada durante la copia produce un 404. Tras enviar cabeceras solo se puede omitir el cuerpo.
     */
    private function deliver(Request $request, string $code, string $locale, string $disposition): Response|StreamedResponse
    {
        $current = fn (): ?PolicyVersion => $this->versions->current($request, $code, $locale);
        $version = $current();
        if ($version === null) {
            return $this->unavailable();
        }

        try {
            $copy = $this->storage->verifiedCopy($version, $this->policies->readDocument($version->id));
            if ($current()?->id !== $version->id) {
                fclose($copy);

                return $this->unavailable();
            }
        } catch (Throwable) {
            if (is_resource($copy ?? null)) {
                fclose($copy);
            }

            return $this->unavailable();
        }

        $headers = [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="policy-' . $version->locale . '.pdf"',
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

        return new StreamedResponse(static function () use ($copy, $current, $version): void {
            try {
                if ($current()?->id === $version->id) {
                    fpassthru($copy);
                }
            } catch (Throwable) {
                // Con cabeceras enviadas se interrumpe el cuerpo sin insertar detalles internos en el PDF.
                return;
            } finally {
                fclose($copy);
            }
        }, 200, $headers);
    }

    /**
     * No diferencia ante el cliente entre ausencia, retirada y un documento no verificable.
     */
    private function unavailable(): Response
    {
        return new Response('', 404, ['Cache-Control' => PublicVersions::CACHE_CONTROL]);
    }
}
