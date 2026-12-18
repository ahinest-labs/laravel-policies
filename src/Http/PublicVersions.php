<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\DocumentPath;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Adapta las consultas de vigencia a las URL públicas y limita los datos entregados a Blade.
 *
 * - __construct() recibe el contrato y el normalizador de idiomas.
 * - listing() filtra las versiones vigentes y carga sus políticas en bloque.
 * - current() exige coincidencia exacta del código y del idioma normalizado.
 * - present() selecciona los únicos datos públicos de la versión.
 * - locale() traduce entradas inválidas a una ausencia sin idioma de reserva.
 */
final class PublicVersions
{
    public const CACHE_CONTROL = 'private, no-store, max-age=0, must-revalidate';

    /**
     * Utiliza las mismas consultas que la fachada y la integración por contrato.
     */
    public function __construct(private readonly PoliciesContract $policies, private readonly DocumentPath $paths)
    {
    }

    /**
     * Un filtro inválido se distingue de un catálogo sin publicaciones.
     *
     * @return list<array>|null
     */
    public function listing(Request $request): ?array
    {
        $filter = null;
        if ($request->query->has('locale')) {
            $filter = $this->locale($request->query('locale'));
            if ($filter === null) {
                return null;
            }
        }

        $versions = $this->policies->currentAll();
        if ($filter !== null) {
            $versions = $versions->whereStrict('locale', $filter);
        }

        $versions->load(['policy' => fn ($query) => $query->useWritePdo()->where('is_active', true)]);
        $items = [];
        foreach ($versions as $version) {
            if ($version->policy !== null && $this->locale($version->locale) === $version->locale) {
                $items[] = $this->present($version);
            }
        }

        return $items;
    }

    /**
     * La intercalación de la base de datos no debe crear alias públicos de otro código.
     */
    public function current(Request $request, string $code, string $locale): ?PolicyVersion
    {
        if (preg_match('/%(?:2f|5c|00)/i', $request->getPathInfo())) {
            return null;
        }

        $decoded = PolicyCode::decode($code);
        $language = $this->locale($locale);
        if ($decoded === null || $language === null) {
            return null;
        }

        $version = $this->policies->current($decoded, $language);
        if ($version === null || $version->locale !== $language) {
            return null;
        }

        $version->load(['policy' => fn ($query) => $query->useWritePdo()->where('is_active', true)]);

        return $version->policy?->code === $decoded ? $version : null;
    }

    /**
     * Excluye la ubicación, la huella, los indicadores privados y las relaciones de Eloquent.
     */
    public function present(PolicyVersion $version): array
    {
        return [
            'title' => $version->title,
            'type' => $version->policy->name,
            'locale' => $version->locale,
            'version' => $version->version,
            'effectiveAt' => $version->effective_at->toIso8601String(),
            'route' => ['code' => PolicyCode::segment($version->policy->code), 'locale' => $version->locale],
        ];
    }

    /**
     * Acepta los mismos idiomas que la creación de borradores.
     */
    private function locale(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        try {
            return $this->paths->locale($value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
