<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Services;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\EndPublication;
use Ahinest\LaravelPolicies\Actions\ManagePolicy;
use Ahinest\LaravelPolicies\Actions\ModifyDraft;
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Actions\RecordDecision;
use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;

/**
 * Delega en las acciones y consultas sin añadir transacciones ni eventos.
 *
 * - __construct() recibe las operaciones del dominio.
 * - createPolicy() y updatePolicy() mantienen el catálogo.
 * - deletePolicy() y restorePolicy() gestionan el borrado lógico.
 * - find() y all() consultan las políticas.
 * - createDraft(), replaceDraft() y deleteDraft() gestionan los borradores.
 * - publish(), archive() y withdrawVersion() controlan la publicación.
 * - verifyDocument() y readDocument() acceden al PDF privado.
 * - current(), currentAll(), scheduled() y versions() consultan las publicaciones.
 * - currentForLocale() limita el catálogo público antes de hidratar los modelos.
 * - accept(), decline() y withdrawAcceptance() registran decisiones.
 * - latestDecision() y acceptanceHistory() consultan el historial.
 * - hasAccepted() y hasAcceptedCurrent() comprueban aceptaciones explícitas.
 * - satisfiesRequirement() y pending() evalúan los requisitos.
 */
final class PoliciesManager implements PoliciesContract
{
    /**
     * El contenedor proporciona las mismas acciones disponibles para uso directo.
     */
    public function __construct(
        private readonly ManagePolicy $policies,
        private readonly CreateDraft $drafts,
        private readonly ModifyDraft $modify,
        private readonly PublishVersion $publishVersion,
        private readonly EndPublication $end,
        private readonly PdfStorage $storage,
        private readonly VersionQueries $versions,
        private readonly RecordDecision $record,
        private readonly AcceptanceQueries $decisions
    ) {
    }

    /**
     * Crea una política con código único y nombre obligatorio.
     */
    public function createPolicy(array $attributes): Policy
    {
        return $this->policies->create($attributes);
    }

    /**
     * Actualiza los campos permitidos excepto el código.
     */
    public function updatePolicy(Policy $policy, array $attributes): Policy
    {
        return $this->policies->update($policy, $attributes);
    }

    /**
     * Elimina lógicamente sin borrar documentos ni decisiones.
     */
    public function deletePolicy(Policy $policy): void
    {
        $this->policies->delete($policy);
    }

    /**
     * Restaura la política conservando su activación.
     */
    public function restorePolicy(Policy $policy): Policy
    {
        return $this->policies->restore($policy);
    }

    /**
     * Busca por código, incluidas las políticas inactivas.
     */
    public function find(string $code, bool $withTrashed = false): ?Policy
    {
        return $this->policies->find($code, $withTrashed);
    }

    /**
     * Lista las políticas por código.
     *
     * @return Collection<int, Policy>
     */
    public function all(bool $withTrashed = false): Collection
    {
        return $this->policies->all($withTrashed);
    }

    /**
     * Crea un borrador con un PDF verificado.
     */
    public function createDraft(
        int $policyId,
        string $title,
        string $version,
        string $locale,
        UploadedFile $file
    ): PolicyVersion {
        return $this->drafts->execute($policyId, $title, $version, $locale, $file);
    }

    /**
     * Reemplaza el PDF de un borrador editable.
     */
    public function replaceDraft(PolicyVersion $version, UploadedFile $file): PolicyVersion
    {
        return $this->modify->replace($version, $file);
    }

    /**
     * Elimina el borrador y limpia el archivo sin referencias.
     */
    public function deleteDraft(PolicyVersion $version): void
    {
        $this->modify->delete($version);
    }

    /**
     * Publica de inmediato o con entrada en vigor futura.
     */
    public function publish(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null): PolicyVersion
    {
        return $this->publishVersion->execute($version, $effectiveAt);
    }

