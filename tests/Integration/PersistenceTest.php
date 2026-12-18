<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Tests\Fixtures\NumericSubject;
use Ahinest\LaravelPolicies\Tests\Fixtures\StringSubject;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verifica el contrato del esquema y su correspondencia con Eloquent.
 *
 * - testSchemaAndIndexes() comprueba columnas e índices tras migrar.
 * - testDatabaseDefaults() inserta sin valores aportados por los modelos.
 * - testPolicyAndVersion() comprueba relaciones, fechas y tipos.
 * - testPolicyCodeRemainsReserved() prueba el borrado lógico y la unicidad.
 * - testVersionIdentity() delimita la unicidad compuesta.
 * - testForeignKeysRejectOrphans() comprueba referencias inexistentes.
 * - testRelatedRowsPreventDeletion() impide borrar registros con dependencias.
 * - testPolymorphicSubjects() resuelve claves numéricas, UUID y ULID.
 * - testAcceptanceHistory() conserva acciones repetidas y metadatos.
 * - testManagedAttributesAreGuarded() protege atributos administrados.
 * - acceptanceData() prepara los datos mínimos de una entrada.
 */
final class PersistenceTest extends PersistenceTestCase
{
    /**
     * Verifica los índices por sus columnas en orden, sin depender del nombre generado.
     */
    public function testSchemaAndIndexes(): void
    {
        self::assertTrue(Schema::hasColumns('policies', ['created_at', 'updated_at', 'deleted_at']));
        self::assertTrue(Schema::hasColumns('policy_versions', ['created_at', 'updated_at']));
        self::assertTrue(Schema::hasColumn('policy_acceptances', 'created_at'));
        self::assertFalse(Schema::hasColumn('policy_acceptances', 'updated_at'));
        self::assertFalse(Schema::hasColumn('policy_acceptances', 'deleted_at'));
        self::assertTrue(Schema::hasIndex('policies', ['code'], 'unique'));
        self::assertTrue(Schema::hasIndex('policy_versions', ['policy_id', 'version', 'locale'], 'unique'));
        self::assertTrue(Schema::hasIndex('policy_versions', ['policy_id', 'locale', 'status', 'effective_at']));
        self::assertTrue(Schema::hasIndex('policy_versions', ['status', 'effective_at']));
        self::assertTrue(Schema::hasIndex('policy_acceptances', ['acceptable_type', 'acceptable_id', 'recorded_at']));
        self::assertTrue(Schema::hasIndex('policy_acceptances', ['policy_version_id', 'action', 'recorded_at']));
        self::assertTrue(Schema::hasIndex('policy_acceptances', ['action', 'recorded_at']));
    }

    /**
     * Evita que los atributos iniciales de Eloquent oculten valores incorrectos del esquema.
     */
    public function testDatabaseDefaults(): void
    {
        $id = DB::table('policies')->insertGetId(['code' => 'terms', 'name' => 'Condiciones']);
        $policy = Policy::findOrFail($id);
        self::assertTrue($policy->is_active);
        self::assertFalse($policy->requires_acceptance);
        self::assertFalse($policy->requires_reacceptance);
        self::assertNull($policy->description);

        $data = $this->createVersion($policy)->getAttributes();
        unset($data['id'], $data['status']);
        $data['locale'] = 'en';
        $id = DB::table('policy_versions')->insertGetId($data);
        $version = PolicyVersion::findOrFail($id);
        self::assertSame(PolicyVersionStatus::Draft, $version->status);
        self::assertNull($version->published_at);
        self::assertNull($version->effective_at);
    }

    /**
     * Comprueba la recuperación de ambos modelos, incluidos tamaños superiores a 32 bits.
     */
    public function testPolicyAndVersion(): void
    {
        $policy = $this->createPolicy();
        $policy->update([
            'description' => 'Ejemplo',
            'is_active' => false,
            'requires_acceptance' => true,
            'requires_reacceptance' => true,
        ]);
        $policy->refresh();
        self::assertSame('Ejemplo', $policy->description);
        self::assertFalse($policy->is_active);
        self::assertTrue($policy->requires_acceptance);
        self::assertTrue($policy->requires_reacceptance);

        $version = $this->createVersion($policy);
        self::assertSame(PolicyVersionStatus::Draft, $version->status);
        // Prepara valores de lectura sin solicitar transiciones de dominio a una instancia.
        DB::table('policy_versions')->where('id', $version->id)->update([
            'published_at' => '2026-01-01 08:00:00',
            'effective_at' => '2026-01-02 12:00:00',
        ]);
        foreach (PolicyVersionStatus::cases() as $status) {
            DB::table('policy_versions')->where('id', $version->id)->update(['status' => $status->value]);
            self::assertSame($status, $version->refresh()->status);
            self::assertSame($status->value, $version->getRawOriginal('status'));
        }

        self::assertTrue($version->policy->is($policy));
        self::assertTrue($policy->versions->sole()->is($version));
        self::assertSame(4294967296, $version->file_size);
        self::assertSame(str_repeat('a', 64), $version->checksum);
        self::assertSame('2026-01-01T08:00:00+00:00', $version->published_at->toIso8601String());
        self::assertSame('2026-01-02T12:00:00+00:00', $version->effective_at->toIso8601String());
    }

