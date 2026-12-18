<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Contracts;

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
 * Interfaz pública de integración. El consumidor autoriza cada operación.
 *
 * - createPolicy() y updatePolicy() mantienen el catálogo.
 * - deletePolicy() y restorePolicy() gestionan el borrado lógico.
 * - find() y all() consultan las políticas.
 * - createDraft(), replaceDraft() y deleteDraft() gestionan los borradores.
 * - publish(), archive() y withdrawVersion() controlan la publicación.
 * - verifyDocument() y readDocument() acceden al PDF privado.
 * - current(), currentAll(), scheduled() y versions() consultan las publicaciones.
 * - accept(), decline() y withdrawAcceptance() registran decisiones.
 * - latestDecision() y acceptanceHistory() consultan el historial.
 * - hasAccepted() y hasAcceptedCurrent() comprueban aceptaciones explícitas.
 * - satisfiesRequirement() y pending() evalúan los requisitos.
 */
interface PoliciesContract
{
    /**
     * Crea una política con código único y nombre obligatorio.
     */
    public function createPolicy(array $attributes): Policy;

    /**
     * Actualiza los campos permitidos excepto el código.
     */
    public function updatePolicy(Policy $policy, array $attributes): Policy;

    /**
     * Elimina lógicamente sin borrar documentos ni decisiones.
     */
    public function deletePolicy(Policy $policy): void;

    /**
     * Restaura la política conservando su activación.
     */
    public function restorePolicy(Policy $policy): Policy;

    /**
     * Busca por código, incluidas las políticas inactivas.
     */
    public function find(string $code, bool $withTrashed = false): ?Policy;

    /**
     * Lista las políticas por código.
     *
     * @return Collection<int, Policy>
     */
    public function all(bool $withTrashed = false): Collection;

    /**
     * Crea un borrador con un PDF verificado.
     */
    public function createDraft(
        int $policyId,
        string $title,
        string $version,
        string $locale,
        UploadedFile $file
    ): PolicyVersion;

    /**
     * Reemplaza el PDF de un borrador editable.
     */
    public function replaceDraft(PolicyVersion $version, UploadedFile $file): PolicyVersion;

    /**
     * Elimina el borrador y limpia el archivo sin referencias.
     */
    public function deleteDraft(PolicyVersion $version): void;

    /**
     * Publica de inmediato o con entrada en vigor futura.
     */
    public function publish(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null): PolicyVersion;

    /**
     * Archiva una publicación que no esté vigente.
     */
    public function archive(PolicyVersion $version): PolicyVersion;

    /**
     * Retira una publicación sin borrar su historial.
     */
    public function withdrawVersion(PolicyVersion $version): PolicyVersion;

    /**
     * Comprueba el tamaño y la huella del PDF.
     */
    public function verifyDocument(int $versionId): bool;

    /**
     * Abre un recurso interno que el consumidor debe autorizar y cerrar.
     *
     * @return resource
     */
    public function readDocument(int $versionId): mixed;

    /**
     * Consulta la versión vigente en el instante indicado.
     */
    public function current(string $code, string $locale, ?DateTimeInterface $at = null): ?PolicyVersion;

    /**
     * Obtiene versiones vigentes por política e idioma.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function currentAll(?DateTimeInterface $at = null): Collection;

    /**
     * Lista publicaciones con vigencia futura.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function scheduled(?string $code = null, ?string $locale = null): Collection;

    /**
     * Consulta el historial administrativo de publicaciones.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function versions(string $code, ?string $locale = null): Collection;

    /**
     * Acepta la versión vigente presentada.
     */
    public function accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance;

    /**
     * Rechaza la versión vigente presentada.
     */
    public function decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance;

    /**
     * Retira una aceptación explícita incluso si la versión es histórica.
     */
    public function withdrawAcceptance(
        Model $subject,
        PolicyVersion $version,
        ?DecisionContext $context = null
    ): PolicyAcceptance;

    /**
     * Obtiene la última decisión explícita de esta versión.
     */
    public function latestDecision(Model $subject, PolicyVersion $version): ?PolicyAcceptance;

    /**
     * Comprueba la aceptación efectiva de una versión.
     */
    public function hasAccepted(Model $subject, PolicyVersion $version): bool;

    /**
     * Comprueba la aceptación explícita de la versión vigente.
     */
    public function hasAcceptedCurrent(Model $subject, string $code, string $locale): bool;

    /**
     * Evalúa el requisito con los indicadores actuales.
     */
    public function satisfiesRequirement(Model $subject, string $code, string $locale): bool;

    /**
     * Obtiene las versiones pendientes del idioma indicado.
     *
     * @return Collection<int, PolicyVersion>
     */
    public function pending(Model $subject, string $locale): Collection;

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
    ): Collection;
}
