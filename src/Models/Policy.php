<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

/**
 * Tipo de política cuyo código permanece reservado tras el borrado lógico.
 *
 * - setKeysForSaveQuery() conserva el código original en las escrituras de instancia.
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
     * Impide renombrar el identificador de integración incluso al silenciar los eventos.
     */
    protected function setKeysForSaveQuery($query): Builder
    {
        if ($this->isDirty('code')) {
            throw new LogicException('El código de una política existente es inmutable.');
        }

        return parent::setKeysForSaveQuery($query);
    }

    /**
     * Incluye todos los idiomas y estados de esta política.
     */
    public function versions(): HasMany
    {
        return $this->hasMany(PolicyVersion::class);
    }
}