    /**
     * Archiva una publicación que no esté vigente.
     */
    public function archive(PolicyVersion $version): PolicyVersion
    {
        return $this->end->archive($version);
    }

    /**
     * Retira una publicación sin borrar su historial.
     */
    public function withdrawVersion(PolicyVersion $version): PolicyVersion
    {
        return $this->end->withdraw($version);
    }

    /**
     * Comprueba el tamaño y la huella del PDF.
     */
    public function verifyDocument(int $versionId): bool
    {
        return $this->storage->verify($versionId);
    }

    /**
     * Abre un recurso interno que el consumidor debe autorizar y cerrar.
     *
     * @return resource
     */
    public function readDocument(int $versionId): mixed
    {
        return $this->storage->readStream($versionId);
    }

    /**
     * Consulta la versión vigente en el instante indicado.
     */
    public function current(string $code, string $locale, ?DateTimeInterface $at = null): ?PolicyVersion
    {
        return $this->versions->current($code, $locale, $at);
    }

    /**
     * Obtiene versiones vigentes por política e idioma.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function currentAll(?DateTimeInterface $at = null): Collection
    {
        return $this->versions->currentAll($at);
    }

    /**
     * Conserva el orden del catálogo aplicando el idioma en la consulta de vigencia.
     *
     * @internal
     * @return Collection<int, PolicyVersion>
     */
    public function currentForLocale(string $locale): Collection
    {
        return $this->versions->currentForLocale($locale)->orderBy('policy_id')->orderBy('locale')->get();
    }

    /**
     * Lista publicaciones con vigencia futura.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function scheduled(?string $code = null, ?string $locale = null): Collection
    {
        return $this->versions->scheduled($code, $locale);
    }

    /**
     * Consulta el historial administrativo de publicaciones.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function versions(string $code, ?string $locale = null): Collection
    {
        return $this->versions->history($code, $locale);
    }

    /**
     * Acepta la versión vigente presentada.
     */
    public function accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
    {
        return $this->record->accept($subject, $version, $context);
    }

    /**
     * Rechaza la versión vigente presentada.
     */
    public function decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
    {
        return $this->record->decline($subject, $version, $context);
    }

    /**
     * Retira una aceptación explícita incluso si la versión es histórica.
     */
    public function withdrawAcceptance(
        Model $subject,
        PolicyVersion $version,
        ?DecisionContext $context = null
    ): PolicyAcceptance {
        return $this->record->withdraw($subject, $version, $context);
    }

    /**
     * Obtiene la última decisión explícita de esta versión.
     */
    public function latestDecision(Model $subject, PolicyVersion $version): ?PolicyAcceptance
    {
        return $this->decisions->latest($subject, $version);
    }

    /**
     * Comprueba la aceptación efectiva de una versión.
     */
    public function hasAccepted(Model $subject, PolicyVersion $version): bool
    {
        return $this->decisions->hasAccepted($subject, $version);
    }

    /**
     * Comprueba la aceptación explícita de la versión vigente.
     */
    public function hasAcceptedCurrent(Model $subject, string $code, string $locale): bool
    {
        return $this->decisions->hasAcceptedCurrent($subject, $code, $locale);
    }

    /**
     * Evalúa el requisito con los indicadores actuales.
     */
    public function satisfiesRequirement(Model $subject, string $code, string $locale): bool
    {
        return $this->decisions->satisfiesRequirement($subject, $code, $locale);
    }

    /**
     * Obtiene las versiones pendientes del idioma indicado.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function pending(Model $subject, string $locale): Collection
    {
        return $this->decisions->pending($subject, $locale);
    }

    /**
     * Consulta el historial con filtros combinables.
     *
     * @return Collection<int, PolicyAcceptance>
     */
    public function acceptanceHistory(
        Model $subject,
        ?Policy $policy = null,
        ?PolicyVersion $version = null,
        ?PolicyAcceptanceAction $action = null
    ): Collection {
        return $this->decisions->history($subject, $policy, $version, $action);
    }
}
