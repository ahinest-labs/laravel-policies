<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aísla las fechas de publicación del huso horario de la aplicación.
 *
 * - get() interpreta los valores persistidos como UTC.
 * - set() convierte a UTC y conserva la precisión de segundos del esquema.
 */
final class UtcDateTime implements CastsAttributes
{
    public bool $withoutObjectCaching = true;

    /**
     * La sesión de base de datos entrega marcas de tiempo sin desplazamiento.
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value, 'UTC')->utc();
    }

    /**
     * Interpreta cadenas sin zona como UTC y respeta el instante de objetos con zona.
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value, 'UTC');

        return $date->utc()->toDateTimeString();
    }
}
