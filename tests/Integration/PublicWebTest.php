<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Tests\Integration;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\DTOs\DecisionContext;
use Ahinest\LaravelPolicies\Http\PdfDelivery;
use Ahinest\LaravelPolicies\Http\PolicyCode;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Tests\Fixtures\MinimalPdf;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Throwable;

/**
 * Comprueba las páginas y los bytes entregados por el núcleo HTTP de Laravel.
 *
 * - defineEnvironment(), setUp(), draft() y publish() aíslan el disco, la sesión y el reloj.
 * - testRoutes() comprueba nombres, verbos y middleware.
 * - testListing() mide las consultas, el filtro y la selección de idioma.
 * - testVisibility() excluye estados no públicos y conserva la selección temporal.
 * - testPresentation() comprueba traducciones, escape y privacidad.
 * - testSegments() rechaza rutas ambiguas sin perder códigos existentes.
 * - testPdf() verifica cabeceras, contenido y desactivación del visor.
 * - testUnavailableFiles() rechaza archivos ausentes o alterados y oculta los errores.
 * - testSnapshot() verifica el cierre del origen y la identidad de los bytes servidos.
 * - testBufferedDownload() comprueba que el búfer recibe bloques de tamaño limitado.
 * - testEffectiveChange() cambia la vigencia durante la lectura y antes del envío.
 * - testSecurityPdfDiagnostics() comprueba los fallos antes y después de enviar las cabeceras.
 * - remote() simula el acceso secuencial a un almacenamiento externo.
 */
final class PublicWebTest extends PersistenceTestCase
{
    private PoliciesContract $api;
    private Policy $policy;
    private FilesystemAdapter $disk;

