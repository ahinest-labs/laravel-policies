<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Controllers;

use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Http\Api\Requests\PublicRequest;
use Ahinest\LaravelPolicies\Http\Api\Resources\PublicVersionResource;
use Ahinest\LaravelPolicies\Http\PdfDelivery;
use Ahinest\LaravelPolicies\Http\PublicVersions;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ofrece el catálogo vigente por código y el documento por versión concreta.
 *
 * - __construct() comparte la selección y la entrega con la web.
 * - index() lista el catálogo con filtro opcional de idioma.
 * - show() resuelve una publicación exacta.
 * - pdf() permite la presentación integrada.
 * - download() solicita el archivo adjunto.
 */
final class PublicController extends ApiController
{
    /**
     * Ambos servicios utilizan el contrato del paquete.
     */
    public function __construct(private readonly PublicVersions $versions, private readonly PdfDelivery $delivery)
    {
    }

    /**
     * Distingue el idioma inválido del listado vacío.
     */
    public function index(PublicRequest $request): JsonResponse
    {
        $versions = $this->versions->collection($request);

        return $versions === null ? ApiErrors::error(422) : $this->data(PublicVersionResource::collection($versions));
    }

    /**
     * La selección exige el código completo y el idioma solicitado.
     */
    public function show(PublicRequest $request, string $code, string $locale): JsonResponse
    {
        $version = $this->versions->current($request, $code, $locale);

        return $version === null ? ApiErrors::error(404) : $this->data(new PublicVersionResource($version));
    }

    /**
     * Comprueba que la versión siga vigente antes de enviar el PDF.
     */
    public function pdf(PublicRequest $request, int $id): Response
    {
        return $this->delivery->stream($request, fn () => $this->versions->byId($request, $id), true);
    }

    /**
     * La descarga no depende de la opción del visor.
     */
    public function download(PublicRequest $request, int $id): Response
    {
        return $this->delivery->stream($request, fn () => $this->versions->byId($request, $id));
    }
}
