<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\EndPublication;
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Actions\RecordDecision;
use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\AcceptanceQueries;
use Ahinest\LaravelPolicies\Services\VersionQueries;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Ahinest\LaravelPolicies\Tests\Fixtures\NumericSubject;
use Ahinest\LaravelPolicies\Tests\Fixtures\StringSubject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Comprueba el registro acumulativo de decisiones y las obligaciones por idioma.
 *
 * - setUp(), draft(), publish() y rejects() preparan sujetos, documentos y errores esperados.
 * - testHistoryAndRetries() verifica transiciones, empates y reintentos.
 * - testChangingVersion() cambia la vigencia mientras se registra una decisión.
 * - testUnavailableAndHistorical() excluye políticas no disponibles sin perder el historial.
 * - testSameSecondTermination() comprueba el intervalo sin vigencia.
 * - testSubjects() distingue alias, claves y sujetos sin persistir.
 * - testExactSubjectKeys() y testExactMorphAliases() distinguen claves y alias similares.
 * - stringSubjects() crea sujetos con claves sensibles a mayúsculas y acentos.
 * - assertIsolatedDecisions() verifica el aislamiento de consultas y reintentos.
 * - testRequirements() cubre las combinaciones de indicadores actuales.
 * - testDecisionPriority() evita recuperar una aceptación superada.
 * - testIsolationAndFilters() separa políticas, sujetos e idiomas.
 * - testPendingQueryCount() mide el coste al aumentar el listado.
 * - testPrivacy() verifica las opciones y límites de contexto.
 * - testIntegrity() impide ediciones, eliminaciones e inserciones fallidas.
 * - testUtc() comprueba la hora de registro en una aplicación de Caracas.
 */
final class AcceptanceTest extends PersistenceTestCase
{
    private Policy $policy;
    private NumericSubject $subject;
    private RecordDecision $record;
    private AcceptanceQueries $queries;

    /**
     * Fija el reloj y aísla los modelos del consumidor.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00 UTC'));
        $this->beforeApplicationDestroyed(static fn () => Carbon::setTestNow());
        Schema::create('numeric_subjects', fn (Blueprint $table) => $table->id());
        $this->beforeApplicationDestroyed(static fn () => Schema::drop('numeric_subjects'));
        Storage::fake('decisions');
        config(['policies.disk' => 'decisions']);
        $this->subject = NumericSubject::create();
        $this->policy = $this->createPolicy('terms');
        $this->record = app(RecordDecision::class);
        $this->queries = app(AcceptanceQueries::class);
    }

    /**
     * Crea el documento con las acciones del paquete.
     */
    private function draft(string $number, string $locale = 'es', ?Policy $policy = null): PolicyVersion
    {
        $file = UploadedFile::fake()->createWithContent('terms.pdf', MinimalPdf::CONTENT);

        return app(CreateDraft::class)->execute(($policy ?? $this->policy)->id, 'Terms', $number, $locale, $file);
    }

    /**
     * Avanza un segundo para separar entradas de la misma política.
     */
    private function publish(string $number, string $locale = 'es', ?Policy $policy = null): PolicyVersion
    {
        Carbon::setTestNow(Carbon::now('UTC')->addSecond());

        return app(PublishVersion::class)->execute($this->draft($number, $locale, $policy));
    }

    /**
     * Distingue el error previsto de fallos de persistencia.
     *
     * @param class-string<Throwable> $type
     */
    private function rejects(callable $operation, string $type = LogicException::class): void
    {
        try {
            $operation();
        } catch (Throwable $error) {
            self::assertInstanceOf($type, $error);

            return;
        }

        self::fail('Se permitió una operación inválida.');
    }

    /**
     * Todas las decisiones voluntarias ocurren en el mismo segundo.
     */
    public function testHistoryAndRetries(): void
    {
        $version = $this->publish('1');
        $subject = $this->subject;
        self::assertNull($this->queries->latest($subject, $version));
        $this->rejects(fn () => $this->record->withdraw($subject, $version));
        $first = $this->record->accept($subject, $version);
        self::assertSame($first->id, $this->record->accept($subject, $version, new DecisionContext(metadata: ['retry']))->id);
        self::assertTrue($this->queries->hasAcceptedCurrent($subject, 'terms', 'es'));
        $declined = $this->record->decline($subject, $version);
        self::assertSame($declined->id, $this->record->decline($subject, $version)->id);
        self::assertFalse($this->queries->hasAccepted($subject, $version));
        $this->rejects(fn () => $this->record->withdraw($subject, $version));
        $again = $this->record->accept($subject, $version);
        $withdrawn = $this->record->withdraw($subject, $version);
        self::assertSame($withdrawn->id, $this->record->withdraw($subject, $version)->id);
        self::assertFalse($this->queries->hasAcceptedCurrent($subject, 'terms', 'es'));
        $last = $this->record->accept($subject, $version);
        $history = $this->queries->history($subject);
        self::assertSame([$last->id, $withdrawn->id, $again->id, $declined->id, $first->id], $history->modelKeys());
        self::assertSame(['accepted', 'withdrawn', 'accepted', 'declined', 'accepted'], $history->pluck('action.value')->all());
        self::assertSame(1, $history->pluck('recorded_at')->unique()->count());
        self::assertNull($first->fresh()->metadata);
        self::assertTrue($last->is($this->queries->latest($subject, $version)));
    }

