<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\MariaDB;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\ModifyDraft;
use Ahinest\LaravelPolicies\Actions\PublishVersion;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Ahinest\LaravelPolicies\Tests\Integration\PersistenceTestCase;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;

/**
 * Comprueba contención real entre dos sesiones independientes de InnoDB.
 *
 * - testLocksDuringVerification() intenta publicar y cambiar el archivo mientras se verifica.
 * - assertLockTimeout() exige el código de espera agotada de MariaDB.
 */
final class PublicationLockTest extends PersistenceTestCase
{
    /**
     * Solo se simula el punto de intercalado del disco. Las sentencias llegan a MariaDB.
     */
    public function testLocksDuringVerification(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            self::markTestSkipped('Requiere la conexión MariaDB de pruebas.');
        }

        $disk = Storage::fake('publication-locks');
        $uploads = Storage::fake('competing-uploads');
        config(['policies.disk' => 'publication-locks']);
        $policy = $this->createPolicy();
        $file = UploadedFile::fake()->createWithContent('terms.pdf', MinimalPdf::CONTENT);
        $create = app(CreateDraft::class);
        $draft = $create->execute($policy->id, 'Terms', '1', 'es', $file);
        $other = $create->execute($policy->id, 'Terms', '2', 'es', $file);
        $publish = app(PublishVersion::class);

        config(['database.connections.competitor' => config('database.connections.policies_test')]);
        $competitor = DB::connection('competitor');
        $competitor->statement('SET SESSION innodb_lock_wait_timeout = 1');
        self::assertNotSame(
            DB::selectOne('SELECT CONNECTION_ID() AS id')->id,
            $competitor->selectOne('SELECT CONNECTION_ID() AS id')->id
        );

        $probe = Mockery::mock(FilesystemAdapter::class);
        $probe->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        $probe->shouldReceive('fileExists')->once()->andReturnUsing($disk->fileExists(...));
        $probe->shouldReceive('readStream')->once()->andReturnUsing(function ($path) use ($disk, $draft, $other, $publish, $file) {
            self::assertSame(1, DB::transactionLevel());
            DB::usingConnection('competitor', function () use ($draft, $other, $publish, $file): void {
                // Otra versión de la misma política requiere el bloqueo de la política.
                $this->assertLockTimeout(fn () => $publish->execute($other));

                // Una escritura directa comprueba además el bloqueo independiente de la versión.
                $this->assertLockTimeout(fn () => DB::table('policy_versions')
                    ->where('id', $draft->id)->update(['file_path' => 'unexpected.pdf']));

                config(['policies.disk' => 'competing-uploads']);
                $this->assertLockTimeout(fn () => app(ModifyDraft::class)->replace($draft, $file));
            });

            return $disk->readStream($path);
        });

        Storage::set('publication-locks', $probe);
        try {
            $published = $publish->execute($draft);
        } finally {
            Storage::set('publication-locks', $disk);
            DB::purge('competitor');
        }

        self::assertSame(PolicyVersionStatus::Published, $published->status);
        self::assertSame(PolicyVersionStatus::Draft, $other->fresh()->status);
        self::assertSame($draft->file_path, $published->file_path);
        self::assertSame([], $uploads->allFiles());
        self::assertTrue(app(PdfStorage::class)->verify($published->id));
    }

    /**
     * Distingue un bloqueo real de una excepción funcional o de conexión.
     */
    private function assertLockTimeout(callable $operation): void
    {
        try {
            $operation();
        } catch (QueryException $error) {
            self::assertSame(1205, $error->errorInfo[1]);

            return;
        }

        self::fail('Una segunda conexión pudo escribir durante la verificación.');
    }
}
