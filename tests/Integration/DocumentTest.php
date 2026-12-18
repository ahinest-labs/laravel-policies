<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Actions\CreateDraft;
use Ahinest\LaravelPolicies\Actions\ModifyDraft;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Exceptions\DocumentCleanupException;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\PdfStorage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Mockery;
use RuntimeException;
use Throwable;

/**
 * Comprueba el ciclo documental sin conectar a un proveedor de almacenamiento real.
 *
 * - setUp(), upload() y draft() preparan el disco, la carga y el borrador.
 * - testPrivateDraft() comprueba la ubicación, los metadatos y la lectura.
 * - testPublicDiskIsRejected() evita escribir en un destino público.
 * - testInvalidUploads() rechaza cargas inválidas y límites excedidos.
 * - testUnsafePaths() impide introducir rutas arbitrarias.
 * - testCollision() comprueba que una clave existente quede intacta.
 * - testPolicyEligibility() exige una política disponible.
 * - testIntegrity() detecta cambios, truncamiento y ausencia.
 * - testReplacementAndDeletion() comprueba cambios de disco y copias obsoletas.
 * - testProtectedVersions() comprueba estados e historial de publicación.
 * - testAcceptancePreventsChanges() protege el historial.
 * - testDatabaseFailure() comprueba la compensación de una inserción fallida.
 * - testReplacementFailure() comprueba la reversión y la conservación del original.
 * - testStorageFailure() simula un fallo parcial de escritura.
 * - testFailedCompensation() conserva los dos errores de la operación.
 * - testCleanupFailure() distingue el fallo de limpieza tras confirmar.
 * - testConcurrentChange() simula la modificación durante la carga.
 * - testOuterTransaction() impide confirmar cambios dentro de otra transacción.
 * - failingDisk() prepara un doble del adaptador.
 * - rejects() captura únicamente la excepción esperada.
 */
