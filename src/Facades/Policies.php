<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Facades;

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
use Illuminate\Support\Facades\Facade;

/**
 * Acceso estático al contrato del paquete mediante el contenedor de Laravel.
 *
 * - getFacadeAccessor() identifica el servicio que atiende las llamadas.
 *
 * @method static Policy createPolicy(array $attributes)
 * @method static Policy updatePolicy(Policy $policy, array $attributes)
 * @method static void deletePolicy(Policy $policy)
 * @method static Policy restorePolicy(Policy $policy)
 * @method static ?Policy find(string $code, bool $withTrashed = false)
 * @method static Collection<int, Policy> all(bool $withTrashed = false)
 * @method static PolicyVersion createDraft(int $policyId, string $title, string $version, string $locale, UploadedFile $file)
 * @method static PolicyVersion replaceDraft(PolicyVersion $version, UploadedFile $file)
 * @method static void deleteDraft(PolicyVersion $version)
 * @method static PolicyVersion publish(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null)
 * @method static PolicyVersion archive(PolicyVersion $version)
 * @method static PolicyVersion withdrawVersion(PolicyVersion $version)
 * @method static bool verifyDocument(int $versionId)
 * @method static resource readDocument(int $versionId)
 * @method static ?PolicyVersion current(string $code, string $locale, ?DateTimeInterface $at = null)
 * @method static Collection<int, PolicyVersion> currentAll(?DateTimeInterface $at = null)
 * @method static Collection<int, PolicyVersion> scheduled(?string $code = null, ?string $locale = null)
 * @method static Collection<int, PolicyVersion> versions(string $code, ?string $locale = null)
 * @method static PolicyAcceptance accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null)
 * @method static PolicyAcceptance decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null)
 * @method static PolicyAcceptance withdrawAcceptance(Model $subject, PolicyVersion $version, ?DecisionContext $context = null)
 * @method static ?PolicyAcceptance latestDecision(Model $subject, PolicyVersion $version)
 * @method static bool hasAccepted(Model $subject, PolicyVersion $version)
 * @method static bool hasAcceptedCurrent(Model $subject, string $code, string $locale)
 * @method static bool satisfiesRequirement(Model $subject, string $code, string $locale)
 * @method static Collection<int, PolicyVersion> pending(Model $subject, string $locale)
 * @method static Collection<int, PolicyAcceptance> acceptanceHistory(Model $subject, ?Policy $policy = null, ?PolicyVersion $version = null, ?PolicyAcceptanceAction $action = null)
 */
final class Policies extends Facade
{
    /**
     * Comparte la implementación registrada para la inyección de dependencias.
     */
    protected static function getFacadeAccessor(): string
    {
        return PoliciesContract::class;
    }
}