    /**
     * Desplaza el reloj al terminar la lectura del sujeto dentro del bloqueo.
     */
    public function testChangingVersion(): void
    {
        $presented = $this->publish('1');
        $draft = $this->draft('2');
        $this->rejects(fn () => $this->record->accept($this->subject, $draft));
        $at = Carbon::now('UTC')->addHour();
        $scheduled = app(PublishVersion::class)->execute($draft, $at);
        $this->rejects(fn () => $this->record->accept($this->subject, $scheduled));
        $this->rejects(fn () => $this->record->decline($this->subject, $scheduled));
        NumericSubject::retrieved(static fn () => Carbon::setTestNow($at));
        $this->rejects(fn () => $this->record->accept($this->subject, $presented));
        $this->rejects(fn () => $this->record->decline($this->subject, $presented));
        self::assertSame(0, PolicyAcceptance::count());
        self::assertSame($scheduled->id, $this->record->accept($this->subject, $scheduled)->policy_version_id);
    }

    /**
     * Las restricciones de disponibilidad no impiden retirar la aceptación original.
     */
    public function testUnavailableAndHistorical(): void
    {
        $this->policy->update(['requires_acceptance' => true]);
        $version = $this->publish('1');
        $this->record->accept($this->subject, $version);
        $this->policy->update(['is_active' => false]);
        $this->rejects(fn () => $this->record->accept($this->subject, $version));
        self::assertTrue($this->queries->pending(NumericSubject::create(), 'es')->isEmpty());
        $this->policy->update(['is_active' => true]);
        $this->policy->delete();
        $this->rejects(fn () => $this->record->decline($this->subject, $version));
        self::assertTrue($this->queries->pending(NumericSubject::create(), 'es')->isEmpty());
        self::assertFalse($this->queries->hasAcceptedCurrent($this->subject, 'terms', 'es'));
        $this->record->withdraw($this->subject, $version);
        self::assertCount(2, $this->queries->history($this->subject, $this->policy));
    }

    /**
     * Al terminar una publicación en el instante de entrada no se recupera la anterior.
     */
    public function testSameSecondTermination(): void
    {
        $this->policy->update(['requires_acceptance' => true]);
        $previous = $this->publish('1');
        $current = $this->publish('2');
        $this->record->accept($this->subject, $current);
        $ended = app(EndPublication::class)->withdraw($current);
        self::assertTrue($ended->published_at->eq($ended->ended_at));
        self::assertNull(app(VersionQueries::class)->current('terms', 'es'));
        $this->rejects(fn () => $this->record->accept($this->subject, $previous));
        $this->rejects(fn () => $this->record->accept($this->subject, $current));
        self::assertFalse($this->queries->hasAcceptedCurrent($this->subject, 'terms', 'es'));
        self::assertTrue($this->queries->satisfiesRequirement($this->subject, 'terms', 'es'));
        self::assertTrue($this->queries->pending(NumericSubject::create(), 'es')->isEmpty());
        $this->record->withdraw($this->subject, $current);
        self::assertFalse($this->queries->hasAccepted($this->subject, $current));
    }

