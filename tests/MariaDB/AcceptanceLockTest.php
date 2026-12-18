<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\MariaDB;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\ManagePolicy;
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Actions\RecordDecision;
use Ahinest\LaravelPolicies\Events\PolicyAccepted;
use Ahinest\LaravelPolicies\Events\PolicyUpdated;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Ahinest\LaravelPolicies\Tests\Fixtures\NumericSubject;
use Ahinest\LaravelPolicies\Tests\Integration\PersistenceTestCase;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Comprueba la exclusión de escritores en dos sesiones de MariaDB.
 *
 * - testConcurrentRetry() comprueba el bloqueo del catálogo, el reintento y el evento confirmado.
 */
final class AcceptanceLockTest extends PersistenceTestCase
{
    /**
     * Intercala la segunda llamada cuando todavía no existe una decisión que se pueda bloquear.
     */
    public function testConcurrentRetry(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            self::markTestSkipped('Requiere la conexión MariaDB de pruebas.');
        }

        Schema::create('numeric_subjects', fn (Blueprint $table) => $table->id());
        $this->beforeApplicationDestroyed(static fn () => Schema::drop('numeric_subjects'));
        $subject = NumericSubject::create();
        Storage::fake('acceptance-locks');
        config([
            'policies.disk' => 'acceptance-locks',
            'database.connections.competitor' => config('database.connections.policies_test'),
        ]);
        $file = UploadedFile::fake()->createWithContent('terms.pdf', MinimalPdf::CONTENT);
        $policy = $this->createPolicy();
        $draft = app(CreateDraft::class)->execute($policy->id, 'Terms', '1', 'es', $file);
        $version = app(PublishVersion::class)->execute($draft);
        $action = app(RecordDecision::class);
        $competitor = DB::connection('competitor');
        $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');
        self::assertNotSame(
            DB::selectOne('SELECT CONNECTION_ID() AS id')->id,
            $competitor->selectOne('SELECT CONNECTION_ID() AS id')->id
        );

        $retry = fn () => DB::usingConnection('competitor', fn () => $action->accept(
            NumericSubject::findOrFail($subject->id),
            $version
        ));
        $delivered = [];
        Event::listen([PolicyAccepted::class, PolicyUpdated::class], static function ($event) use (&$delivered, $competitor): void {
            self::assertSame(0, DB::transactionLevel());
            $delivered[] = $event::class;
            self::assertSame(1, $competitor->table('policy_acceptances')->count());
        });
        $blocked = false;
        PolicyAcceptance::creating(function () use ($retry, $policy, &$blocked): void {
            self::assertSame('policies_test', DB::getDefaultConnection());
            self::assertSame(1, DB::transactionLevel());
            try {
                $retry();
                self::fail('La segunda sesión pudo registrar una decisión concurrente.');
            } catch (QueryException $error) {
                self::assertSame(1205, $error->errorInfo[1]);
                $blocked = true;
            }

            try {
                DB::usingConnection('competitor', fn () => app(ManagePolicy::class)->update($policy, ['is_active' => false]));
                self::fail('Se desactivó la política durante la decisión.');
            } catch (QueryException $error) {
                self::assertSame(1205, $error->errorInfo[1]);
            }
        });

        try {
            $first = $action->accept($subject, $version);
            self::assertTrue($blocked);
            self::assertSame($first->id, $retry()->id);
            self::assertSame(1, PolicyAcceptance::count());
            self::assertTrue($policy->fresh()->is_active);
            self::assertSame([PolicyAccepted::class], $delivered);
        } finally {
            DB::purge('competitor');
        }
    }
}
