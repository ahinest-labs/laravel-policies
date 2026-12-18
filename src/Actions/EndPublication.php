<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Events\PolicyVersionArchived;
use Ahinest\LaravelPolicies\Events\PolicyVersionWithdrawn;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\VersionLock;
use Ahinest\LaravelPolicies\Services\VersionQueries;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Registra una única terminación sin borrar el documento ni su historial.
 *
 * - __construct() recibe los bloqueos y la consulta de vigencia.
 * - archive() archiva una publicación que no esté vigente.
 * - withdraw() retira una publicación, incluso si está vigente.
 * - finish() verifica y aplica la transición terminal.
 */
final class EndPublication
{
    /**
     * Comparte el criterio de vigencia de las consultas públicas.
     */
    public function __construct(private readonly VersionLock $lock, private readonly VersionQueries $versions)
    {
    }

    /**
     * Impide archivar la versión vigente por existir un sucesor todavía programado.
     */
    public function archive(PolicyVersion $version): PolicyVersion
    {
        $archived = $this->finish($version, PolicyVersionStatus::Archived);
        (new PolicyVersionArchived($archived))->dispatch();

        return $archived;
    }

    /**
     * Cancela una programación o registra la retirada sin recuperar publicaciones anteriores.
     */
    public function withdraw(PolicyVersion $version): PolicyVersion
    {
        $withdrawn = $this->finish($version, PolicyVersionStatus::Withdrawn);
        (new PolicyVersionWithdrawn($withdrawn))->dispatch();

        return $withdrawn;
    }

    /**
     * Actualiza únicamente el estado y el instante terminal además de updated_at.
     */
    private function finish(PolicyVersion $version, PolicyVersionStatus $status): PolicyVersion
    {
        return $this->lock->run($version, function (PolicyVersion $current, Policy $policy) use ($status) {
            $now = Carbon::now('UTC')->startOfSecond();
            if ($current->status !== PolicyVersionStatus::Published || $current->ended_at !== null
                || $current->published_at === null || $current->effective_at === null || $current->published_at->gt($now)) {
                throw new LogicException('Se requiere una versión publicada sin transición terminal.');
            }

            if ($status === PolicyVersionStatus::Archived
                && $this->versions->current($policy->code, $current->locale, $now)?->is($current)) {
                throw new LogicException('No se puede archivar una versión vigente.');
            }

            $changed = PolicyVersion::onWriteConnection()->whereKey($current->id)
                ->where('status', PolicyVersionStatus::Published->value)->whereNull('ended_at')
                ->update(['status' => $status->value, 'ended_at' => $now->toDateTimeString()]);
            if ($changed !== 1) {
                throw new LogicException('La publicación cambió durante la transición.');
            }

            return $current->refresh();
        });
    }
}