    /**
     * Valida la identidad incluso si una copia antigua todavía indica que existe.
     */
    public function testSubjects(): void
    {
        $version = $this->publish('1');
        $map = Relation::morphMap();
        $this->beforeApplicationDestroyed(static fn () => Relation::morphMap($map, false));
        Relation::morphMap(['member' => NumericSubject::class, 'client' => StringSubject::class]);
        $event = $this->record->accept($this->subject, $version);
        self::assertSame('member', $event->acceptable_type);
        $ids = [(string) Str::uuid(), (string) Str::ulid(), (string) $this->subject->id];
        foreach ($this->stringSubjects(...$ids) as $index => $subject) {
            self::assertFalse($this->queries->hasAccepted($subject, $version));
            $saved = $this->record->accept($subject, $version)->fresh();
            self::assertSame('client', $saved->acceptable_type);
            self::assertSame($ids[$index], $saved->acceptable_id);
            self::assertTrue($saved->acceptable->is($subject));
        }
        $new = new NumericSubject();
        $new->id = $this->subject->id;
        $missing = NumericSubject::create();
        NumericSubject::whereKey($missing->id)->delete();
        $dirty = NumericSubject::create();
        $dirty->id = $this->subject->id;
        foreach ([$new, $missing, $dirty] as $invalid) {
            $this->rejects(fn () => $this->record->decline($invalid, $version), InvalidArgumentException::class);
            $this->rejects(fn () => $this->queries->history($invalid), InvalidArgumentException::class);
        }
        self::assertSame(4, PolicyAcceptance::count());
    }

    /**
     * La tabla del consumidor admite claves que la intercalación del historial puede equiparar.
     */
    public function testExactSubjectKeys(): void
    {
        $this->assertIsolatedDecisions(...$this->stringSubjects('Jose', 'jose', 'José'));
    }

    /**
     * Dos tipos pueden compartir el valor textual de la clave primaria.
     */
    public function testExactMorphAliases(): void
    {
        $map = Relation::morphMap();
        $this->beforeApplicationDestroyed(static fn () => Relation::morphMap($map, false));
        Relation::morphMap(['Client' => NumericSubject::class, 'client' => StringSubject::class], false);
        [$other] = $this->stringSubjects((string) $this->subject->id);
        $this->assertIsolatedDecisions($this->subject, $other);
    }

    /**
     * Solo la tabla de sujetos necesita una clave binaria. El historial conserva su intercalación.
     *
     * @return list<StringSubject>
     */
    private function stringSubjects(string ...$ids): array
    {
        Schema::create('string_subjects', function (Blueprint $table): void {
            $id = $table->string('id', 64)->primary();
            if (DB::getDriverName() === 'mysql') {
                $id->collation('utf8mb4_bin');
            }
        });
        $this->beforeApplicationDestroyed(static fn () => Schema::drop('string_subjects'));

        return array_map(static function (string $id): StringSubject {
            $subject = new StringSubject();
            $subject->id = $id;
            $subject->save();

            return $subject;
        }, $ids);
    }

    /**
     * Intercala decisiones y comprueba también la obligación heredada por la versión siguiente.
     */
    private function assertIsolatedDecisions(Model ...$subjects): void
    {
        $this->policy->update(['requires_acceptance' => true]);
        $version = $this->publish('1');
        $events = [];
        foreach ($subjects as $index => $subject) {
            self::assertNull($this->queries->latest($subject, $version), 'Se encontró una decisión de otro sujeto.');
            self::assertFalse($this->queries->hasAccepted($subject, $version));
            self::assertFalse($this->queries->hasAcceptedCurrent($subject, 'terms', 'es'));
            self::assertSame([$version->id], $this->queries->pending($subject, 'es')->modelKeys());
            self::assertTrue($this->queries->history($subject)->isEmpty());
            $this->rejects(fn () => $this->record->withdraw($subject, $version));
            $event = $this->record->accept($subject, $version)->fresh();
            self::assertSame($subject->getMorphClass(), $event->acceptable_type);
            self::assertSame((string) $subject->getKey(), $event->acceptable_id);
            $events[$index] = $event->id;
        }
        self::assertCount(count($subjects), array_unique($events));
        foreach ($subjects as $index => $subject) {
            self::assertSame($events[$index], $this->record->accept($subject, $version)->id);
            self::assertSame([$events[$index]], $this->queries->history($subject)->modelKeys());
        }

        $declined = $this->record->decline($subjects[0], $version);
        self::assertSame([$declined->id, $events[0]], $this->queries->history($subjects[0])->modelKeys());
        self::assertTrue($this->queries->hasAcceptedCurrent($subjects[1], 'terms', 'es'));
        $next = $this->publish('2');
        foreach ($subjects as $index => $subject) {
            self::assertSame($index !== 0, $this->queries->satisfiesRequirement($subject, 'terms', 'es'));
            self::assertSame($index === 0 ? [$next->id] : [], $this->queries->pending($subject, 'es')->modelKeys());
        }
    }

