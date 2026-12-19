<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Events\PolicyCreated;
use Ahinest\LaravelPolicies\Events\PolicyVersionDeleted;
use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Http\Api\Middleware\ApiResponse;
use Ahinest\LaravelPolicies\Http\PolicyCode;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyAcceptance;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Tests\Fixtures\ApiUser;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Ejercita la API completa a través del núcleo HTTP sin middleware de autenticación adicional.
 *
 * - defineEnvironment() y setUp() aíslan rutas, usuarios, reloj y disco.
 * - file(), publish() y authorizeAdmin() preparan los datos de las solicitudes.
 * - testRoutes() exige sujeto persistido y Gate explícito en cada ruta privada.
 * - testAbilities() comprueba cada operación ante capacidades denegadas.
 * - testCatalog() comprueba filtros, privacidad y vigencia exacta del PDF.
 * - testPolicies() verifica el ciclo de una política.
 * - testVersions() verifica cargas, descarga administrativa y transiciones.
 * - testPersonal() separa historiales, limita consultas y comprueba la idempotencia.
 * - testValidation() impide suplantaciones y datos de auditoría arbitrarios.
 * - testFailures() distingue fallos de lectura y escrituras confirmadas.
 * - testSecurityPrivateVersions() y testSecurityPreviousPublication() separan ausencia y conflicto.
 * - testSecurityHttpHeaders() y testSecurityThrottle() preservan desafíos y límites.
 * - testSecurityDirectError() rechaza las cabeceras improcedentes o mal formadas.
 * - testSecurityReports() comprueba la ausencia de duplicados.
 * - testSecurityConfirmedWrite() y testSecurityCleanup() protegen la confirmación y sus diagnósticos.
 */
final class ApiTest extends PersistenceTestCase
{
    private PoliciesContract $api;
    private ApiUser $user;
    private string $disk;

    private const ROOT = '/api/policies';
    private const ADMIN = self::ROOT . '/admin';
    private const ME = self::ROOT . '/me';
    private const MULTIPART = ['Content-Type' => 'multipart/form-data'];
    private const ABILITIES = [
        'view' => ['policies.index', 'policies.show'],
        'create' => ['policies.store'],
        'update' => ['policies.update'],
        'delete' => ['policies.destroy', 'policies.restore'],
        'versions.view' => ['versions.index', 'versions.show', 'versions.download', 'versions.verify'],
        'versions.manage' => ['versions.store', 'versions.replace', 'versions.destroy'],
        'versions.publish' => ['versions.publish', 'versions.archive', 'versions.withdraw'],
    ];

    /**
     * Una configuración vacía de middleware conserva las garantías del paquete.
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('policies.api.enabled', true);
        foreach (['admin', 'acceptances', 'public'] as $group) {
            $app['config']->set('policies.api.' . $group, ['enabled' => true, 'middleware' => []]);
        }
    }

    /**
     * Prueba una identidad textual con un alias de la aplicación.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00 UTC'));
        $map = Relation::morphMap();
        Relation::morphMap(['member' => ApiUser::class], false);
        Schema::create('api_users', static fn ($table) => $table->string('id', 64)->primary());
        $this->beforeApplicationDestroyed(static function () use ($map): void {
            Schema::drop('api_users');
            Carbon::setTestNow();
            Relation::morphMap($map, false);
        });
        $this->disk = 'api-' . DB::connection()->getDriverName();
        Storage::fake($this->disk);
        config(['policies.disk' => $this->disk]);
        $this->api = app(PoliciesContract::class);
        $this->user = ApiUser::create(['id' => '550e8400-e29b-41d4-a716-446655440000']);
    }

    /**
     * Usa bytes PDF conocidos, independientes del nombre de archivo.
     */
    private function file(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('secret.pdf', MinimalPdf::CONTENT);
    }

    /**
     * Avanza un segundo para distinguir las publicaciones.
     */
    private function publish(Policy $policy, string $number = '1'): PolicyVersion
    {
        Carbon::setTestNow(Carbon::now('UTC')->addSecond());

        return $this->api->publish($this->api->createDraft($policy->id, 'Legal', $number, 'es', $this->file()));
    }

