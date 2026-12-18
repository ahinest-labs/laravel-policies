<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Models;

use Ahinest\LaravelPolicies\Casts\UtcDateTime;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Versión de una política para un idioma, con los datos del documento.
 *
 * - booted() limita la creación ordinaria a borradores.
 * - setKeysForSaveQuery() protege las escrituras y eliminaciones de instancia.
 * - assertDraft() impide introducir un estado o una fecha de publicación manualmente.
 * - policy() identifica la política de origen.
 * - acceptances() permite consultar el historial de la versión.
 */
class PolicyVersion extends Model
{
    protected $fillable = [
        'policy_id',
        'title',
        'version',
        'locale',
        'disk',
        'file_path',
        'file_size',
        'checksum',
        'status',
        'published_at',
        'effective_at',
        'ended_at',
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $casts = [
        'policy_id' => 'integer',
        'file_size' => 'integer',
        'status' => PolicyVersionStatus::class,
        'published_at' => UtcDateTime::class,
        'effective_at' => UtcDateTime::class,
        'ended_at' => UtcDateTime::class,
    ];

    /**
     * Las acciones de dominio son las únicas que deben registrar una publicación.
     */
    protected static function booted(): void
    {
        static::creating(static fn (self $version) => $version->assertDraft());
    }

    /**
     * Verifica la fila real incluso si la instancia se cargó antes de la publicación.
     * Conserva el predicado en la escritura para cubrir un cambio entre ambas consultas.
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        $this->assertDraft();
        $query = parent::setKeysForSaveQuery($query)
            ->where('status', PolicyVersionStatus::Draft->value)
            ->whereNull('published_at')
            ->whereNull('effective_at')
            ->whereNull('ended_at');

        if (!(clone $query)->useWritePdo()->exists()) {
            throw new LogicException('La versión persistida ya no es un borrador editable.');
        }

        return $query;
    }

    /**
     * Rechaza cambios directos de estado y de fechas, incluso mediante forceFill().
     */
    private function assertDraft(): void
    {
        if ($this->status !== PolicyVersionStatus::Draft || $this->published_at !== null
            || $this->effective_at !== null || $this->ended_at !== null) {
            throw new LogicException('Las versiones publicadas y sus fechas se gestionan mediante las acciones.');
        }
    }

    /**
     * Aplica el alcance habitual de borrado lógico de Eloquent.
     */
    public function policy(): BelongsTo
    {
        return $this->belongsTo(Policy::class);
    }

    /**
     * Incluye todas las acciones registradas para esta versión.
     */
    public function acceptances(): HasMany
    {
        return $this->hasMany(PolicyAcceptance::class);
    }
}
