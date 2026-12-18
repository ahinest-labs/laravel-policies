<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Models;

use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Versión de una política para un idioma, con los datos del documento.
 *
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
    ];

    protected $attributes = [
        'status' => 'draft',
    ];

    protected $casts = [
        'policy_id' => 'integer',
        'file_size' => 'integer',
        'status' => PolicyVersionStatus::class,
        'published_at' => 'datetime',
        'effective_at' => 'datetime',
    ];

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
