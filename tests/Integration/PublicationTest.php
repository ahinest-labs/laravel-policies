<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\EndPublication;
use Ahinest\LaravelPolicies\Actions\ModifyDraft;
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Ahinest\LaravelPolicies\Services\VersionQueries;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Verifica las transiciones y la selección temporal con un reloj controlado.
 *
 * - setUp(), draft() y rejects() preparan los ejemplos y comprueban errores.
 * - testImmediateAndScheduled() comprueba los límites de vigencia y el archivo.
 * - testIndependentTimelinesAndConflicts() separa políticas, fechas e idiomas.
 * - testUnavailablePolicies() excluye políticas inactivas y eliminadas.
 * - testInvalidDocumentAndDate() rechaza fechas pasadas y archivos inválidos.
 * - testCancellationBeforeEntry() conserva la versión anterior.
 * - testWithdrawalAfterEntry() evita reactivar una publicación histórica.
 * - testTransitionsAndRetention() comprueba estados terminales y conservación del historial.
 * - testInstanceProtection() impide modificaciones de instancia y borrados.
 * - testStaleDraft() simula dos operaciones con copias desactualizadas.
 * - testUtcWithNonUtcApplication() comprueba escritura, lectura y consulta en UTC.
 */
final class PublicationTest extends PersistenceTestCase
{
    private Policy $policy;
    private PublishVersion $publish;
    private EndPublication $end;
    private VersionQueries $versions;

    /**
     * Fija el reloj en UTC y restaura el estado temporal al finalizar.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00 UTC'));
        $this->beforeApplicationDestroyed(static fn () => Carbon::setTestNow());
        Storage::fake('publications');
        config(['policies.disk' => 'publications']);
        $this->policy = $this->createPolicy('terms');
        $this->publish = app(PublishVersion::class);
        $this->end = app(EndPublication::class);
        $this->versions = app(VersionQueries::class);
    }

    /**
     * Crea un documento verificable a través de la acción de la fase anterior.
     */
    private function draft(string $number, string $locale = 'es', ?Policy $policy = null): PolicyVersion
    {
        $file = UploadedFile::fake()->createWithContent('terms.pdf', MinimalPdf::CONTENT);

        return app(CreateDraft::class)->execute(($policy ?? $this->policy)->id, 'Terms', $number, $locale, $file);
    }

    /**
     * Requiere la excepción esperada sin interrumpir las comprobaciones de persistencia.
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

        self::fail('La operación debió rechazarse.');
    }

    /**
     * El número de versión y el orden de publicación no determinan la vigencia.
     */
    public function testImmediateAndScheduled(): void
    {
        $first = $this->publish->execute($this->draft('9'));
        $latest = $this->publish->execute($this->draft('1'), now()->addDays(2));
        $next = $this->publish->execute($this->draft('10'), now()->addDay());
        $this->draft('100');

        self::assertSame('2026-01-01 10:00:00', $first->getRawOriginal('published_at'));
        self::assertTrue($first->published_at->eq($first->effective_at));
        self::assertSame(PolicyVersionStatus::Published, $latest->status);
        self::assertSame([$next->id, $latest->id], $this->versions->scheduled('terms', 'ES')->modelKeys());
        // Las tres se publicaron en el mismo segundo. El historial desempata por id descendente.
        self::assertSame([$next->id, $latest->id, $first->id], $this->versions->history('terms')->modelKeys());
        self::assertTrue($this->versions->current('terms', 'es')->is($first));
        self::assertNull($this->versions->current('terms', 'es', now()->subSecond()));
        self::assertTrue($this->versions->current('terms', 'es', now()->addDay()->subSecond())->is($first));
        self::assertTrue($this->versions->current('terms', 'es', $next->effective_at)->is($next));
        self::assertTrue($this->versions->current('terms', 'es', $latest->effective_at)->is($latest));
        $this->rejects(fn () => $this->end->archive($first));

        Carbon::setTestNow($next->effective_at);
        self::assertSame([$next->id], $this->versions->currentAll()->modelKeys());
        self::assertSame([$latest->id], $this->versions->scheduled()->modelKeys());
        self::assertSame(PolicyVersionStatus::Published, $first->fresh()->status);
        $archived = $this->end->archive($first);
        self::assertSame(PolicyVersionStatus::Archived, $archived->status);
        self::assertTrue($this->versions->current('terms', 'es', $first->effective_at)->is($first));
        self::assertTrue(app(PdfStorage::class)->verify($first->id));
        $this->rejects(fn () => $this->end->withdraw($archived));
        $this->rejects(fn () => $this->publish->execute($archived));
    }