    /**
     * Ejercita el grupo web real sin necesitar claves de la aplicación.
     */
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('session.driver', 'array');
        $app['config']->set('app.debug', false);
    }

    /**
     * Fija el instante de publicación y utiliza un disco exclusivo de prueba.
     */
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00 UTC'));
        $this->beforeApplicationDestroyed(static fn () => Carbon::setTestNow());
        $this->disk = Storage::fake('private-web');
        config(['policies.disk' => 'private-web']);
        $this->api = app(PoliciesContract::class);
        $this->policy = $this->createPolicy('terms');
    }

    /**
     * Utiliza el mismo contrato que una aplicación consumidora.
     */
    private function draft(string $title, string $locale = 'es', ?Policy $policy = null): PolicyVersion
    {
        $file = UploadedFile::fake()->createWithContent('private.pdf', MinimalPdf::CONTENT);

        return $this->api->createDraft(($policy ?? $this->policy)->id, $title, $title, $locale, $file);
    }

    /**
     * Separa entradas en vigor sucesivas por un segundo.
     */
    private function publish(string $title, string $locale = 'es', ?Policy $policy = null): PolicyVersion
    {
        Carbon::setTestNow(Carbon::now('UTC')->addSecond());

        return $this->api->publish($this->draft($title, $locale, $policy));
    }

    /**
     * El paquete solo expone rutas de lectura y las acciones se pueden serializar.
     */
    public function testRoutes(): void
    {
        foreach (['index' => '', 'show' => '/terms/es', 'pdf' => '/terms/es/pdf', 'download' => '/terms/es/download'] as $name => $uri) {
            $route = Route::getRoutes()->getByName('policies.' . $name);
            self::assertSame(['GET', 'HEAD'], $route->methods());
            self::assertSame(['web'], $route->middleware());
            $parameters = $name === 'index' ? [] : ['code' => 'terms', 'locale' => 'es'];
            self::assertSame('/policies' . $uri, route('policies.' . $name, $parameters, false));
            self::assertIsString($route->getAction('uses'));
        }
        $this->post('/policies')->assertStatus(405);
        $this->get('/policies')->assertOk()->assertSee('No current documents');
    }

    /**
     * El coste no aumenta con las políticas y no se sustituye el idioma solicitado.
     */
    public function testListing(): void
    {
        $this->publish('Castellano');
        DB::enableQueryLog();
        $this->get('/policies')->assertOk()->assertSee('Castellano');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->publish('English terms', 'en');
        $this->publish('Privacy notice', 'en', $this->createPolicy('privacy'));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/policies')->assertOk()->assertSee('Castellano')->assertSee('English terms')->assertSee('Privacy notice');
        DB::disableQueryLog();
        self::assertSame(2, $count);
        self::assertCount($count, DB::getQueryLog());

        $locales = [];
        PolicyVersion::retrieved(static function (PolicyVersion $version) use (&$locales): void {
            $locales[] = $version->locale;
        });
        $this->get('/policies?locale=EN')->assertOk()->assertSee('English terms')->assertDontSee('Castellano');
        self::assertSame(['en', 'en'], $locales);
        $this->get('/policies?locale=fr')->assertOk()->assertDontSee('English terms')->assertDontSee('Castellano');
        $this->get('/policies?locale[]=en')->assertNotFound();
        $this->get('/policies?locale=bad!')->assertNotFound();
        $this->get('/policies/terms/fr')->assertNotFound();
        $this->get('/policies/privacy/es/download')->assertNotFound();
    }

    /**
     * Una retirada tras la entrada en vigor no vuelve a publicar versiones previas.
     */
    public function testVisibility(): void
    {
        $this->draft('Draft only');
        $this->get('/policies/terms/es')->assertNotFound();
        $this->get('/policies/terms/es/pdf')->assertNotFound();
        $first = $this->publish('Old');
        $at = Carbon::now('UTC')->addDay();
        $future = $this->api->publish($this->draft('Upcoming'), $at);
        $this->get('/policies')->assertSee('Old')->assertDontSee('Upcoming')->assertDontSee('Draft only');
        $this->get('/policies/terms/es')->assertSee('Old')->assertDontSee('Upcoming');
        Carbon::setTestNow($at);
        $this->get('/policies')->assertDontSee('Old')->assertSee('Upcoming');
        $this->api->archive($first);
        $this->get('/policies/terms/es')->assertDontSee('Old')->assertSee('Upcoming');
        $this->api->withdrawVersion($future);
        $this->get('/policies')->assertDontSee('Upcoming')->assertDontSee('Old');
        $this->get('/policies/terms/es/download')->assertNotFound();
        $this->publish('Final version');
        $this->api->updatePolicy($this->policy, ['is_active' => false]);
        $this->get('/policies')->assertDontSee('Final version');
        $this->get('/policies/terms/es')->assertNotFound();
        $this->get('/policies/terms/es/pdf')->assertNotFound();
        $this->api->updatePolicy($this->policy, ['is_active' => true]);
        $this->api->deletePolicy($this->policy);
        $this->get('/policies')->assertDontSee('Final version');
        $this->get('/policies/terms/es')->assertNotFound();
        $this->get('/policies/terms/es/download')->assertNotFound();
    }

    /**
     * El tipo, título y versión pueden proceder de entradas ajenas a las plantillas.
     */
    public function testPresentation(): void
    {
        $this->api->updatePolicy($this->policy, ['name' => '<b>Terms</b>', 'description' => 'private-notes']);
        $version = $this->publish('<script>alert(1)</script>');
        $this->api->accept($this->policy, $version, new DecisionContext(metadata: ['secret-context']));
        $this->app->setLocale('es');
        foreach (['/policies', '/policies/terms/es'] as $path) {
            $response = $this->get($path)->assertOk()->assertSee('Vigente desde')->assertSee('2026-01-01 10:00:01 UTC')
                ->assertSee('<script>alert(1)</script>')->assertSee('<b>Terms</b>')->assertDontSee('<script>', false)
                ->assertDontSee('<b>Terms</b>', false)->assertDontSee('secret-context')->assertDontSee('private-notes')
                ->assertDontSee($version->file_path)->assertDontSee($version->disk)->assertDontSee($version->checksum);
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        }
        $this->get('/policies/terms/es')->assertSee('Descargar PDF')->assertSee('<iframe', false);
        $this->app->setLocale('en');
        $this->get('/policies/terms/es')->assertSee('Download PDF')->assertSee('Effective from');
    }

    /**
     * Distingue el código almacenado de su representación y comprueba la intercalación insensible.
     */
    public function testSegments(): void
    {
        $this->publish('Ordinary');
        foreach (['términos/uso #1', '..', '~7465726d73', 'a%2Fb'] as $code) {
            $policy = $this->createPolicy($code);
            $segment = PolicyCode::segment($code);
            self::assertSame($code, PolicyCode::decode($segment));
            $this->publish('Special', 'es', $policy);
            $this->get('/policies')->assertSee('/policies/' . $segment . '/es');
            $this->get('/policies/' . $segment . '/es')->assertOk()->assertSee('Special');
        }
        foreach (['TERMS/es', '..%2Fterms/es', 'terms%2Fes/pdf', 'terms%5C/es', 'terms/es%00', '~7465726d73/es',
            '~ff/es', '~1/es', 'terms/../../secret', 'terms/es/pdf/private.pdf'] as $path) {
            $this->get('/policies/' . $path)->assertNotFound();
        }
    }

    /**
     * El nombre de descarga excluye códigos, títulos, rutas y nombres de archivo originales.
     */
    public function testPdf(): void
    {
        $this->publish('Unsafe "name" / file');
        foreach (['pdf' => 'inline', 'download' => 'attachment'] as $path => $mode) {
            $response = $this->get('/policies/terms/es/' . $path)->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', $mode . '; filename="policy-es.pdf"')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Content-Length', (string) strlen(MinimalPdf::CONTENT));
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertTrue($response->headers->hasCacheControlDirective('private'));
            self::assertStringContainsString("default-src 'none'", $response->headers->get('Content-Security-Policy'));
            self::assertSame(MinimalPdf::CONTENT, $response->streamedContent());
        }
        $this->call('HEAD', '/policies/terms/es/pdf')->assertOk()->assertContent('');
        config(['policies.web.inline_pdf' => false]);
        $this->get('/policies/terms/es')->assertDontSee('<iframe', false)->assertSee('/policies/terms/es/download');
        $this->get('/policies/terms/es/pdf')->assertNotFound();
        self::assertSame(MinimalPdf::CONTENT, $this->get('/policies/terms/es/download')->assertOk()->streamedContent());
    }

    /**
     * Una huella incorrecta, un objeto ausente y una excepción interna dan el mismo resultado.
     */
    public function testUnavailableFiles(): void
    {
        $version = $this->publish('Terms');
        $this->disk->put($version->file_path, str_repeat('x', $version->file_size));
        $this->get('/policies/terms/es/pdf')->assertNotFound()->assertContent('');
        $this->disk->delete($version->file_path);
        $this->get('/policies/terms/es/download')->assertNotFound()->assertContent('');
        $this->remote()->shouldReceive('readStream')->once()->andThrow(new RuntimeException('secret/private.pdf'));
        $this->get('/policies/terms/es/pdf')->assertNotFound()->assertContent('');
    }

    /**
     * Amplía el espacio anterior a la tabla de referencias y ajusta su posición en el PDF.
     */
    public function testBufferedDownload(): void
    {
        $content = str_replace(
            ["\nxref\n", "startxref\n184\n"],
            ["\n" . str_repeat(" \n", 75000) . "xref\n", "startxref\n150184\n"],
            MinimalPdf::CONTENT
        );
        $file = UploadedFile::fake()->createWithContent('terms.pdf', $content);
        $this->api->publish($this->api->createDraft($this->policy->id, 'Terms', '1', 'es', $file));
        $response = $this->get('/policies/terms/es/download')->assertOk();

        $chunks = [];
        ob_start(static function (string $bytes) use (&$chunks): string {
            $chunks[] = $bytes;

            return '';
        }, 1);
        try {
            $response->sendContent();
        } finally {
            ob_end_clean();
        }

        self::assertSame($content, implode('', $chunks));
        self::assertLessThanOrEqual(65536, max(array_map('strlen', $chunks)));
    }

    /**
     * Ni el envío ni la validación vuelven a abrir el origen, incluso si cambia tras la lectura.
     */
    public function testSnapshot(): void
    {
        $version = $this->publish('Terms');
        $response = $this->get('/policies/terms/es/pdf')->assertOk();
        $this->disk->put($version->file_path, 'different');
        self::assertSame(MinimalPdf::CONTENT, $response->streamedContent());

        $valid = fopen('php://temp', 'w+b');
        fwrite($valid, MinimalPdf::CONTENT);
        rewind($valid);
        $long = fopen('php://temp', 'w+b');
        fwrite($long, MinimalPdf::CONTENT . 'extra');
        rewind($long);
        $this->remote()->shouldReceive('readStream')->twice()->andReturn($valid, $long);
        $response = $this->get('/policies/terms/es/download')->assertOk();
        self::assertFalse(is_resource($valid));
        self::assertSame(MinimalPdf::CONTENT, $response->streamedContent());
        $this->get('/policies/terms/es/download')->assertNotFound();
        self::assertFalse(is_resource($long));
    }

    /**
     * La preparación no puede sustituir el documento solicitado ni enviar bytes tras su retirada.
     */
    public function testEffectiveChange(): void
    {
        $version = $this->publish('First');
        $at = Carbon::now('UTC')->addHour();
        $next = $this->api->publish($this->draft('Second'), $at);
        $source = $this->disk->readStream($version->file_path);
        $this->remote()->shouldReceive('readStream')->once()->andReturnUsing(static function () use ($at, $source) {
            Carbon::setTestNow($at);

            return $source;
        });
        $this->get('/policies/terms/es/download')->assertNotFound();
        self::assertFalse(is_resource($source));
        Storage::set('private-web', $this->disk);
        $response = $this->get('/policies/terms/es/pdf')->assertOk();
        $this->api->withdrawVersion($next);
        self::assertSame('', $response->streamedContent());
    }

    /**
     * Una retirada normal no genera diagnósticos. Los errores internos nunca se insertan en el PDF.
     */
    public function testSecurityPdfDiagnostics(): void
    {
        $reports = [];
        app(ExceptionHandler::class)->reportable(static function (Throwable $failure) use (&$reports): bool {
            $reports[] = $failure;

            return false;
        });
        $this->get('/policies/terms/es/pdf')->assertNotFound();
        self::assertSame([], $reports);
        $version = $this->publish('Terms');
        $calls = 0;
        $response = app(PdfDelivery::class)->stream(Request::create('/'), static function () use ($version, &$calls) {
            return ++$calls === 3 ? throw new RuntimeException('private-secret') : $version;
        });
        ob_start();
        try {
            $response->sendContent();
            self::assertSame('', ob_get_contents());
        } finally {
            ob_end_clean();
        }

        $this->remote()->shouldReceive('readStream')->once()->andThrow(new RuntimeException('private-secret'));
        $this->get('/policies/terms/es/download')->assertNotFound()->assertContent('');
        self::assertCount(2, $reports);
        foreach ($reports as $report) {
            self::assertNull($report->getPrevious());
            self::assertStringNotContainsString('private-secret', $report->getMessage());
        }
    }

    /**
     * El doble del adaptador remoto solo debe recibir una apertura por solicitud.
     */
    private function remote(): FilesystemAdapter
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('getConfig')->andReturn(['driver' => 's3']);
        Storage::set('private-web', $disk);

        return $disk;
    }
}