    /**
     * Cambiar los indicadores modifica el requisito sin producir decisiones artificiales.
     */
    public function testRequirements(): void
    {
        $subject = $this->subject;
        $first = $this->publish('1');
        $this->record->accept($subject, $first);
        $current = $this->publish('2');
        foreach ([false, true] as $required) {
            foreach ([false, true] as $repeat) {
                $this->policy->update(['requires_acceptance' => $required, 'requires_reacceptance' => $repeat]);
                self::assertTrue($this->queries->hasAccepted($subject, $first));
                self::assertFalse($this->queries->hasAcceptedCurrent($subject, 'terms', 'es'));
                self::assertSame(!($required && $repeat), $this->queries->satisfiesRequirement($subject, 'terms', 'es'));
                self::assertSame($required && $repeat ? [$current->id] : [], $this->queries->pending($subject, 'ES')->modelKeys());
                self::assertSame(!$required, $this->queries->satisfiesRequirement(NumericSubject::create(), 'terms', 'es'));
            }
        }
        self::assertSame(1, PolicyAcceptance::count());
        $this->record->accept($subject, $current);
        self::assertTrue($this->queries->satisfiesRequirement($subject, 'terms', 'es'));
    }

    /**
     * Una retirada histórica posterior no invalida una decisión explícita de la versión actual.
     */
    public function testDecisionPriority(): void
    {
        $this->policy->update(['requires_acceptance' => true]);
        $subject = $this->subject;
        $first = $this->publish('1');
        $this->record->accept($subject, $first);
        $second = $this->publish('2');
        $this->record->decline($subject, $second);
        self::assertFalse($this->queries->satisfiesRequirement($subject, 'terms', 'es'));
        $third = $this->publish('3');
        self::assertSame([$third->id], $this->queries->pending($subject, 'es')->modelKeys());
        $this->record->accept($subject, $third);
        $fourth = $this->publish('4');
        self::assertTrue($this->queries->satisfiesRequirement($subject, 'terms', 'es'));
        $this->rejects(fn () => $this->record->withdraw($subject, $fourth));
        $this->record->withdraw($subject, $third);
        self::assertFalse($this->queries->satisfiesRequirement($subject, 'terms', 'es'));
        $this->record->accept($subject, $fourth);
        $this->record->withdraw($subject, $first);
        self::assertTrue($this->queries->satisfiesRequirement($subject, 'terms', 'es'));
        self::assertTrue($this->queries->pending($subject, 'es')->isEmpty());
    }

    /**
     * Una entrada ajena o futura no puede resolver el requisito del idioma solicitado.
     */
    public function testIsolationAndFilters(): void
    {
        $this->policy->update(['requires_acceptance' => true]);
        $other = $this->createPolicy('privacy');
        $other->update(['requires_acceptance' => true]);
        $subject = $this->subject;
        $english = $this->publish('1', 'en');
        $spanish = $this->publish('1');
        $privacy = $this->publish('1', 'es', $other);
        $this->record->accept($subject, $english);
        $this->record->accept($subject, $privacy);
        $this->record->accept(NumericSubject::create(), $spanish);
        $future = app(PublishVersion::class)->execute($this->draft('2'), Carbon::now('UTC')->addHour());
        // Simula un dato importado por fuera de las acciones.
        $event = $future->acceptances()->make(['action' => PolicyAcceptanceAction::Accepted, 'recorded_at' => Carbon::now('UTC')]);
        $event->acceptable()->associate($subject);
        $event->save();
        self::assertSame([$spanish->id], $this->queries->pending($subject, 'es')->modelKeys());
        self::assertTrue($this->queries->pending($subject, 'en')->isEmpty());
        $declined = $this->record->decline($subject, $spanish);
        self::assertCount(4, $this->queries->history($subject));
        self::assertCount(3, $this->queries->history($subject, $this->policy));
        self::assertCount(1, $this->queries->history($subject, version: $privacy));
        self::assertSame([$declined->id], $this->queries->history($subject, action: PolicyAcceptanceAction::Declined)->modelKeys());
        self::assertCount(0, $this->queries->history($subject, $other, $spanish, PolicyAcceptanceAction::Declined));
    }

