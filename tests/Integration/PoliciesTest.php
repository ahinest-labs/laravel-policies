<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\ManagePolicy;
use Ahinest\LaravelPolicies\Actions\RecordDecision;
use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Events;
use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Exceptions\EventDispatchException;
use Ahinest\LaravelPolicies\Facades\Policies;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PoliciesManager;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Ahinest\LaravelPolicies\Tests\Fixtures\NumericSubject;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use LogicException;
use Mockery;
use RuntimeException;
use Throwable;

/**
 * Verifica la interfaz integrada y los efectos visibles después de confirmar cada operación.
 *
 * - setUp(), upload(), draft() y rejects() preparan y observan operaciones de prueba.
 * - testCatalog() comprueba el contrato, la fachada, el borrado lógico y la restauración.
 * - testValidation() protege el código y los atributos del catálogo.
 * - testDocuments() comprueba las transiciones y la lectura del PDF.
 * - testDecisions() verifica privacidad, idempotencia y conservación del historial.
 * - testRollback() rechaza eventos de éxito tras excepciones dentro de la transacción.
 * - testListenerFailure() distingue un fallo de entrega del fallo de escritura.
 * - testCleanupFailureAfterCommit() verifica los fallos de limpieza y entrega combinados.
 * - testFailedUploadCompensation() distingue la limpieza previa a una confirmación.
 */
final class PoliciesTest extends PersistenceTestCase
{
    private PoliciesContract $api;
    private Policy $policy;
    private NumericSubject $subject;

    /** @var list<Events\DomainEvent> */
    private array $events = [];

