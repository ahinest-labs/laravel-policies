<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Controllers;

use Ahinest\LaravelPolicies\Http\PublicVersions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Presenta únicamente el catálogo público de políticas vigentes.
 *
 * - __construct() recibe la selección de versiones públicas.
 * - index() presenta el listado con filtro de idioma opcional.
 * - show() presenta los datos de una versión y las acciones disponibles.
 * - page() aplica el espacio de traducciones y evita reutilizar respuestas antiguas.
 */
final class PolicyController
{
    /**
     * Comparte la selección de documentos con las respuestas PDF.
     */
    public function __construct(private readonly PublicVersions $versions)
    {
    }

    /**
     * Un catálogo vacío es válido. Un filtro mal formado no devuelve todos los idiomas.
     */
    public function index(Request $request): Response
    {
        $items = $this->versions->listing($request);
        if ($items === null) {
            return new Response('', 404, ['Cache-Control' => PublicVersions::CACHE_CONTROL]);
        }

        return $this->page('index', [
            'items' => $items,
            'languages' => array_unique(array_column($items, 'locale')),
            'filtered' => $request->query->has('locale'),
        ]);
    }

    /**
     * La descarga de una versión vigente es independiente de la vista integrada.
     */
    public function show(Request $request, string $code, string $locale): Response
    {
        $version = $this->versions->current($request, $code, $locale);
        if ($version === null) {
            return new Response('', 404, ['Cache-Control' => PublicVersions::CACHE_CONTROL]);
        }

        return $this->page('show', [
            'item' => $this->versions->present($version),
            'inline' => config('policies.web.inline_pdf') === true,
        ]);
    }

    /**
     * Las plantillas reciben campos públicos y claves de traducción configurables.
     */
    private function page(string $view, array $data): Response
    {
        $data['messages'] = config('policies.translation_namespace') . '::messages.';

        return response()->view('policies::' . $view, $data, 200, ['Cache-Control' => PublicVersions::CACHE_CONTROL]);
    }
}
