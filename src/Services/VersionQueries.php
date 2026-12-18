<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Resuelve publicaciones por fecha de negocio, sin comparar números de versión.
 *
 * - __construct() comparte la normalización de idioma con los borradores.
 * - current() y currentAll() consultan la vigencia para un instante.
 * - currentForLocale() permite aplicar filtros adicionales sobre la vigencia de un idioma.
 * - scheduled() devuelve publicaciones futuras.
 * - history() incluye publicaciones terminadas.
 * - effective() selecciona la última entrada antes de evaluar su finalización.
 * - active() restringe las consultas públicas a políticas disponibles.
 */
final class VersionQueries
{
    /**
     * Usa el mismo formato de idioma que las rutas documentales.
     */
    public function __construct(private readonly DocumentPath $paths)
    {
    }

    /**
     * Devuelve la versión que regía en el instante indicado o ahora si se omite.
     */
    public function current(string $code, string $locale, ?DateTimeInterface $at = null): ?PolicyVersion
    {
        return $this->currentForLocale($locale, $code, $at)->first();
    }

    /**
     * Comparte la selección temporal con las consultas de aceptación.
     *
     * @internal
     * @return Builder<PolicyVersion>
     */
    public function currentForLocale(string $locale, ?string $code = null, ?DateTimeInterface $at = null): Builder
    {
        return $this->effective($at, $code)->where('policy_versions.locale', $this->paths->locale($locale));
    }

    /**
     * Devuelve como máximo una versión por política e idioma.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function currentAll(?DateTimeInterface $at = null): Collection
    {
        return $this->effective($at)->orderBy('policy_id')->orderBy('locale')->get();
    }

    /**
     * Lista las publicaciones pendientes de entrada en vigor en orden cronológico.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function scheduled(?string $code = null, ?string $locale = null): Collection
    {
        $now = Carbon::now('UTC')->toDateTimeString();
        $query = $this->active($code)->where('status', PolicyVersionStatus::Published->value)
            ->where('published_at', '<=', $now)->where('effective_at', '>', $now)->whereNull('ended_at');

        if ($locale !== null) {
            $query->where('locale', $this->paths->locale($locale));
        }

        return $query->orderBy('effective_at')->orderBy('id')->get();
    }

    /**
     * Consulta administrativa de publicaciones, incluso en políticas inactivas o eliminadas.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function history(string $code, ?string $locale = null): Collection
    {
        $query = PolicyVersion::onWriteConnection()
            ->whereHas('policy', fn (Builder $policy) => $policy->withTrashed()->where('code', $code))
            ->whereNotNull('published_at')->where('status', '!=', PolicyVersionStatus::Draft->value);

        if ($locale !== null) {
            $query->where('locale', $this->paths->locale($locale));
        }

        return $query->orderByDesc('published_at')->orderByDesc('id')->get();
    }

    /**
     * Una retirada previa a la vigencia nunca desplaza a la versión anterior.
     * Una posterior deja un intervalo sin versión hasta la siguiente entrada.
     */
    private function effective(?DateTimeInterface $at, ?string $code = null): Builder
    {
        $time = ($at ? Carbon::instance($at)->utc() : Carbon::now('UTC'))->toDateTimeString();
        $latest = PolicyVersion::query()->from('policy_versions as candidate')->select('candidate.id')
            ->whereColumn('candidate.policy_id', 'policy_versions.policy_id')
            ->whereColumn('candidate.locale', 'policy_versions.locale')
            ->where('candidate.status', '!=', PolicyVersionStatus::Draft->value)
            ->where('candidate.published_at', '<=', $time)
            ->where('candidate.effective_at', '<=', $time)
            ->where(function (Builder $query): void {
                $query->whereNull('candidate.ended_at')
                    ->orWhereColumn('candidate.ended_at', '>=', 'candidate.effective_at');
            })
            ->orderByDesc('candidate.effective_at')->orderByDesc('candidate.id')->limit(1);

        // Filtrar los estados terminales dentro de la subconsulta reactivaría versiones antiguas.
        return $this->active($code)->where('policy_versions.id', '=', $latest)
            ->where(function (Builder $query) use ($time): void {
                $query->where('status', PolicyVersionStatus::Published->value)
                    ->orWhere('ended_at', '>', $time);
            });
    }

    /**
     * El alcance de SoftDeletes y la activación se evalúan al consultar la política.
     */
    private function active(?string $code): Builder
    {
        return PolicyVersion::onWriteConnection()->whereHas('policy', function (Builder $policy) use ($code): void {
            $policy->where('is_active', true);
            if ($code !== null) {
                $policy->where('code', $code);
            }
        });
    }
}
