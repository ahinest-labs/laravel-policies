<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Actions;

use Ahinest\LaravelPolicies\Events\PolicyCreated;
use Ahinest\LaravelPolicies\Events\PolicyDeleted;
use Ahinest\LaravelPolicies\Events\PolicyEvent;
use Ahinest\LaravelPolicies\Events\PolicyRestored;
use Ahinest\LaravelPolicies\Events\PolicyUpdated;
use Ahinest\LaravelPolicies\Models\Policy;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/**
 * Gestiona el catálogo sin alterar los documentos ni el historial asociado.
 *
 * - create() reserva un código único.
 * - update() modifica atributos permitidos de una política existente.
 * - delete() y restore() controlan el borrado lógico.
 * - find() y all() consultan el catálogo administrativo.
 * - write() coordina las escrituras y las notificaciones.
 * - validate() limita los campos según la operación y el esquema.
 */
final class ManagePolicy
{
    private const FLAGS = ['is_active', 'requires_acceptance', 'requires_reacceptance'];

    /**
     * El índice único conserva la reserva incluso ante dos altas concurrentes.
     */
    public function create(array $attributes): Policy
    {
        $attributes = $this->validate($attributes, true);

        return $this->write(null, function (Policy $current) use ($attributes): PolicyCreated {
            if ($this->find($attributes['code'], true) !== null) {
                throw new InvalidArgumentException('El código de política ya está reservado.');
            }

            if (!$current->fill($attributes)->save()) {
                throw new RuntimeException('Se canceló la creación de la política.');
            }

            return new PolicyCreated($current);
        });
    }

    /**
     * Relee la política bajo bloqueo y aplica únicamente los campos suministrados.
     */
    public function update(Policy $policy, array $attributes): Policy
    {
        $attributes = $this->validate($attributes, false);

        return $this->write($policy, static function (Policy $current) use ($attributes): ?PolicyUpdated {
            if ($current->trashed()) {
                throw new LogicException('Restaura la política antes de modificarla.');
            }

            if (!$current->fill($attributes)->isDirty()) {
                return null;
            }

            if (!$current->save()) {
                throw new RuntimeException('Se canceló la actualización de la política.');
            }

            return new PolicyUpdated($current);
        });
    }

    /**
     * Una política ya eliminada conserva la fecha original y no vuelve a emitir el evento.
     */
    public function delete(Policy $policy): void
    {
        $this->write($policy, static function (Policy $current): ?PolicyDeleted {
            if ($current->trashed()) {
                return null;
            }

            if (!$current->delete()) {
                throw new RuntimeException('Se canceló el borrado lógico de la política.');
            }

            return new PolicyDeleted($current);
        });
    }

    /**
     * Recupera la visibilidad sin cambiar la activación ni las fechas de publicación.
     */
    public function restore(Policy $policy): Policy
    {
        return $this->write($policy, static function (Policy $current): ?PolicyRestored {
            if (!$current->trashed()) {
                return null;
            }

            if (!$current->restore()) {
                throw new RuntimeException('Se canceló la restauración de la política.');
            }

            return new PolicyRestored($current);
        });
    }

    /**
     * Incluye políticas inactivas y permite localizar una política eliminada para restaurarla.
     */
    public function find(string $code, bool $withTrashed = false): ?Policy
    {
        return Policy::onWriteConnection()->withTrashed($withTrashed)->where('code', $code)->first();
    }

    /**
     * Ordena por código y excluye por defecto las políticas eliminadas.
     *
     * @return Collection<int, Policy>
     */
    public function all(bool $withTrashed = false): Collection
    {
        return Policy::onWriteConnection()->withTrashed($withTrashed)->orderBy('code')->get();
    }

    /**
     * Bloquea la misma fila que VersionLock antes de cambiar la disponibilidad de la política.
     *
     * @param Closure(Policy): ?PolicyEvent $operation Devuelve null si el estado ya era el solicitado.
     */
    private function write(?Policy $policy, Closure $operation): Policy
    {
        $connection = (new Policy())->getConnection();
        if ($connection->transactionLevel() !== 0) {
            throw new LogicException('La gestión de políticas requiere una transacción propia.');
        }

        [$current, $event] = $connection->transaction(static function () use ($policy, $operation): array {
            $current = $policy === null
                ? new Policy()
                : Policy::onWriteConnection()->withTrashed()->lockForUpdate()->findOrFail($policy->getRawOriginal('id'));

            return [$current, $operation($current)];
        });

        $event?->dispatch();

        return $current;
    }

    /**
     * El código solo se admite al crear. TEXT permite hasta 65535 bytes en MariaDB.
     *
     * @throws InvalidArgumentException Si hay campos desconocidos, tipos inválidos o texto fuera de rango.
     */
    private function validate(array $attributes, bool $creating): array
    {
        $limits = $creating ? ['code' => 100, 'name' => 255] : ['name' => 255];
        $allowed = [...array_keys($limits), 'description', ...self::FLAGS];
        if (array_diff(array_keys($attributes), $allowed)) {
            throw new InvalidArgumentException('La política contiene atributos no admitidos.');
        }

        foreach ($limits as $field => $limit) {
            if (!$creating && !array_key_exists($field, $attributes)) {
                continue;
            }

            $value = $attributes[$field] ?? null;
            if (!is_string($value) || trim($value) === '' || !preg_match('//u', $value) || mb_strlen(trim($value)) > $limit) {
                throw new InvalidArgumentException("El campo {$field} debe tener entre 1 y {$limit} caracteres.");
            }
            $attributes[$field] = trim($value);
        }

        $description = $attributes['description'] ?? null;
        if ($description !== null && (!is_string($description) || strlen($description) > 65535 || !preg_match('//u', $description))) {
            throw new InvalidArgumentException('La descripción debe ser texto UTF-8 de hasta 65535 bytes o null.');
        }

        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $attributes) && !is_bool($attributes[$flag])) {
                throw new InvalidArgumentException("El campo {$flag} debe ser booleano.");
            }
        }

        return $attributes;
    }
}