    /**
     * Incluye el acceso a la política durante la enumeración.
     */
    public function testPendingQueryCount(): void
    {
        $count = null;
        foreach ([1, 5] as $size) {
            for ($i = 0; $i < $size; $i++) {
                $policy = $this->createPolicy("terms-$size-$i");
                $policy->update(['requires_acceptance' => true]);
                $this->publish('1', 'es', $policy);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $codes = $this->queries->pending($this->subject, 'es')->pluck('policy.code');
            DB::disableQueryLog();
            self::assertCount($size === 1 ? 1 : 6, $codes);
            self::assertSame('terms-1-0', $codes->first());
            $count ??= count(DB::getQueryLog());
            self::assertSame($count, count(DB::getQueryLog()));
            self::assertLessThanOrEqual(3, $count);
        }
    }

    /**
     * La información personal solo se persiste con la opción correspondiente activa.
     */
    public function testPrivacy(): void
    {
        $version = $this->publish('1');
        $subject = $this->subject;
        $context = new DecisionContext('2001:db8::1', 'Example', ['source' => 'portal']);
        self::assertFalse(config('policies.record_ip'));
        self::assertFalse(config('policies.record_user_agent'));
        $event = $this->record->accept($subject, $version, $context)->fresh();
        self::assertNull($event->ip_address);
        self::assertNull($event->user_agent);
        self::assertSame(['source' => 'portal'], $event->metadata);
        config(['policies.record_ip' => true]);
        $ip = $this->record->decline($subject, $version, $context)->fresh();
        self::assertSame('2001:db8::1', $ip->ip_address);
        self::assertNull($ip->user_agent);
        config(['policies.record_ip' => false, 'policies.record_user_agent' => true]);
        $agent = $this->record->accept($subject, $version, $context)->fresh();
        self::assertNull($agent->ip_address);
        self::assertSame('Example', $agent->user_agent);
        $this->rejects(fn () => new DecisionContext('invalid'), InvalidArgumentException::class);
        $this->rejects(fn () => new DecisionContext(userAgent: str_repeat('x', 1025)), InvalidArgumentException::class);
        $mutable = (object) ['key' => 'small'];
        $changed = new DecisionContext(metadata: [$mutable]);
        $mutable->key = str_repeat('x', 8192);
        foreach ([$changed, new DecisionContext(metadata: [NAN]), new DecisionContext(metadata: [str_repeat('x', 8189)])] as $invalid) {
            $this->rejects(fn () => $this->record->withdraw($subject, $version, $invalid), InvalidArgumentException::class);
        }
        self::assertSame(3, PolicyAcceptance::count());
        $limit = new DecisionContext('192.0.2.1', str_repeat('x', 1024), [str_repeat('x', 8188)]);
        self::assertSame($limit->metadata, $this->record->withdraw($subject, $version, $limit)->fresh()->metadata);
    }

    /**
     * Verifica la fila original después de intentos ordinarios y silenciosos.
     */
    public function testIntegrity(): void
    {
        $version = $this->publish('1');
        $event = $this->record->accept($this->subject, $version);
        $before = $event->fresh()->getAttributes();
        $this->rejects(fn () => $event->update(['action' => PolicyAcceptanceAction::Declined]));
        $this->rejects(fn () => $event->forceFill(['recorded_at' => Carbon::now()->addDay()])->saveQuietly());
        $this->rejects(fn () => $event->delete());
        $this->rejects(fn () => $event->deleteQuietly());
        $this->rejects(fn () => $event->increment('acceptable_id'));
        self::assertSame($before, $event->fresh()->getAttributes());
        PolicyAcceptance::creating(static fn () => false);
        $this->rejects(fn () => $this->record->decline($this->subject, $version), RuntimeException::class);
        self::assertSame(1, PolicyAcceptance::count());
        self::assertSame(0, DB::transactionLevel());
    }

    /**
     * Distingue la fecha del servidor de la zona local y de datos ajenos al contrato.
     */
    public function testUtc(): void
    {
        $timezone = date_default_timezone_get();
        try {
            config(['app.timezone' => 'America/Caracas']);
            date_default_timezone_set('America/Caracas');
            $version = $this->publish('1');
            $context = new DecisionContext(metadata: ['recorded_at' => '1990-01-01', 'acceptable_id' => 'fake']);
            $event = $this->record->accept($this->subject, $version, $context)->fresh();
            self::assertSame((string) $this->subject->id, $event->acceptable_id);
            self::assertSame('2026-01-01 10:00:01', $event->getRawOriginal('recorded_at'));
            self::assertSame('2026-01-01T10:00:01+00:00', $event->recorded_at->toIso8601String());
            self::assertSame('06:00:01', $event->recorded_at->setTimezone('America/Caracas')->toTimeString());
            self::assertSame('America/Caracas', date_default_timezone_get());

            // Una importación anterior con un id mayor no debe prevalecer por su orden de inserción.
            $older = $event->replicate();
            $older->action = PolicyAcceptanceAction::Declined;
            $older->recorded_at = Carbon::parse('2026-01-01 05:59:59', 'America/Caracas');
            $older->save();
            self::assertSame('2026-01-01 09:59:59', $older->fresh()->getRawOriginal('recorded_at'));
            self::assertSame([$event->id, $older->id], $this->queries->history($this->subject)->modelKeys());
            self::assertTrue($this->queries->hasAccepted($this->subject, $version));
        } finally {
            date_default_timezone_set($timezone);
        }
    }
}