final class DocumentTest extends PersistenceTestCase
{
    // PDF de una página vacía. Los saltos explícitos conservan los offsets de xref en Windows.
    private const PDF = "%PDF-1.4\n"
        . "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
        . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
        . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 72 72] >>\nendobj\n"
        . "xref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n"
        . "trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n184\n%%EOF\n";

    private Policy $policy;
    private CreateDraft $create;
    private ModifyDraft $modify;
    private PdfStorage $storage;
    private FilesystemAdapter $disk;

    /**
     * Usa discos exclusivos y resuelve las dependencias desde el contenedor.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = Storage::fake('documents');
        config(['policies.disk' => 'documents']);
        $this->policy = $this->createPolicy();
        $this->create = $this->app->make(CreateDraft::class);
        $this->modify = $this->app->make(ModifyDraft::class);
        $this->storage = $this->app->make(PdfStorage::class);
    }

    /**
     * Simula un cliente que anuncia un MIME y un tamaño no fiables.
     */
    private function upload(string $content = self::PDF): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('../../client.pdf', $content)
            ->mimeType('application/pdf')->size(1);
    }

    /**
     * Usa datos externos que nunca deben convertirse en segmentos de ruta.
     */
    private function draft(string $version = '1.0', string $locale = 'es'): PolicyVersion
    {
        return $this->create->execute($this->policy->id, '../title', $version, $locale, $this->upload());
    }

    /**
     * El cambio de configuración no altera la ubicación de una versión ya guardada.
     */
    public function testPrivateDraft(): void
    {
        config(['policies.directory' => 'private/legal/']);
        $draft = $this->draft('../rev', ' ES_MX ')->refresh();
        self::assertSame('es-mx', $draft->locale);
        self::assertSame(PolicyVersionStatus::Draft, $draft->status);
        self::assertNull($draft->published_at);
        self::assertSame('documents', $draft->disk);
        self::assertSame("private/legal/{$this->policy->id}/es-mx", dirname($draft->file_path));
        self::assertTrue(Str::isUuid(basename($draft->file_path, '.pdf')));
        // En Windows los bits POSIX no representan las ACL del archivo.
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertSame('private', $this->disk->getVisibility($draft->file_path));
        }
        self::assertSame(strlen(self::PDF), $draft->file_size);
        self::assertSame(hash('sha256', self::PDF), $draft->checksum);

        config(['policies.disk' => 'other', 'policies.directory' => 'new']);
        self::assertTrue($this->storage->exists($draft->id));
        self::assertTrue($this->storage->verify($draft->id));
        $stream = $this->storage->readStream($draft->id);
        try {
            self::assertSame(self::PDF, stream_get_contents($stream));
        } finally {
            fclose($stream);
        }
    }

    /**
     * El disco público no debe recibir ni siquiera una copia temporal.
     */
    public function testPublicDiskIsRejected(): void
    {
        $public = Storage::fake('open', ['visibility' => 'public']);
        config(['policies.disk' => 'open']);
        $this->rejects(RuntimeException::class, fn () => $this->draft());
        self::assertSame([], $public->allFiles());
        self::assertSame(0, PolicyVersion::count());
    }

    /**
     * Incluye contenido renombrado, estructura truncada y un exceso de tamaño real.
     */
    public function testInvalidUploads(): void
    {
        config(['policies.max_size_kb' => 1]);
        $uploads = [
            $this->upload(''),
            $this->upload('<html>renamed</html>'),
            $this->upload('%PDF-1.7 fake %%EOF'),
            $this->upload(substr(self::PDF, 0, -9)),
            $this->upload(str_replace('184', '109', self::PDF)),
            $this->upload(self::PDF . str_repeat(' ', 1024)),
            new UploadedFile('', 'file.pdf', 'application/pdf', UPLOAD_ERR_PARTIAL, true),
        ];
        foreach ($uploads as $file) {
            $this->rejects(InvalidArgumentException::class, fn () => $this->create->execute(
                $this->policy->id,
                'Terms',
                '1',
                'es',
                $file
            ));
        }
        self::assertSame(0, PolicyVersion::count());
        self::assertSame([], $this->disk->allFiles());
    }

    /**
     * Prueba el idioma, la raíz configurada y una ruta alterada en la base de datos.
     */
    public function testUnsafePaths(): void
    {
        foreach (['../es', 'es/en', 'es\\en', '', 'en%2f', 'es..', "es\0mx"] as $locale) {
            $this->rejects(InvalidArgumentException::class, fn () => $this->draft('1', $locale));
        }
        foreach (['../private', '/root', 'C:\\data', 'a/../b', '', 'a//b'] as $directory) {
            config(['policies.directory' => $directory]);
            $this->rejects(InvalidArgumentException::class, fn () => $this->draft());
        }

        self::assertSame([], $this->disk->allFiles());
        config(['policies.directory' => 'policies']);
        $draft = $this->draft();
        $draft->update(['file_path' => '../' . $draft->file_path]);
        $this->rejects(InvalidArgumentException::class, fn () => $this->storage->readStream($draft->id));
    }

    /**
     * Fuerza una colisión incluso cuando se emplean UUID.
     */
    public function testCollision(): void
    {
        Str::freezeUuids(function (): void {
            $draft = $this->draft();
            $this->disk->put($draft->file_path, 'occupied');
            $this->rejects(RuntimeException::class, fn () => $this->draft('2'));
            self::assertSame('occupied', $this->disk->get($draft->file_path));
            self::assertSame(1, PolicyVersion::count());
        });
    }

    /**
     * Rechaza políticas ausentes, inactivas o con borrado lógico.
     */
    public function testPolicyEligibility(): void
    {
        $this->rejects(ModelNotFoundException::class, fn () => $this->create->execute(
            9999,
            'Terms',
            '1',
            'es',
            $this->upload()
        ));
        $this->policy->update(['is_active' => false]);
        $this->rejects(ModelNotFoundException::class, fn () => $this->draft());
        $this->policy->update(['is_active' => true]);
        $this->policy->delete();
        $this->rejects(ModelNotFoundException::class, fn () => $this->draft());
        self::assertSame([], $this->disk->allFiles());
    }

    /**
     * Distingue la integridad de la mera presencia o coincidencia de tamaño.
     */
    public function testIntegrity(): void
    {
        $draft = $this->draft();
        foreach ([str_replace('1.4', '1.5', self::PDF), self::PDF . 'x', 'short'] as $content) {
            $this->disk->put($draft->file_path, $content);
            self::assertFalse($this->storage->verify($draft->id));
        }
        $this->disk->delete($draft->file_path);
        self::assertFalse($this->storage->exists($draft->id));
        self::assertFalse($this->storage->verify($draft->id));
        $this->rejects(RuntimeException::class, fn () => $this->storage->readStream($draft->id));
    }

    /**
     * Reemplaza con un UUID distinto y exige la versión más reciente para eliminar.
     */
    public function testReplacementAndDeletion(): void
    {
        $old = $this->draft();
        $newDisk = Storage::fake('other');
        config(['policies.disk' => 'other']);
        $content = str_replace('1.4', '1.5', self::PDF);
        $new = $this->modify->replace($old, $this->upload($content));
        self::assertSame($old->id, $new->id);
        self::assertNotSame($old->file_path, $new->file_path);
        self::assertSame('other', $new->refresh()->disk);
        self::assertSame(hash('sha256', $content), $new->checksum);
        self::assertTrue($this->storage->verify($new->id));
        $this->disk->assertMissing($old->file_path);
        $this->rejects(LogicException::class, fn () => $this->modify->delete($old));
        $this->rejects(LogicException::class, fn () => $this->modify->replace($old, $this->upload()));
        $this->modify->delete($new);
        $newDisk->assertMissing($new->file_path);
        self::assertSame(0, PolicyVersion::count());
    }

    /**
     * Nunca confía en el estado de la instancia recibida.
     */
    public function testProtectedVersions(): void
    {
        $draft = $this->draft();
        foreach (['published', 'archived', 'withdrawn', 'draft'] as $status) {
            PolicyVersion::whereKey($draft->id)->update([
                'status' => $status,
                'published_at' => $status === 'draft' ? now() : null,
            ]);
            $this->rejects(LogicException::class, fn () => $this->modify->replace($draft, $this->upload()));
            $this->rejects(LogicException::class, fn () => $this->modify->delete($draft));
        }
        self::assertSame([$draft->file_path], $this->disk->allFiles());
    }

    /**
     * Conserva el documento al que hace referencia cualquier entrada histórica.
     */
    public function testAcceptancePreventsChanges(): void
    {
        $draft = $this->draft();
        $draft->acceptances()->create([
            'acceptable_type' => 'subject',
            'acceptable_id' => '42',
            'action' => 'declined',
            'recorded_at' => now(),
        ]);
        $this->rejects(LogicException::class, fn () => $this->modify->delete($draft));
        $this->rejects(LogicException::class, fn () => $this->modify->replace($draft, $this->upload()));
        self::assertTrue($this->storage->verify($draft->id));
    }

    /**
     * La unicidad de la base de datos fuerza un fallo tras la escritura en disco.
     */
    public function testDatabaseFailure(): void
    {
        $draft = $this->draft();
        $this->assertIntegrityViolation(fn () => $this->draft());
        self::assertSame([$draft->file_path], $this->disk->allFiles());
        self::assertTrue($this->storage->verify($draft->id));
    }

    /**
     * Falla después del UPDATE para comprobar la reversión real de la transacción.
     */
    public function testReplacementFailure(): void
    {
        $draft = $this->draft();
        PolicyVersion::updated(function () use ($draft): void {
            $this->disk->assertExists($draft->file_path);
            throw new RuntimeException('Fallo posterior al cambio.');
        });

        $failure = $this->rejects(RuntimeException::class, fn () => $this->modify->replace($draft, $this->upload()));
        self::assertSame('Fallo posterior al cambio.', $failure->getMessage());
        self::assertSame($draft->file_path, $draft->fresh()->file_path);
        self::assertSame([$draft->file_path], $this->disk->allFiles());
    }

    /**
     * Una respuesta negativa no debe dejar filas ni una carga parcial.
     */
    public function testStorageFailure(): void
    {
        $disk = $this->failingDisk();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        $disk->shouldReceive('putFileAs')->once()
            ->with(Mockery::type('string'), Mockery::type(UploadedFile::class), Mockery::type('string'), ['visibility' => 'private'])
            ->andReturnFalse();
        $disk->shouldReceive('delete')->once()->andReturnTrue();
        $this->rejects(RuntimeException::class, fn () => $this->draft());
        self::assertSame(0, PolicyVersion::count());
    }

    /**
     * Un fallo al retirar una carga parcial no debe ocultar la causa original.
     */
    public function testFailedCompensation(): void
    {
        $disk = $this->failingDisk();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        $disk->shouldReceive('putFileAs')->once()->andThrow(new RuntimeException('Escritura interrumpida.'));
        $disk->shouldReceive('delete')->once()->andThrow(new RuntimeException('Limpieza interrumpida.'));
        $error = $this->rejects(DocumentCleanupException::class, fn () => $this->draft());
        self::assertSame('Escritura interrumpida.', $error->getPrevious()->getMessage());
        self::assertSame('Limpieza interrumpida.', $error->cleanupFailure->getMessage());
        self::assertSame(0, PolicyVersion::count());
    }

    /**
     * La limpieza puede fallar después de confirmar la nueva ubicación.
     */
    public function testCleanupFailure(): void
    {
        $draft = $this->draft();
        $disk = $this->failingDisk();
        $disk->shouldReceive('delete')->with($draft->file_path)->once()->andReturnFalse();
        $other = Storage::fake('other');
        config(['policies.disk' => 'other']);
        $error = $this->rejects(DocumentCleanupException::class, fn () => $this->modify->replace($draft, $this->upload()));
        self::assertSame($draft->file_path, $error->path);
        self::assertSame('other', $draft->fresh()->disk);
        $other->assertExists($draft->fresh()->file_path);
        $this->disk->assertExists($draft->file_path);
    }

    /**
     * Simula otra escritura entre la primera consulta y la adquisición del bloqueo.
     */
    public function testConcurrentChange(): void
    {
        $draft = $this->draft();
        $disk = $this->failingDisk();
        $disk->shouldReceive('exists')->once()->andReturnFalse();
        $disk->shouldReceive('putFileAs')->once()->andReturnUsing(function (...$arguments) use ($draft) {
            PolicyVersion::whereKey($draft->id)->update(['status' => 'published']);

            return $this->disk->putFileAs(...$arguments);
        });
        $disk->shouldReceive('readStream')->once()->andReturnUsing($this->disk->readStream(...));
        $disk->shouldReceive('delete')->once()->andReturnUsing($this->disk->delete(...));
        $this->rejects(LogicException::class, fn () => $this->modify->replace($draft, $this->upload()));
        self::assertSame(PolicyVersionStatus::Published, $draft->fresh()->status);
        self::assertSame([$draft->file_path], $this->disk->allFiles());
    }

    /**
     * Una reversión exterior no puede deshacer los efectos de una limpieza ya ejecutada.
     */
    public function testOuterTransaction(): void
    {
        $draft = $this->draft();
        DB::transaction(function () use ($draft): void {
            $this->rejects(LogicException::class, fn () => $this->draft('2'));
            $this->rejects(LogicException::class, fn () => $this->modify->replace($draft, $this->upload()));
            $this->rejects(LogicException::class, fn () => $this->modify->delete($draft));
        });
        self::assertSame([$draft->file_path], $this->disk->allFiles());
    }

    /**
     * Permite controlar el resultado de las llamadas de un adaptador remoto simulado.
     */
    private function failingDisk(): FilesystemAdapter
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        Storage::set('documents', $disk);

        return $disk;
    }

    /**
     * Falla si la operación termina normalmente o lanza una excepción de otra categoría.
     *
     * @template T of Throwable
     * @param class-string<T> $type
     * @return T
     */
    private function rejects(string $type, callable $operation): Throwable
    {
        try {
            $operation();
        } catch (Throwable $error) {
            self::assertInstanceOf($type, $error);

            return $error;
        }

        self::fail('Se esperaba una excepción de tipo ' . $type);
    }
}