    /**
     * Confirma que la política eliminada se puede restaurar con sus versiones.
     */
    public function testPolicyCodeRemainsReserved(): void
    {
        $policy = $this->createPolicy();
        $version = $this->createVersion($policy);
        $this->assertIntegrityViolation(fn () => $this->createPolicy());
        $policy->delete();

        self::assertNull(Policy::find($policy->id));
        self::assertTrue(Policy::onlyTrashed()->findOrFail($policy->id)->trashed());
        self::assertTrue($version->policy()->withTrashed()->firstOrFail()->is($policy));
        $this->assertIntegrityViolation(fn () => $this->createPolicy());
        $policy->restore();
        self::assertTrue($version->fresh()->policy->is($policy));
    }

    /**
     * Permite compartir el número de versión entre idiomas o políticas distintas.
     */
    public function testVersionIdentity(): void
    {
        $policy = $this->createPolicy();
        $this->createVersion($policy);
        $this->createVersion($policy, 'en');
        $this->createVersion($policy, 'es', '2.0');
        $this->createVersion($this->createPolicy('privacy'));
        $this->assertIntegrityViolation(fn () => $this->createVersion($policy));
        self::assertSame(4, PolicyVersion::count());
    }

    /**
     * Exige claves foráneas activas también en SQLite.
     */
    public function testForeignKeysRejectOrphans(): void
    {
        $version = $this->createVersion($this->createPolicy());
        $this->assertIntegrityViolation(fn () => $version->update(['policy_id' => 9999]));
        $this->assertIntegrityViolation(fn () => PolicyAcceptance::create([
            'policy_version_id' => 9999,
            ...$this->acceptanceData(),
        ]));
        self::assertSame(0, PolicyAcceptance::count());
    }

    /**
     * Comprueba que ninguna de las dos claves permita eliminaciones en cascada.
     */
    public function testRelatedRowsPreventDeletion(): void
    {
        $policy = $this->createPolicy();
        $version = $this->createVersion($policy);
        $event = $version->acceptances()->create($this->acceptanceData());
        $this->assertIntegrityViolation(fn () => $policy->forceDelete());
        $this->assertIntegrityViolation(fn () => $version->delete());
        self::assertTrue($event->fresh()->policyVersion->policy->is($policy));
    }

    /**
     * Prueba la asociación, la lectura individual y la carga anticipada de tipos mixtos.
     */
    public function testPolymorphicSubjects(): void
    {
        Schema::create('numeric_subjects', fn (Blueprint $table) => $table->id());
        try {
            Schema::create('string_subjects', fn (Blueprint $table) => $table->string('id', 64)->primary());
            try {
                $numeric = new NumericSubject();
                $numeric->save();
                $subjects = [$numeric];

                foreach (['ba759bd2-a7bf-41c6-9c5d-55b58127ee9f', '01ARZ3NDEKTSV4RRFFQ69G5FAV'] as $id) {
                    $subject = new StringSubject();
                    $subject->id = $id;
                    $subject->save();
                    $subjects[] = $subject;
                }

                $version = $this->createVersion($this->createPolicy());
                foreach ($subjects as $subject) {
                    $event = $version->acceptances()->make($this->acceptanceData());
                    $event->acceptable()->associate($subject);
                    $event->save();
                    $event = $event->fresh();
                    self::assertSame((string) $subject->getKey(), $event->acceptable_id);
                    self::assertTrue($event->acceptable->is($subject));
                }

                $events = PolicyAcceptance::with('acceptable')->orderBy('id')->get();
                foreach ($subjects as $index => $subject) {
                    self::assertTrue($events[$index]->acceptable->is($subject));
                }
            } finally {
                Schema::drop('string_subjects');
            }
        } finally {
            Schema::drop('numeric_subjects');
        }
    }

    /**
     * Admite incluso acciones idénticas del mismo sujeto en el mismo segundo.
     */
    public function testAcceptanceHistory(): void
    {
        $version = $this->createVersion($this->createPolicy());
        $actions = [...PolicyAcceptanceAction::cases(), PolicyAcceptanceAction::Accepted];
        $metadata = ['origin' => 'web', 'context' => ['locale' => 'es', 'flag' => true]];

        foreach ($actions as $action) {
            $version->acceptances()->create([
                ...$this->acceptanceData(),
                'action' => $action,
                'ip_address' => '2001:db8::1',
                'user_agent' => 'Testbench',
                'metadata' => $metadata,
            ]);
        }

        $events = $version->acceptances()->orderBy('id')->get();
        self::assertSame($actions, $events->pluck('action')->all());
        $event = $events->first();
        self::assertTrue($event->policyVersion->is($version));
        self::assertSame($metadata, $event->metadata);
        self::assertSame('2001:db8::1', $event->ip_address);
        self::assertSame('Testbench', $event->user_agent);
        self::assertSame('2026-01-01T12:00:00+00:00', $event->recorded_at->toIso8601String());
        self::assertInstanceOf(Carbon::class, $event->created_at);
    }

    /**
     * Mantiene las claves primarias y marcas de tiempo fuera de la asignación masiva.
     */
    public function testManagedAttributesAreGuarded(): void
    {
        foreach ([new Policy(), new PolicyVersion(), new PolicyAcceptance()] as $model) {
            foreach (['id', 'created_at', 'updated_at', 'deleted_at'] as $attribute) {
                self::assertFalse($model->isFillable($attribute));
            }
        }
    }

    /**
     * Devuelve atributos para registrar una acción sin depender de un usuario real.
     */
    private function acceptanceData(): array
    {
        return [
            'acceptable_type' => NumericSubject::class,
            'acceptable_id' => '1',
            'action' => PolicyAcceptanceAction::Accepted,
            'recorded_at' => '2026-01-01 12:00:00',
        ];
    }
}