    /**
     * Las capacidades solo existen dentro de cada aplicación de prueba.
     */
    private function authorizeAdmin(): void
    {
        $this->actingAs($this->user);
        foreach (array_keys(self::ABILITIES) as $ability) {
            Gate::define('policies.' . $ability, fn (ApiUser $user, Request $request) => $user->is($this->user)
                && $request->routeIs('policies.api.admin.*'));
        }
    }

    /**
     * La comprobación precede a la validación y al acceso a cualquier entidad.
     */
    public function testRoutes(): void
    {
        $names = [];
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with((string) $route->getName(), 'policies.api.')) {
                continue;
            }
            $names[] = $route->getName();
            self::assertIsString($route->getAction('uses'));
            if (str_starts_with($route->getName(), 'policies.api.admin.') || str_starts_with($route->getName(), 'policies.api.me.')) {
                $this->call($route->methods()[0], str_replace('{id}', '1', $route->uri()))->assertUnauthorized()
                    ->assertJsonPath('error.code', 'unauthenticated');
            }
        }
        self::assertCount(26, array_unique($names));
        $this->actingAs(new ApiUser(['id' => 'missing']))->getJson(self::ME . '/history')->assertUnauthorized();
        $this->actingAs($this->user);
        Gate::before(static fn () => true);
        $this->getJson(self::ADMIN . '/policies')->assertForbidden();
        $this->user->newQuery()->whereKey($this->user->id)->delete();
        $this->getJson(self::ADMIN . '/policies')->assertUnauthorized();
    }

    /**
     * Cada ruta debe comprobar exactamente la capacidad prevista.
     */
    public function testAbilities(): void
    {
        $this->actingAs($this->user);
        foreach (self::ABILITIES as $ability => $routes) {
            $called = [];
            Gate::define('policies.' . $ability, static function (ApiUser $user, Request $request) use (&$called): bool {
                $called[] = $request->route()->getName();

                return false;
            });
            foreach ($routes as $suffix) {
                $name = 'policies.api.admin.' . $suffix;
                $route = Route::getRoutes()->getByName($name);
                $this->call($route->methods()[0], str_replace('{id}', '1', $route->uri()))->assertForbidden()
                    ->assertJsonPath('error.code', 'forbidden');
                self::assertSame($name, array_pop($called));
            }
        }
    }

    /**
     * La descarga de una versión sustituida nunca entrega la sucesora.
     */
    public function testCatalog(): void
    {
        $policy = $this->createPolicy('terms/á');
        $version = $this->publish($policy);
        $this->api->createDraft($policy->id, 'Draft', '2', 'es', $this->file());
        $url = self::ROOT . '/versions/' . $version->id;
        $show = self::ROOT . '/' . PolicyCode::segment($policy->code) . '/es';
        $item = $this->getJson($show)->assertOk()->json('data');
        self::assertSame(['id', 'code', 'title', 'locale', 'version', 'effective_at', 'links'], array_keys($item));
        self::assertSame($version->id, $item['id']);
        self::assertSame($policy->code, $item['code']);
        self::assertStringEndsWith($url . '/download', $item['links']['download']);
        $this->getJson(self::ROOT . '?locale=ES')->assertExactJson(['data' => [$item]]);
        $this->getJson(self::ROOT . '?locale=en')->assertExactJson(['data' => []]);
        $this->getJson(self::ROOT . '?locale=invalid')->assertUnprocessable();
        $pdf = $this->get($url . '/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Disposition', 'inline; filename="policy-es.pdf"');
        self::assertSame(MinimalPdf::CONTENT, $pdf->streamedContent());
        config(['policies.web.inline_pdf' => false]);
        $this->getJson($show)->assertJsonPath('data.links.pdf', null);
        $this->get($url . '/pdf')->assertNotFound();
        DB::flushQueryLog();
        DB::enableQueryLog();
        self::assertSame(MinimalPdf::CONTENT, $this->get($url . '/download')->assertOk()->streamedContent());
        DB::disableQueryLog();
        // Tres comprobaciones de vigencia por ID y una apertura del documento.
        self::assertCount(10, DB::getQueryLog());
        $pending = $this->get($url . '/download')->assertOk();
        $this->publish($policy, '3');
        self::assertSame('', $pending->streamedContent());
        $this->get($url . '/download')->assertNotFound();
        $this->api->deletePolicy($policy);
        $this->getJson($show)->assertNotFound();
        $this->getJson(self::ROOT)->assertExactJson(['data' => []]);
    }

    /**
     * El código se conserva incluso tras el borrado lógico.
     */
    public function testPolicies(): void
    {
        $this->authorizeAdmin();
        $url = self::ADMIN . '/policies';
        $fields = ['code' => 'privacy', 'name' => 'Privacy'];
        $this->postJson($url, $fields + ['deleted_at' => null])->assertUnprocessable();
        $this->post($url, $fields)->assertUnprocessable();
        $id = $this->postJson($url, $fields)->assertCreated()->json('data.id');
        $this->getJson("$url/$id")->assertOk()->assertJsonPath('data.code', 'privacy');
        $this->patchJson("$url/$id", ['code' => 'new'])->assertUnprocessable();
        $this->patchJson("$url/$id", ['name' => 'Updated', 'is_active' => false])->assertOk()->assertJsonPath('data.name', 'Updated');
        $this->createPolicy('other');
        $this->getJson($url . '?is_active=0&code=privacy')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->getJson($url . '?per_page=1&page=2')->assertJsonPath('meta.total', 2)->assertJsonCount(1, 'data');
        $this->getJson($url . '?per_page=101')->assertUnprocessable();
        $this->delete("$url/$id")->assertNoContent();
        $this->getJson($url)->assertJsonPath('meta.total', 1);
        $this->getJson($url . '?with_trashed=1')->assertJsonPath('meta.total', 2);
        $this->postJson($url, $fields)->assertUnprocessable();
        $this->patchJson("$url/$id", ['name' => 'Change'])->assertStatus(409);
        $this->post("$url/$id/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
        $this->getJson($url . '/9999999999999999999')->assertNotFound();
        $this->getJson($url . '/999999')->assertNotFound();
    }

    /**
     * Solo el flujo autorizado admite documentos aún no publicados.
     */
    public function testVersions(): void
    {
        $this->authorizeAdmin();
        $policy = $this->createPolicy();
        $url = self::ADMIN . "/policies/{$policy->id}/versions";
        $fields = ['title' => 'Terms', 'version' => '1', 'locale' => 'es'];
        $this->postJson($url, $fields + ['file' => 'fake'])->assertUnprocessable();
        $this->post($url, $fields + ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'invalid')], self::MULTIPART)
            ->assertUnprocessable();
        foreach (['status', 'checksum', 'disk', 'file_path', 'published_at'] as $field) {
            $this->post($url, $fields + ['file' => $this->file(), $field => 'forged'], self::MULTIPART)->assertUnprocessable();
        }
        $version = $this->post($url, $fields + ['file' => $this->file()], self::MULTIPART)->assertCreated()->json('data');
        self::assertSame(['id', 'policy_id', 'title', 'version', 'locale', 'status', 'published_at', 'effective_at', 'ended_at'], array_keys($version));
        $id = $version['id'];
        $admin = self::ADMIN . "/versions/$id";
        $this->getJson($admin)->assertJsonPath('data.status', 'draft');
        $this->getJson($url . '?status=draft&locale=ES&per_page=1')->assertJsonPath('meta.total', 1);
        $this->getJson($url . '?status=other')->assertUnprocessable();
        $this->getJson(self::ROOT . "/versions/$id/download")->assertNotFound();
        $this->getJson(self::ME . "/versions/$id")->assertNotFound();
        self::assertSame(MinimalPdf::CONTENT, $this->get("$admin/download")->assertOk()->streamedContent());
        $path = PolicyVersion::findOrFail($id)->file_path;
        $this->post("$admin/document", ['file' => $this->file()], self::MULTIPART)->assertOk();
        Storage::disk($this->disk)->assertMissing($path);
        $this->getJson("$admin/verify")->assertExactJson(['data' => ['valid' => true]]);
        $this->postJson("$admin/publish", ['effective_at' => 'tomorrow'])->assertUnprocessable();
        $this->postJson("$admin/publish", ['effective_at' => '2026-03-01T10:00:00Z'])->assertOk()->assertJsonPath('data.status', 'published');
        $this->getJson(self::ROOT)->assertExactJson(['data' => []]);
        $this->post("$admin/publish")->assertStatus(409);
        $this->post("$admin/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->delete($admin)->assertStatus(409);
        $second = $this->post($url, ['version' => '2', 'file' => $this->file()] + $fields, self::MULTIPART)->assertCreated()->json('data.id');
        $this->post(self::ADMIN . "/versions/$second/publish")->assertOk();
        $this->post(self::ADMIN . "/versions/$second/archive")->assertStatus(409);
        $this->post(self::ADMIN . "/versions/$second/withdraw")->assertOk()->assertJsonPath('data.status', 'withdrawn');
        $draft = $this->api->createDraft($policy->id, 'Draft', '3', 'es', $this->file());
        $this->delete(self::ADMIN . "/versions/{$draft->id}")->assertNoContent();
        Storage::disk($this->disk)->assertMissing($draft->file_path);
    }

    /**
     * El historial se pagina en SQL y no depende del número de decisiones por página.
     */
    public function testPersonal(): void
    {
        $this->actingAs($this->user);
        $policy = $this->api->createPolicy(['name' => 'Legal', 'code' => 'terms', 'requires_acceptance' => true]);
        $version = $this->publish($policy);
        $url = self::ME . "/versions/{$version->id}";
        $this->getJson(self::ME . '/pending?locale=es')->assertJsonPath('data.0.id', $version->id);
        $this->getJson($url)->assertExactJson(['data' => null]);
        $this->post("$url/withdraw")->assertStatus(409);
        $this->postJson("$url/accept", ['metadata' => ['source' => 'spa']])->assertOk()->assertJsonPath('data.action', 'accepted');
        $this->getJson(self::ME . '/pending?locale=es')->assertExactJson(['data' => []]);
        $first = PolicyAcceptance::firstOrFail();
        self::assertSame('member', $first->acceptable_type);
        self::assertSame($this->user->id, $first->acceptable_id);
        self::assertNull($first->ip_address);
        self::assertNull($first->user_agent);
        self::assertSame(['source' => 'spa'], $first->metadata);
        $this->post("$url/accept")->assertJsonPath('data.id', $first->id);
        config(['policies.record_ip' => true, 'policies.record_user_agent' => true]);
        $this->post("$url/decline", [], ['User-Agent' => 'Test SPA'])->assertJsonPath('data.action', 'declined');
        $last = PolicyAcceptance::orderByDesc('id')->firstOrFail();
        self::assertSame('Test SPA', $last->user_agent);
        self::assertSame('127.0.0.1', $last->ip_address);
        $this->post("$url/decline")->assertJsonPath('data.id', $last->id);
        $this->post("$url/accept")->assertOk();
        $this->publish($policy, '2');
        foreach (['accept', 'decline'] as $action) {
            $this->post("$url/$action")->assertStatus(409)->assertJsonPath('error.code', 'conflict');
        }
        $this->getJson($url)->assertJsonPath('data.action', 'accepted');
        $withdrawn = $this->post("$url/withdraw")->assertJsonPath('data.action', 'withdrawn')->json('data.id');
        $this->post("$url/withdraw")->assertJsonPath('data.id', $withdrawn);
        $history = self::ME . '/history';
        foreach ([1, 100] as $limit) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->getJson($history . '?per_page=' . $limit)->assertJsonPath('meta.total', 4)
                ->assertJsonCount(min(4, $limit), 'data')->assertJsonPath('data.0.id', $withdrawn);
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            self::assertCount(4, $queries);
            self::assertStringContainsString('limit ' . $limit, strtolower($queries[3]['query']));
            self::assertSame(['id', 'version_id', 'action', 'recorded_at'], array_keys($response->json('data.0')));
        }
        $this->getJson("$history?policy_id={$policy->id}&version_id={$version->id}&action=accepted&page=2&per_page=1")
            ->assertJsonPath('data.0.id', $first->id)->assertJsonPath('meta.total', 2);
        $other = ApiUser::create(['id' => '01H8S3WJ04S8C3CJCYJBFNKM4R']);
        $this->actingAs($other)->getJson($history)->assertJsonPath('meta.total', 0);
        $this->getJson($url)->assertNotFound();
        $this->post("$url/withdraw")->assertStatus(409);
    }

    /**
     * Rechaza JSON inválido, campos reservados y metadatos fuera de los límites.
     */
    public function testValidation(): void
    {
        $this->actingAs($this->user);
        $version = $this->publish($this->createPolicy());
        $url = self::ME . "/versions/{$version->id}/accept";
        foreach (['acceptable_type', 'acceptable_id', 'user_id', 'recorded_at', 'ip_address', 'user_agent'] as $field) {
            $this->postJson($url, [$field => null])->assertUnprocessable()->assertJsonPath('error.code', 'invalid_input');
            $this->postJson($url, ['metadata' => ['nested' => [$field => 'fake']]])->assertUnprocessable();
            $this->getJson(self::ME . "/history?$field=x")->assertUnprocessable();
        }
        $this->post("$url?user_id=1")->assertUnprocessable();
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"user_id":')->assertUnprocessable();
        $this->postJson($url, ['metadata' => ['value' => str_repeat('a', 8192)]])->assertUnprocessable();
        $this->getJson(self::ME . '/history?action=unknown')->assertUnprocessable();
        $this->getJson(self::ME . '/pending')->assertUnprocessable();
        self::assertSame(0, PolicyAcceptance::count());
    }

    /**
     * Las cuatro operaciones personales ocultan identidades que nunca llegaron a ser públicas.
     */
    public function testSecurityPrivateVersions(): void
    {
        $this->actingAs($this->user);
        $policy = $this->createPolicy();
        $draft = $this->api->createDraft($policy->id, 'Draft', '1', 'es', $this->file());
        $future = $this->api->publish(
            $this->api->createDraft($policy->id, 'Scheduled', '2', 'es', $this->file()),
            Carbon::now('UTC')->addHour()
        );
        $base = self::ME . '/versions/';
        $missing = $this->getJson($base . '99999')->assertNotFound()->getContent();
        foreach ([99999, $draft->id, $future->id] as $id) {
            $this->getJson($base . $id)->assertNotFound()->assertContent($missing);
            foreach (['accept', 'decline', 'withdraw'] as $action) {
                $this->post($base . "$id/$action")->assertNotFound()->assertContent($missing);
            }
        }

        $this->api->withdrawVersion($future);
        Carbon::setTestNow(Carbon::now('UTC')->addHours(2));
        $this->post($base . $future->id . '/accept')->assertNotFound()->assertContent($missing);
        self::assertSame(0, PolicyAcceptance::count());
    }

    /**
     * Una publicación sustituida conserva el conflicto incluso sin decisión del solicitante.
     */
    public function testSecurityPreviousPublication(): void
    {
        $policy = $this->createPolicy();
        $first = $this->publish($policy);
        $other = ApiUser::create(['id' => 'other']);
        $this->api->accept($other, $first);
        $this->publish($policy, '2');
        $url = self::ME . "/versions/{$first->id}";
        $this->actingAs($this->user)->getJson($url)->assertNotFound();
        foreach (['accept', 'decline', 'withdraw'] as $action) {
            $this->post("$url/$action")->assertStatus(409)->assertJsonPath('error.code', 'conflict');
        }
        $this->actingAs($other)->getJson($url)->assertJsonPath('data.action', 'accepted');
        $id = $this->post("$url/withdraw")->assertOk()->json('data.id');
        $this->post("$url/withdraw")->assertOk()->assertJsonPath('data.id', $id);
        self::assertSame(2, PolicyAcceptance::count());
    }

    /**
     * Mantiene los desafíos y límites de middleware sin copiar cabeceras internas o de contenido.
     */
    public function testSecurityHttpHeaders(): void
    {
        $headers = [
            'WWW-Authenticate' => 'Bearer realm="policies"',
            'Content-Type' => 'text/html',
            'Cache-Control' => 'public, max-age=3600',
            'X-Internal' => 'private-secret',
            'Set-Cookie' => 'internal=secret',
        ];
        Route::middleware(ApiResponse::class)->get('/challenge', static fn () => throw new HttpException(401, 'private-secret', null, $headers));
        $response = $this->get('/challenge')->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated')
            ->assertHeader('WWW-Authenticate', $headers['WWW-Authenticate'])->assertHeader('Content-Type', 'application/json')
            ->assertHeaderMissing('X-Internal')->assertHeaderMissing('Set-Cookie')->assertDontSee('private-secret');
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    /**
     * Conserva los límites añadidos por el emisor y por el manejador HTTP.
     */
    public function testSecurityThrottle(): void
    {
        Route::middleware(ApiResponse::class)->get('/limited', static function () {
            $error = new HttpException(429, 'private-secret', null, ['Retry-After' => '30', 'X-RateLimit-Limit' => '60']);

            return response()->json([], 429, ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => '1234567890'])
                ->withException($error);
        });
        $this->get('/limited')->assertStatus(429)->assertJsonPath('error.code', 'rate_limited')
            ->assertHeader('Retry-After', '30')->assertHeader('X-RateLimit-Limit', '60')
            ->assertHeader('X-RateLimit-Remaining', '0')->assertHeader('X-RateLimit-Reset', '1234567890')
            ->assertDontSee('private-secret');
    }

    /**
     * Una excepción directa no puede imponer cookies, contenido, caché ni valores con saltos de línea.
     */
    public function testSecurityDirectError(): void
    {
        $error = new HttpException(429, 'private-secret', null, [
            'retry-after' => 60,
            'RateLimit-Remaining' => '0',
            'X-RateLimit-Limit' => "60\r\nunexpected",
            'Cache-Control' => 'public',
            'Content-Type' => 'text/html',
            'Set-Cookie' => 'private=secret',
            'WWW-Authenticate' => 'unrelated',
        ]);
        $response = ApiErrors::from($error);
        self::assertSame('60', $response->headers->get('Retry-After'));
        self::assertSame('0', $response->headers->get('RateLimit-Remaining'));
        self::assertSame('application/json', $response->headers->get('Content-Type'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        foreach (['WWW-Authenticate', 'X-RateLimit-Limit', 'Set-Cookie'] as $name) {
            self::assertFalse($response->headers->has($name));
        }
    }

    /**
     * Cuenta los diagnósticos del manejador de Laravel y descarta errores de cliente.
     */
    public function testSecurityReports(): void
    {
        $reports = [];
        app(ExceptionHandler::class)->reportable(static function (Throwable $failure) use (&$reports): bool {
            $reports[] = $failure;

            return false;
        });
        $this->actingAs($this->user);
        $this->getJson(self::ME . '/history?page=0')->assertUnprocessable();
        $this->post(self::ME . '/versions/9999/accept')->assertNotFound();
        $version = $this->publish($this->createPolicy());
        $this->post(self::ME . "/versions/{$version->id}/withdraw")->assertStatus(409);
        self::assertSame([], $reports);

        Route::middleware(ApiResponse::class)->get('/reported', static fn () => throw new RuntimeException('already reported'));
        $this->getJson('/reported')->assertStatus(503)->assertDontSee('already reported');
        self::assertCount(1, $reports);

        $url = self::ROOT . "/versions/{$version->id}/download";
        Storage::disk($this->disk)->delete($version->file_path);
        $this->get($url)->assertStatus(503)->assertDontSee($version->file_path)->assertDontSee('exception');
        self::assertCount(2, $reports);
        self::assertNull($reports[1]->getPrevious());
        self::assertStringNotContainsString($version->file_path, $reports[1]->getMessage());

        $response = ApiErrors::from(new \Error('private-secret'));
        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('private-secret', $response->getContent());
        self::assertCount(3, $reports);
        self::assertNull($reports[2]->getPrevious());
        self::assertStringNotContainsString('private-secret', $reports[2]->getMessage());
    }

    /**
     * La caída del diagnóstico no invalida una escritura confirmada ni provoca reintentos.
     */
    public function testSecurityConfirmedWrite(): void
    {
        $this->authorizeAdmin();
        $reports = [];
        app(ExceptionHandler::class)->reportable(static function (Throwable $failure) use (&$reports): void {
            $reports[] = $failure;

            throw new RuntimeException('reporter unavailable');
        });
        Event::listen(PolicyCreated::class, static fn () => throw new RuntimeException('private-secret'));
        $this->postJson(self::ADMIN . '/policies', ['name' => 'Private', 'code' => 'private-code'])
            ->assertOk()->assertJsonPath('committed', true)->assertJsonPath('retryable', false)
            ->assertJsonPath('warnings.0.code', 'event_failed')->assertDontSee('private-secret')->assertDontSee('reporter unavailable');
        self::assertSame(1, Policy::count());
        self::assertCount(1, $reports);
        self::assertStringContainsString('event_failed', $reports[0]->getMessage());
        self::assertStringNotContainsString('private', $reports[0]->getMessage());
        self::assertNull($reports[0]->getPrevious());
    }

    /**
     * Una limpieza fallida junto a la notificación produce un diagnóstico con ambas causas.
     */
    public function testSecurityCleanup(): void
    {
        $this->authorizeAdmin();
        $reports = [];
        app(ExceptionHandler::class)->reportable(static function (Throwable $failure) use (&$reports): bool {
            $reports[] = $failure->getMessage();

            return false;
        });
        $draft = $this->api->createDraft($this->createPolicy()->id, 'Private', '1', 'es', $this->file());
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        $disk->shouldReceive('delete')->once()->andReturnFalse();
        Storage::set($this->disk, $disk);
        Event::listen(PolicyVersionDeleted::class, static fn () => throw new RuntimeException('private-secret'));
        $this->delete(self::ADMIN . "/versions/{$draft->id}")->assertOk()
            ->assertJsonPath('committed', true)->assertJsonPath('retryable', false)->assertJsonCount(2, 'warnings');
        self::assertCount(1, $reports);
        self::assertStringContainsString('event_failed', $reports[0]);
        self::assertStringContainsString('cleanup_failed', $reports[0]);
        self::assertStringNotContainsString($draft->file_path, $reports[0]);
        self::assertStringNotContainsString('private-secret', $reports[0]);
    }

    /**
     * Ni las advertencias ni los errores exponen ubicaciones o mensajes de excepciones.
     */
    public function testFailures(): void
    {
        $this->authorizeAdmin();
        $policy = $this->createPolicy();
        $version = $this->publish($policy);
        Storage::disk($this->disk)->put($version->file_path, 'altered');
        $this->getJson(self::ADMIN . "/versions/{$version->id}/verify")->assertExactJson(['data' => ['valid' => false]]);
        foreach ([self::ROOT, self::ADMIN] as $base) {
            $this->get("$base/versions/{$version->id}/download")->assertStatus(503)
                ->assertJsonPath('error.code', 'unavailable')->assertDontSee($version->file_path)->assertDontSee('exception');
        }
        app()->setLocale('es');
        Event::listen(PolicyCreated::class, static fn () => throw new RuntimeException('private-secret'));
        $this->postJson(self::ADMIN . '/policies', ['name' => 'Test', 'code' => 'test'])->assertOk()
            ->assertJsonPath('committed', true)->assertJsonPath('retryable', false)->assertJsonPath('warnings.0.code', 'event_failed')
            ->assertSee('Escritura confirmada')->assertDontSee('private-secret');
        self::assertSame(1, Policy::where('code', 'test')->count());

        $draft = $this->api->createDraft($policy->id, 'Draft', '2', 'es', $this->file());
        $other = $this->api->createDraft($policy->id, 'Draft', '3', 'es', $this->file());
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        $disk->shouldReceive('delete')->twice()->andReturnFalse();
        Storage::set($this->disk, $disk);
        $this->delete(self::ADMIN . "/versions/{$draft->id}")->assertOk()->assertJsonPath('committed', true)
            ->assertJsonPath('retryable', false)->assertJsonPath('warnings.0.code', 'cleanup_failed')->assertDontSee($this->disk);
        Event::listen(PolicyVersionDeleted::class, static fn () => throw new RuntimeException('private-secret'));
        $this->delete(self::ADMIN . "/versions/{$other->id}")->assertOk()->assertJsonPath('committed', true)
            ->assertJsonPath('warnings.0.code', 'event_failed')->assertJsonPath('warnings.1.code', 'cleanup_failed')
            ->assertDontSee('private-secret');
        self::assertSame(1, PolicyVersion::count());
    }
}
