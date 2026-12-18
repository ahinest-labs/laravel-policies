<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tipo de política cuyo código permanece reservado tras el borrado lógico.
 *
 * - versions() relaciona la política con todas sus versiones.
 */
class Policy extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
        'requires_acceptance',
        'requires_reacceptance',
    ];

    // Refleja los valores del esquema incluso antes de recargar el registro.
    protected $attributes = [
        'is_active' => true,
        'requires_acceptance' => false,
        'requires_reacceptance' => false,
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'requires_acceptance' => 'boolean',
        'requires_reacceptance' => 'boolean',
    ];

    /**
     * Incluye todos los idiomas y estados de esta política.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class);
    }
}
