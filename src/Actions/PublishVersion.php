<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Events\PolicyVersionPublished;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Ahinest\LaravelPolicies\Services\VersionLock;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Publica el documento verificado de un borrador sin alterar otras versiones.
 *
 * - __construct() recibe la coordinación transaccional y el acceso al PDF.
 * - execute() publica con vigencia inmediata o programada.
 */
final class PublishVersion
{
    /**
     * Mantiene el bloqueo de la política y del documento durante la verificación.
     */
    public function __construct(private readonly VersionLock $lock, private readonly PdfStorage $storage)
    {
    }

    /**
     * Devuelve la fila confirmada con fechas UTC a precisión de segundos.
     *
     * @throws InvalidArgumentException Si se solicita una vigencia retroactiva.
     * @throws LogicException Si la política, el borrador o el instante no están disponibles.
     * @throws RuntimeException Si falta el documento o no coincide con su huella.
     */
    public function execute(PolicyVersion $version, ?DateTimeInterface $effectiveAt = null): PolicyVersion
    {
        $result = $this->lock->run($version, function (PolicyVersion $draft, Policy $policy) use ($effectiveAt) {
            if (!$policy->is_active || $policy->trashed()) {
                throw new LogicException('La política debe estar activa y sin borrar.');
            }

            if ($draft->status !== PolicyVersionStatus::Draft || $draft->published_at !== null
                || $draft->effective_at !== null || $draft->ended_at !== null) {
                throw new LogicException('La versión no es un borrador inédito.');
            }

            if (!$this->storage->verify($draft->id)) {
                throw new RuntimeException('El documento no existe o su integridad no se pudo confirmar.');
            }

            $published = Carbon::now('UTC')->startOfSecond();
            $effective = $effectiveAt ? Carbon::instance($effectiveAt)->utc()->startOfSecond() : $published;
            if ($effective->lt($published)) {
                throw new InvalidArgumentException('La vigencia no puede preceder a la publicación.');
            }

            // La política permanece bloqueada hasta el commit, incluso si aún no hay otra publicación.
            if (PolicyVersion::onWriteConnection()->where('policy_id', $policy->id)
                ->where('locale', $draft->locale)->whereNotNull('published_at')
                ->where('effective_at', $effective->toDateTimeString())->exists()) {
                throw new LogicException('El idioma ya tiene una publicación para ese instante.');
            }

            $changed = PolicyVersion::onWriteConnection()->whereKey($draft->id)
                ->where('status', PolicyVersionStatus::Draft->value)->whereNull('published_at')
                ->update([
                    'status' => PolicyVersionStatus::Published->value,
                    'published_at' => $published->toDateTimeString(),
                    'effective_at' => $effective->toDateTimeString(),
                ]);
            if ($changed !== 1) {
                throw new LogicException('El borrador cambió durante la publicación.');
            }

            return $draft->refresh();
        });
        (new PolicyVersionPublished($result))->dispatch();

        return $result;
    }
}
