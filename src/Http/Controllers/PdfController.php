<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Controllers;

use Ahinest\LaravelPolicies\Http\HttpDiagnostics;
use Ahinest\LaravelPolicies\Http\PdfDelivery;
use Ahinest\LaravelPolicies\Http\PublicVersions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Entrega documentos vigentes sin publicar el disco ni las rutas originales.
 *
 * - __construct() recibe la selección de vigencia y la entrega verificada.
 * - inline() permite la visualización nativa cuando está habilitada.
 * - download() solicita la descarga del documento.
 * - deliver() oculta los detalles de fallos de lectura o integridad.
 */
final class PdfController
{
    /**
     * Comparte la entrega con la API manteniendo el contrato de errores web.
     */
    public function __construct(private readonly PublicVersions $versions, private readonly PdfDelivery $delivery)
    {
    }

    /**
     * El acceso directo al visor también respeta la opción de la aplicación.
     */
    public function inline(Request $request, string $code, string $locale): Response|StreamedResponse
    {
        return $this->deliver($request, $code, $locale, true);
    }

    /**
     * La descarga sigue disponible con el visor deshabilitado.
     */
    public function download(Request $request, string $code, string $locale): Response|StreamedResponse
    {
        return $this->deliver($request, $code, $locale, false);
    }

    /**
     * Las rutas web mantienen el mismo 404 ante ausencia, retirada o error de almacenamiento.
     */
    private function deliver(Request $request, string $code, string $locale, bool $inline): Response|StreamedResponse
    {
        try {
            return $this->delivery->stream($request, fn () => $this->versions->current($request, $code, $locale), $inline);
        } catch (Throwable $failure) {
            if (!$failure instanceof NotFoundHttpException) {
                HttpDiagnostics::report('pdf_prepare_failed');
            }

            return new Response('', 404, ['Cache-Control' => PublicVersions::CACHE_CONTROL]);
        }
    }
}
