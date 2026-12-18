<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Events\PolicyAcceptanceWithdrawn;
use Ahinest\LaravelPolicies\Events\PolicyAccepted;
use Ahinest\LaravelPolicies\Events\PolicyDeclined;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\AcceptanceQueries;
use Ahinest\LaravelPolicies\Services\VersionLock;
use Ahinest\LaravelPolicies\Services\VersionQueries;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\JsonEncodingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Añade decisiones sobre el documento presentado a un sujeto persistido.
 *
 * - __construct() recibe los bloqueos, las consultas y la configuración de privacidad.
 * - accept() registra una aceptación obligatoria o voluntaria.
 * - decline() registra un rechazo.
 * - withdraw() retira una aceptación, incluso histórica.
 * - record() valida la transición y evita duplicados en una transacción propia.
 * - applyContext() selecciona los datos permitidos y limita el JSON que se va a insertar.
 */
final class RecordDecision
{
    /**
     * Usa la misma coordinación que las acciones de publicación.
     */
    public function __construct(
        private readonly VersionLock $lock,
        private readonly VersionQueries $versions,
        private readonly AcceptanceQueries $decisions,
        private readonly Repository $config
    ) {
    }

    /**
     * Acepta exclusivamente la versión vigente identificada por el consumidor.
     */
    public function accept(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
    {
        return $this->record($subject, $version, PolicyAcceptanceAction::Accepted, $context);
    }

    /**
     * Rechaza el documento vigente aunque no hubiera una aceptación previa.
     */
    public function decline(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
    {
        return $this->record($subject, $version, PolicyAcceptanceAction::Declined, $context);
    }

    /**
     * Exige una aceptación explícita de esta versión o el reintento de su retirada.
     */
    public function withdraw(Model $subject, PolicyVersion $version, ?DecisionContext $context = null): PolicyAcceptance
    {
        return $this->record($subject, $version, PolicyAcceptanceAction::Withdrawn, $context);
    }

    /**
     * Comprueba la vigencia al mismo segundo UTC que se guarda, después de adquirir los bloqueos.
     *
     * @throws LogicException Si la versión cambió o la decisión no es admisible.
     * @throws RuntimeException Si Eloquent cancela la inserción.
     */
    private function record(
        Model $subject,
        PolicyVersion $version,
        PolicyAcceptanceAction $action,
        ?DecisionContext $context
    ): PolicyAcceptance {
        [$decision, $notification] = $this->lock->run($version, function (PolicyVersion $stored, Policy $policy) use ($subject, $action, $context) {
            $last = $this->decisions->latest($subject, $stored);
            $now = Carbon::now('UTC')->startOfSecond();
            if ($action !== PolicyAcceptanceAction::Withdrawn) {
                $current = $this->versions->current($policy->code, $stored->locale, $now);
                if ($current?->id !== $stored->id) {
                    throw new LogicException('La versión presentada no está vigente. Vuelve a consultar la política.');
                }
            }

            if ($last?->action === $action) {
                return [$last, null];
            }

            if ($action === PolicyAcceptanceAction::Withdrawn && $last?->action !== PolicyAcceptanceAction::Accepted) {
                throw new LogicException('Esta versión no tiene una aceptación que se pueda retirar.');
            }

            $event = $stored->acceptances()->make([
                'action' => $action,
                'recorded_at' => $now,
            ]);
            if ($context !== null) {
                $this->applyContext($event, $context);
            }
            $event->acceptable()->associate($subject);
            if (!$event->save()) {
                throw new RuntimeException('No se pudo registrar la decisión.');
            }

            return [$event, match ($action) {
                PolicyAcceptanceAction::Accepted => new PolicyAccepted($policy->id, $event),
                PolicyAcceptanceAction::Declined => new PolicyDeclined($policy->id, $event),
                PolicyAcceptanceAction::Withdrawn => new PolicyAcceptanceWithdrawn($policy->id, $event),
            }];
        });
        $notification?->dispatch();

        return $decision;
    }

    /**
     * Comprueba los bytes reales del cast para evitar una segunda serialización de datos mutables.
     */
    private function applyContext(PolicyAcceptance $event, DecisionContext $context): void
    {
        if ($this->config->get('policies.record_ip') === true) {
            $event->ip_address = $context->ipAddress;
        }
        if ($this->config->get('policies.record_user_agent') === true) {
            $event->user_agent = $context->userAgent;
        }

        try {
            $event->metadata = $context->metadata;
        } catch (JsonEncodingException $error) {
            throw new InvalidArgumentException('Los metadatos deben poder representarse en JSON.', 0, $error);
        }

        if (strlen($event->getAttributes()['metadata'] ?? '') > 8192) {
            throw new InvalidArgumentException('Los metadatos superan los 8192 bytes de JSON.');
        }
    }
}
