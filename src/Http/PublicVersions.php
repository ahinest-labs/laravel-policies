<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\DocumentPath;
use Ahinest\LaravelPolicies\Services\PoliciesManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Adapta las consultas de vigencia a las URL públicas y limita los datos entregados a Blade.
 *
 * - __construct() recibe el contrato y el normalizador de idiomas.
 * - listing() filtra las versiones vigentes y carga sus políticas en bloque.
 * - collection() comparte la selección de versiones entre Blade y la API.
 * - current() exige coincidencia exacta del código y del idioma normalizado.
 * - byId() exige que la versión solicitada continúe vigente.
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
        return $this->collection($request)?->map($this->present(...))->all();
    }

    /**
     * La presentación se delega a la vista o al recurso JSON correspondiente.
     *
     * @return Collection<int, PolicyVersion>|null
     */
    public function collection(Request $request): ?Collection
    {
        $filter = null;
        if ($request->query->has('locale')) {
            $filter = $this->locale($request->query('locale'));
            if ($filter === null) {
                return null;
            }
        }

        // Los contratos personalizados conservan su propia selección. La igualdad estricta
        // posterior también protege frente a intercalaciones insensibles del motor.
        $versions = $filter !== null && $this->policies instanceof PoliciesManager
            ? $this->policies->currentForLocale($filter)
            : $this->policies->currentAll();
        if ($filter !== null) {
            $versions = $versions->whereStrict('locale', $filter);
        }

        $versions->load(['policy' => fn ($query) => $query->useWritePdo()->where('is_active', true)]);

        return $versions->filter(fn (PolicyVersion $version) => $version->policy !== null
            && $this->locale($version->locale) === $version->locale)->values();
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
     * La búsqueda por identidad no debe entregar el documento sucesor.
     */
    public function byId(Request $request, int $id): ?PolicyVersion
    {
        // Obtener solo la clave pública. La subconsulta de Policy respeta el borrado lógico.
        $candidate = PolicyVersion::onWriteConnection()->select('locale')
            ->addSelect(['policy_code' => Policy::query()->select('code')->whereColumn('policies.id', 'policy_versions.policy_id')])
            ->find($id);
        if ($candidate?->policy_code === null) {
            return null;
        }

        $current = $this->current($request, PolicyCode::segment($candidate->policy_code), $candidate->locale);

        return $current?->id === $id ? $current : null;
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