    /**
     * Reserva cada segundo de vigencia solo dentro de una política e idioma.
     */
    public function testIndependentTimelinesAndConflicts(): void
    {
        $other = $this->createPolicy('privacy');
        $a = $this->publish->execute($this->draft('1'));
        $b = $this->publish->execute($this->draft('1', 'en_US'));
        $c = $this->publish->execute($this->draft('1', 'es', $other));
        $conflict = $this->draft('2');
        $this->rejects(fn () => $this->publish->execute($conflict));
        self::assertSame(PolicyVersionStatus::Draft, $conflict->fresh()->status);
        self::assertTrue($this->versions->current('terms', 'EN_us')->is($b));
        self::assertSame([$b->id, $a->id, $c->id], $this->versions->currentAll()->modelKeys());

        $future = $this->publish->execute($conflict, now()->addHour());
        $this->end->withdraw($future);
        $this->rejects(fn () => $this->publish->execute($this->draft('3'), now()->addHour()));
        self::assertSame([$future->id, $a->id], $this->versions->history('terms', 'es')->modelKeys());
    }

    /**
     * La visibilidad pública depende del estado actual de la política.
     */
    public function testUnavailablePolicies(): void
    {
        $this->publish->execute($this->draft('1'));
        $this->publish->execute($this->draft('2'), now()->addHour());
        $draft = $this->draft('3');
        $this->policy->update(['is_active' => false]);
        $this->rejects(fn () => $this->publish->execute($draft, now()->addDay()));
        self::assertNull($this->versions->current('terms', 'es'));
        self::assertTrue($this->versions->currentAll()->isEmpty());
        self::assertTrue($this->versions->scheduled()->isEmpty());

        $this->policy->update(['is_active' => true]);
        $this->policy->delete();
        $this->rejects(fn () => $this->publish->execute($draft, now()->addDay()));
        self::assertTrue($this->versions->currentAll()->isEmpty());
        self::assertTrue($this->versions->scheduled()->isEmpty());
        self::assertCount(2, $this->versions->history('terms'));
    }

    /**
     * Una comprobación fallida conserva el estado original y ambas fechas nulas.
     */
    public function testInvalidDocumentAndDate(): void
    {
        $draft = $this->draft('1');
        $this->rejects(fn () => $this->publish->execute($draft, now()->subSecond()), InvalidArgumentException::class);
        $disk = Storage::disk($draft->disk);
        $disk->put($draft->file_path, str_replace('1.4', '1.5', MinimalPdf::CONTENT));
        $this->rejects(fn () => $this->publish->execute($draft), RuntimeException::class);
        $disk->delete($draft->file_path);
        $this->rejects(fn () => $this->publish->execute($draft), RuntimeException::class);
        self::assertSame(PolicyVersionStatus::Draft, $draft->refresh()->status);
        self::assertNull($draft->published_at);
        self::assertNull($draft->effective_at);
        self::assertTrue($this->versions->history('terms')->isEmpty());
    }

    /**
     * La retirada anterior a la fecha programada nunca desplaza a la versión en vigor.
     */
    public function testCancellationBeforeEntry(): void
    {
        $current = $this->publish->execute($this->draft('1'));
        $future = $this->publish->execute($this->draft('2'), now()->addDay());
        $this->end->withdraw($future);
        self::assertTrue($this->versions->scheduled()->isEmpty());
        self::assertTrue($this->versions->current('terms', 'es', $future->effective_at)->is($current));
        self::assertSame([$current->id], $this->versions->currentAll(now()->addDays(2))->modelKeys());
    }

    /**
     * La fecha final es exclusiva. El intervalo vacío dura hasta la siguiente vigencia.
     */
    public function testWithdrawalAfterEntry(): void
    {
        $first = $this->publish->execute($this->draft('1'));
        $second = $this->publish->execute($this->draft('2'), now()->addHour());
        $third = $this->publish->execute($this->draft('3'), now()->addDay());
        Carbon::setTestNow(now()->addHours(2));
        $withdrawn = $this->end->withdraw($second);
        self::assertNull($this->versions->current('terms', 'es'));
        self::assertTrue($this->versions->currentAll()->isEmpty());
        self::assertTrue($this->versions->current('terms', 'es', $first->effective_at)->is($first));
        self::assertTrue($this->versions->current('terms', 'es', $withdrawn->ended_at->copy()->subSecond())->is($second));
        self::assertNull($this->versions->current('terms', 'es', $withdrawn->ended_at));
        self::assertTrue($this->versions->current('terms', 'es', $third->effective_at)->is($third));
    }