    /**
     * Observa eventos reales y exige que el consumidor ya pueda leer el estado confirmado.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00 UTC'));
        $this->beforeApplicationDestroyed(static fn () => Carbon::setTestNow());
        Storage::fake('integration');
        config(['policies.disk' => 'integration']);
        Schema::create('numeric_subjects', fn (Blueprint $table) => $table->id());
        $this->beforeApplicationDestroyed(static fn () => Schema::drop('numeric_subjects'));
        $this->subject = NumericSubject::create();
        $this->policy = $this->createPolicy('terms');
        $this->api = app(PoliciesContract::class);
        Event::listen('Ahinest\\LaravelPolicies\\Events\\*', function (string $name, array $payload): void {
            self::assertSame(0, DB::transactionLevel());
            self::assertSame($name, $payload[0]::class);
            $this->events[] = $payload[0];
        });
    }

    /**
     * Genera un documento válido en el disco de pruebas.
     */
    private function upload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('terms.pdf', MinimalPdf::CONTENT);
    }

    /**
     * Usa la fachada para iniciar las operaciones de una versión.
     */
    private function draft(string $number = '1'): PolicyVersion
    {
        return Policies::createDraft($this->policy->id, 'Terms', $number, 'es', $this->upload());
    }

    /**
     * Permite contrastar la excepción con las filas y archivos resultantes.
     *
     * @template T of Throwable
     * @param class-string<T> $type
     * @return T
     */
    private function rejects(string $type, callable $operation): Throwable
    {
        try {
            $operation();
        } catch (Throwable $failure) {
            self::assertInstanceOf($type, $failure);

            return $failure;
        }

        self::fail('La operación debía producir una excepción.');
    }

    /**
     * Alterna las tres vías de acceso y comprueba que cada cambio se emita una sola vez.
     */
    public function testCatalog(): void
    {
        self::assertInstanceOf(PoliciesManager::class, $this->api);
        self::assertSame($this->api, Policies::getFacadeRoot());
        $policy = Policies::createPolicy(['code' => ' privacy ', 'name' => ' Privacy ', 'description' => 'Details']);
        self::assertSame('Privacy', $policy->name);
        self::assertSame([$policy->id, $this->policy->id], $this->api->all()->modelKeys());
        $updated = $this->api->updatePolicy($policy, ['description' => null, 'is_active' => false]);
        self::assertFalse($updated->is_active);
        self::assertNull(Policies::find('privacy')->description);
        $this->api->updatePolicy($policy, ['is_active' => false]);
        app(ManagePolicy::class)->delete($policy);
        Policies::deletePolicy($policy);
        self::assertNull(Policies::find('privacy'));
        self::assertTrue(Policies::find('privacy', true)->trashed());
        self::assertCount(1, Policies::all());
        self::assertCount(2, Policies::all(true));
        $this->rejects(InvalidArgumentException::class, fn () => Policies::createPolicy(['code' => 'privacy', 'name' => 'Copy']));
        $this->rejects(LogicException::class, fn () => Policies::updatePolicy($policy, ['name' => 'Other']));
        self::assertFalse(Policies::restorePolicy($policy)->is_active);
        self::assertFalse($this->api->restorePolicy($policy)->trashed());
        self::assertSame([
            Events\PolicyCreated::class, Events\PolicyUpdated::class, Events\PolicyDeleted::class, Events\PolicyRestored::class,
        ], array_map('get_class', $this->events));
        foreach ($this->events as $event) {
            self::assertSame(['policyId' => $policy->id, 'code' => 'privacy'], get_object_vars($event));
        }
    }

    /**
     * La validación no depende de la tolerancia de SQLite a tamaños y tipos.
     */
    public function testValidation(): void
    {
        $base = ['code' => 'new', 'name' => 'Name'];
        foreach ([
            ['id' => 4], ['deleted_at' => null], ['code' => 'terms'], ['code' => ' '], ['code' => str_repeat('x', 101)],
            ['name' => null], ['name' => ''], ['name' => str_repeat('é', 256)], ['description' => false],
            ['description' => str_repeat('é', 32768)], ['is_active' => 1], ['requires_acceptance' => 'true'],
            ['requires_reacceptance' => null],
        ] as $invalid) {
            $this->rejects(InvalidArgumentException::class, fn () => $this->api->createPolicy($invalid + $base));
        }
        foreach ([['code' => 'new'], ['created_at' => now()], ['name' => null], ['is_active' => 0]] as $invalid) {
            $this->rejects(InvalidArgumentException::class, fn () => Policies::updatePolicy($this->policy, $invalid));
        }
        $this->rejects(LogicException::class, fn () => $this->policy->updateQuietly(['code' => 'new']));
        self::assertSame('terms', $this->policy->fresh()->code);
        self::assertSame([], $this->events);
        $valid = $this->api->createPolicy(['code' => str_repeat('a', 100), 'name' => str_repeat('é', 255)]);
        self::assertTrue($valid->is_active);
        self::assertCount(2, $this->api->all());
    }

    /**
     * La publicación programada se notifica al confirmar y no al consultar su vigencia.
     */
    public function testDocuments(): void
    {
        $draft = app(CreateDraft::class)->execute($this->policy->id, 'Terms', '1', 'es', $this->upload());
        $replaced = $this->api->replaceDraft($draft, $this->upload());
        self::assertTrue(Policies::verifyDocument($draft->id));
        $stream = $this->api->readDocument($draft->id);
        try {
            self::assertSame(MinimalPdf::CONTENT, stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
        $this->rejects(LogicException::class, fn () => $this->api->deleteDraft($draft));
        Policies::deleteDraft($replaced);
        self::assertNull($draft->fresh());
        $first = $this->api->publish($this->draft('2'));
        $this->rejects(LogicException::class, fn () => Policies::archive($first));
        $at = Carbon::now('UTC')->addHour();
        $next = Policies::publish($this->draft('3'), $at);
        self::assertSame([$next->id], $this->api->scheduled('terms', 'es')->modelKeys());
        self::assertTrue($first->is($this->api->current('terms', 'es')));
        self::assertSame([$next->id], Policies::currentAll($at)->modelKeys());
        Carbon::setTestNow($at);
        $this->api->archive($first);
        Policies::withdrawVersion($next);
        self::assertCount(2, Policies::versions('terms', 'es'));
        self::assertSame([
            Events\PolicyVersionCreated::class, Events\PolicyVersionUpdated::class, Events\PolicyVersionDeleted::class,
            Events\PolicyVersionCreated::class, Events\PolicyVersionPublished::class, Events\PolicyVersionCreated::class,
            Events\PolicyVersionPublished::class, Events\PolicyVersionArchived::class, Events\PolicyVersionWithdrawn::class,
        ], array_map('get_class', $this->events));
        self::assertSame($draft->id, $this->events[2]->versionId);
        self::assertSame($at->toIso8601String(), $this->events[6]->effectiveAt);
        self::assertArrayNotHasKey('file_path', get_object_vars($this->events[0]));
    }

    /**
     * El borrado no destruye decisiones. Restaurar vuelve a evaluar el requisito actual.
     */
    public function testDecisions(): void
    {
        $subject = $this->subject;
        $version = $this->api->publish($this->draft());
        $this->api->updatePolicy($this->policy, ['requires_acceptance' => true, 'requires_reacceptance' => true]);
        $this->events = [];
        config(['policies.record_ip' => true, 'policies.record_user_agent' => true]);
        $context = new DecisionContext('192.0.2.1', 'Example', ['private' => 'value']);
        $accepted = Policies::accept($subject, $version, $context);
        self::assertSame($accepted->id, app(RecordDecision::class)->accept($subject, $version)->id);
        self::assertTrue($this->api->hasAccepted($subject, $version));
        self::assertTrue(Policies::hasAcceptedCurrent($subject, 'terms', 'es'));
        self::assertTrue($this->api->satisfiesRequirement($subject, 'terms', 'es'));
        $this->api->decline($subject, $version);
        Policies::decline($subject, $version);
        $this->api->accept($subject, $version);
        $withdrawn = $this->api->withdrawAcceptance($subject, $version);
        Policies::withdrawAcceptance($subject, $version);
        self::assertTrue($withdrawn->is(Policies::latestDecision($subject, $version)));
        self::assertSame([
            Events\PolicyAccepted::class, Events\PolicyDeclined::class, Events\PolicyAccepted::class,
            Events\PolicyAcceptanceWithdrawn::class,
        ], array_map('get_class', $this->events));
        foreach ($this->events as $event) {
            self::assertEqualsCanonicalizing(['acceptanceId', 'policyId', 'versionId', 'recordedAt'], array_keys(get_object_vars($event)));
        }
        self::assertSame($accepted->id, $this->events[0]->acceptanceId);
        self::assertSame([$version->id], Policies::pending($subject, 'es')->modelKeys());
        $this->api->updatePolicy($this->policy, ['is_active' => false]);
        self::assertNull(Policies::current('terms', 'es'));
        self::assertEmpty(Policies::pending($subject, 'es'));
        $this->api->updatePolicy($this->policy, ['is_active' => true]);
        Policies::deletePolicy($this->policy);
        self::assertNull(Policies::current('terms', 'es'));
        self::assertEmpty(Policies::pending($subject, 'es'));
        self::assertCount(2, $this->api->acceptanceHistory($subject, $this->policy, $version, PolicyAcceptanceAction::Accepted));
        self::assertTrue($this->api->verifyDocument($version->id));
        $this->api->restorePolicy($this->policy);
        self::assertSame([$version->id], Policies::pending($subject, 'es')->modelKeys());
        self::assertCount(4, Policies::acceptanceHistory($subject));
    }

    /**
     * Fuerza reversiones después de escribir y antes del commit en tres tipos de operación.
     */
    public function testRollback(): void
    {
        $version = $this->api->publish($this->draft());
        $this->events = [];
        $fail = static function (): void {
            throw new RuntimeException('Fallo previo a la confirmación.');
        };
        Policy::updated($fail);
        PolicyVersion::created($fail);
        PolicyAcceptance::created($fail);
        $this->rejects(RuntimeException::class, fn () => $this->api->updatePolicy($this->policy, ['is_active' => false]));
        $this->rejects(RuntimeException::class, fn () => $this->draft('2'));
        $this->rejects(RuntimeException::class, fn () => Policies::accept($this->subject, $version));
        $this->rejects(LogicException::class, fn () => DB::transaction(fn () => Policies::deletePolicy($this->policy)));
        self::assertTrue($this->policy->fresh()->is_active);
        self::assertSame(1, PolicyVersion::count());
        self::assertSame([$version->file_path], Storage::disk('integration')->allFiles());
        self::assertSame(0, PolicyAcceptance::count());
        self::assertSame([], $this->events);
    }

    /**
     * La excepción de entrega conserva la causa. El PDF y la decisión ya son definitivos.
     */
    public function testListenerFailure(): void
    {
        $calls = 0;
        $listener = static function () use (&$calls): void {
            self::assertSame(0, DB::transactionLevel());
            $calls++;
            throw new RuntimeException('Fallo del consumidor.');
        };
        Event::listen(Events\PolicyVersionCreated::class, $listener);
        Event::listen(Events\PolicyAccepted::class, $listener);
        $error = $this->rejects(EventDispatchException::class, fn () => $this->draft());
        self::assertSame('Fallo del consumidor.', $error->getPrevious()->getMessage());
        self::assertNull($error->cleanupFailure);
        $draft = PolicyVersion::findOrFail($error->event->versionId);
        self::assertTrue($this->api->verifyDocument($draft->id));
        $version = $this->api->publish($draft);
        $error = $this->rejects(EventDispatchException::class, fn () => Policies::accept($this->subject, $version));
        self::assertSame($error->event->acceptanceId, $this->api->accept($this->subject, $version)->id);
        self::assertSame(1, PolicyAcceptance::count());
        self::assertSame(2, $calls);
    }

    /**
     * La limpieza fallida permite entregar el evento y conservar ambos fallos si el listener falla.
     */
    public function testCleanupFailureAfterCommit(): void
    {
        $draft = $this->draft();
        $other = $this->draft('2');
        $this->events = [];
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        $disk->shouldReceive('delete')->twice()->andReturnFalse();
        Storage::set('integration', $disk);
        Storage::fake('replacement');
        config(['policies.disk' => 'replacement']);
        $cleanup = $this->rejects(DocumentCleanupException::class, fn () => Policies::replaceDraft($draft, $this->upload()));
        self::assertTrue($cleanup->committed);
        self::assertSame($draft->file_path, $cleanup->path);
        self::assertTrue($this->api->verifyDocument($draft->id));
        self::assertCount(1, $this->events);
        self::assertInstanceOf(Events\PolicyVersionUpdated::class, $this->events[0]);
        Event::listen(Events\PolicyVersionDeleted::class, static function (): void {
            throw new RuntimeException('Error adicional.');
        });
        $failure = $this->rejects(EventDispatchException::class, fn () => Policies::deleteDraft($other));
        self::assertSame($other->id, $failure->event->versionId);
        self::assertSame($other->file_path, $failure->cleanupFailure->path);
        self::assertTrue($failure->cleanupFailure->committed);
        self::assertSame('Error adicional.', $failure->getPrevious()->getMessage());
        self::assertNull($other->fresh());
    }

    /**
     * Si la carga y su compensación fallan, no existe un borrador confirmado que notificar.
     */
    public function testFailedUploadCompensation(): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        $disk->shouldReceive('putFileAs')->once()->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnFalse();
        Storage::set('integration', $disk);
        $failure = $this->rejects(DocumentCleanupException::class, fn () => $this->draft());
        self::assertFalse($failure->committed);
        self::assertSame(0, PolicyVersion::count());
        self::assertSame([], $this->events);
    }
}
