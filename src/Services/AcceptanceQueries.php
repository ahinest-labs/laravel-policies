<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Consulta las decisiones de un sujeto y las obligaciones actuales de cada idioma.
 *
 * - __construct() recibe el servicio de vigencia.
 * - latest() devuelve la última decisión explícita sobre una versión.
 * - hasAccepted() y hasAcceptedCurrent() comprueban aceptaciones explícitas.
 * - satisfiesRequirement() y pending() evalúan los indicadores actuales.
 * - history() filtra el historial acumulado.
 * - historyQuery() comparte los filtros con la paginación en base de datos.
 * - persisted() comprueba la identidad en la conexión de escritura.
 * - decisions() valida la identidad y ordena las decisiones del sujeto.
 * - pendingQuery() aplica la prioridad de la versión vigente en una consulta.
 */
final class AcceptanceQueries
{
    /**
     * Comparte con la publicación la selección de una versión por política e idioma.
     */
    public function __construct(private readonly VersionQueries $versions)
    {
    }

    /**
     * Incluye versiones sustituidas y políticas inactivas o eliminadas.
     */
    public function latest(Model $subject, PolicyVersion $version): ?PolicyAcceptance
    {
        return $this->decisions($subject)->where('policy_version_id', $version->getRawOriginal('id'))->first();
    }

    /**
     * Un rechazo o una retirada posterior deja sin efecto la aceptación de esta versión.
     */
    public function hasAccepted(Model $subject, PolicyVersion $version): bool
    {
        return $this->latest($subject, $version)?->action === PolicyAcceptanceAction::Accepted;
    }

    /**
     * Devuelve falso si no hay publicación vigente, incluso para políticas opcionales.
     */
    public function hasAcceptedCurrent(Model $subject, string $code, string $locale): bool
    {
        $current = $this->versions->current($code, $locale);

        return $current !== null && $this->hasAccepted($subject, $current);
    }

    /**
     * Sin una versión obligatoria vigente no hay requisito pendiente.
     */
    public function satisfiesRequirement(Model $subject, string $code, string $locale): bool
    {
        return !$this->pendingQuery($subject, $locale, $code)->exists();
    }

    /**
     * Carga también las políticas para que el consumidor pueda enumerarlas sin consultas individuales.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function pending(Model $subject, string $locale): Collection
    {
        return $this->pendingQuery($subject, $locale)
            ->with(['policy' => fn ($policy) => $policy->useWritePdo()])
            ->orderBy('policy_versions.policy_id')->get();
    }

    /**
     * Combina los filtros indicados sin excluir decisiones de políticas borradas lógicamente.
     *
     * @return Collection<int, PolicyAcceptance>
     */
    public function history(
        Model $subject,
        ?Policy $policy = null,
        ?PolicyVersion $version = null,
        ?PolicyAcceptanceAction $action = null
    ): Collection {
        return $this->historyQuery(
            $subject,
            $policy === null ? null : (int) $policy->getRawOriginal('id'),
            $version === null ? null : (int) $version->getRawOriginal('id'),
            $action
        )->get();
    }

    /**
     * Filtra antes de materializar el historial y no requiere consultar objetos de otros sujetos.
     *
     * @internal
     * @return Builder<PolicyAcceptance>
     */
    public function historyQuery(Model $subject, ?int $policyId, ?int $versionId, ?PolicyAcceptanceAction $action): Builder
    {
        $query = $this->decisions($subject);
        if ($policyId !== null) {
            $query->whereHas('policyVersion', fn (Builder $versions) => $versions->where('policy_id', $policyId));
        }
        if ($versionId !== null) {
            $query->where('policy_version_id', $versionId);
        }
        if ($action !== null) {
            $query->where('action', $action->value);
        }

        return $query;
    }

    /**
     * Respeta los alcances del sujeto y estabiliza su fila en la transacción de registro.
     *
     * @internal
     */
    public function persisted(Model $subject): bool
    {
        $id = $subject->getKey();
        if (!$subject->exists || $subject->isDirty($subject->getKeyName()) || (!is_int($id) && !is_string($id)) || (string) $id === '') {
            return false;
        }

        $subjects = $subject->newQuery()->useWritePdo();
        if ($subject->getConnection()->transactionLevel() > 0) {
            $subjects->sharedLock();
        }

        $stored = $subjects->find($id);

        return $stored !== null && (string) $stored->getKey() === (string) $id;
    }

    /**
     * Limita el historial al tipo e identificador exactos del sujeto.
     *
     * @return Builder<PolicyAcceptance>
     */
    private function decisions(Model $subject): Builder
    {
        $id = $subject->getKey();
        if (!$this->persisted($subject) || strlen((string) $id) > 64 || strlen($subject->getMorphClass()) > 255) {
            throw new InvalidArgumentException('El sujeto debe tener una identidad persistida válida.');
        }

        $type = (string) $subject->getMorphClass();

        // Las igualdades permiten usar el índice. HEX distingue los bytes que la intercalación equipara.
        return PolicyAcceptance::onWriteConnection()
            ->where('acceptable_type', $type)->where('acceptable_id', (string) $id)
            ->whereRaw('HEX(acceptable_type) = HEX(?) AND HEX(acceptable_id) = HEX(?)', [$type, (string) $id])
            ->orderByDesc('policy_acceptances.recorded_at')->orderByDesc('policy_acceptances.id');
    }

    /**
     * Obtiene solo la última acción de cada ámbito. Una decisión actual siempre tiene prioridad,
     * incluso ante la retirada posterior de una aceptación de otra versión.
     *
     * @return Builder<PolicyVersion>
     */
    private function pendingQuery(Model $subject, string $locale, ?string $code = null): Builder
    {
        $actions = $this->decisions($subject)->select('policy_acceptances.action')->limit(1);
        $explicit = (clone $actions)->whereColumn('policy_version_id', 'policy_versions.id');
        $previous = $actions->join('policy_versions as prior', 'prior.id', '=', 'policy_version_id')
            ->where('requirements.requires_reacceptance', false)
            ->whereColumn('prior.policy_id', 'policy_versions.policy_id')
            ->whereColumn('prior.locale', 'policy_versions.locale')
            ->whereColumn('prior.effective_at', '<', 'policy_versions.effective_at')
            ->whereColumn('prior.published_at', '<=', 'policy_acceptances.recorded_at')
            ->whereColumn('prior.effective_at', '<=', 'policy_acceptances.recorded_at');

        // DISTINCT impide que MariaDB fusione la subconsulta y evalúe decisiones por cada
        // versión histórica antes de seleccionar las vigentes. El id ya identifica cada fila.
        $required = $this->versions->currentForLocale($locale, $code)->distinct()
            ->join('policies as requirements', 'requirements.id', '=', 'policy_versions.policy_id')
            ->where('requirements.requires_acceptance', true)
            ->select('policy_versions.id')->selectSub($explicit, 'current_action')->selectSub($previous, 'prior_action');

        return PolicyVersion::onWriteConnection()->select('policy_versions.*')
            ->joinSub($required, 'decisions', 'decisions.id', '=', 'policy_versions.id')
            ->whereRaw("COALESCE(current_action, prior_action, '') <> ?", [PolicyAcceptanceAction::Accepted->value]);
    }
}
