<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Models;

use Ahinest\LaravelPolicies\Casts\UtcDateTime;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Entrada del historial de decisiones de un sujeto sobre una versión.
 *
 * - setKeysForSaveQuery() impide cambiar o eliminar una entrada persistida.
 * - policyVersion() identifica la versión afectada.
 * - acceptable() resuelve el sujeto según su tipo polimórfico.
 */
class PolicyAcceptance extends Model
{
    // Eloquent mantiene created_at sin intentar escribir updated_at.
    public const UPDATED_AT = null;

    protected $fillable = [
        'policy_version_id',
        'acceptable_type',
        'acceptable_id',
        'action',
        'recorded_at',
        'ip_address',
        'user_agent',
        'metadata',
    ];

    protected $casts = [
        'policy_version_id' => 'integer',
        'acceptable_id' => 'string',
        'action' => PolicyAcceptanceAction::class,
        'recorded_at' => UtcDateTime::class,
        'metadata' => 'array',
    ];

    /**
     * Las escrituras de instancia pasan por aquí incluso al silenciar eventos.
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        throw new LogicException('Las decisiones registradas no se pueden modificar ni eliminar.');
    }

    /**
     * Vincula la entrada con la versión concreta del documento.
     */
    public function policyVersion(): BelongsTo
    {
        return $this->belongsTo(PolicyVersion::class);
    }

    /**
     * Delega en Eloquent la resolución del modelo de la aplicación.
     */
    public function acceptable(): MorphTo
    {
        return $this->morphTo();
    }
}