    /**
     * Las transiciones terminales conservan documento, fechas y decisiones.
     */
    public function testTransitionsAndRetention(): void
    {
        $draft = $this->draft('1');
        $this->rejects(fn () => $this->end->withdraw($draft));
        $this->rejects(fn () => $this->end->archive($draft));
        $published = $this->publish->execute($draft);
        $this->rejects(fn () => $this->publish->execute($draft));
        $event = $published->acceptances()->create([
            'acceptable_type' => 'subject',
            'acceptable_id' => '42',
            'action' => 'accepted',
            'recorded_at' => now(),
        ]);
        $withdrawn = $this->end->withdraw($published);
        self::assertSame(PolicyVersionStatus::Withdrawn, $withdrawn->status);
        self::assertTrue($withdrawn->acceptances()->sole()->is($event));
        self::assertTrue(app(PdfStorage::class)->verify($withdrawn->id));
        foreach (['title', 'version', 'policy_id', 'locale', 'file_path', 'disk', 'file_size', 'checksum', 'published_at', 'effective_at'] as $key) {
            self::assertSame($published->getRawOriginal($key), $withdrawn->getRawOriginal($key));
        }
        $this->rejects(fn () => $this->end->archive($withdrawn));
        $this->rejects(fn () => $this->end->withdraw($published));
        $this->rejects(fn () => $this->publish->execute($withdrawn));
        $this->rejects(fn () => $withdrawn->delete());
        self::assertNull($this->versions->current('terms', 'es'));
    }

    /**
     * Comprueba cambios parciales, transiciones manuales y borrado físico.
     */
    public function testInstanceProtection(): void
    {
        $draft = $this->draft('1');
        $this->rejects(fn () => $draft->update(['status' => 'published']));
        $draft->refresh();
        $this->rejects(fn () => $draft->update(['effective_at' => now()]));
        $published = $this->publish->execute($draft->refresh());

        foreach ([
            'title' => 'Changed', 'policy_id' => 999, 'version' => '2', 'locale' => 'en',
            'disk' => 'other', 'file_path' => 'other.pdf', 'file_size' => 1, 'checksum' => str_repeat('b', 64),
            'published_at' => now()->addDay(), 'effective_at' => null, 'ended_at' => now(),
            'status' => 'draft',
        ] as $field => $value) {
            $this->rejects(fn () => $published->fresh()->update([$field => $value]));
        }
        $this->rejects(fn () => $published->delete());
        $this->rejects(fn () => $draft->delete());
        $this->rejects(fn () => $draft->update(['title' => 'Obsolete']));
        self::assertSame($published->getAttributes(), $published->fresh()->getAttributes());
    }

    /**
     * Simula publicaciones y reemplazos intercalados con instancias desactualizadas.
     */
    public function testStaleDraft(): void
    {
        $first = $this->draft('1');
        $file = UploadedFile::fake()->createWithContent('new.pdf', MinimalPdf::CONTENT);
        $modify = app(ModifyDraft::class);
        $replaced = $modify->replace($first, $file);
        $this->rejects(fn () => $this->publish->execute($first));
        $this->publish->execute($replaced);
        $this->rejects(fn () => $modify->replace($replaced, $file));
        $this->rejects(fn () => $modify->delete($replaced));
        self::assertTrue(app(PdfStorage::class)->verify($replaced->id));
    }

    /**
     * Simula una aplicación en Caracas sin alterar permanentemente el proceso de pruebas.
     */
    public function testUtcWithNonUtcApplication(): void
    {
        $timezone = date_default_timezone_get();
        try {
            config(['app.timezone' => 'America/Caracas']);
            date_default_timezone_set('America/Caracas');
            $at = Carbon::parse('2026-01-01 08:00:00', 'America/Caracas');
            $published = $this->publish->execute($this->draft('1'), $at);
            self::assertSame('2026-01-01 10:00:00', $published->getRawOriginal('published_at'));
            $raw = DB::table('policy_versions')->where('id', $published->id)->value('effective_at');
            self::assertSame('2026-01-01 12:00:00', $raw);
            self::assertSame('2026-01-01T12:00:00+00:00', $published->effective_at->toIso8601String());
            self::assertNull($this->versions->current('terms', 'es', $at->copy()->subSecond()));
            self::assertTrue($this->versions->current('terms', 'es', $at)->is($published));
            self::assertSame('America/Caracas', $at->timezoneName);
            self::assertSame('America/Caracas', date_default_timezone_get());
            self::assertSame('America/Caracas', config('app.timezone'));
        } finally {
            date_default_timezone_set($timezone);
        }
    }
}
