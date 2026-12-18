<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Controllers;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Http\Api\Requests\VersionRequest;
use Ahinest\LaravelPolicies\Http\Api\Resources\VersionResource;
use Ahinest\LaravelPolicies\Http\PdfDelivery;
use Ahinest\LaravelPolicies\Models\Policy;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\DocumentPath;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expone las operaciones autorizadas sobre versiones.
 *
 * - __construct() recibe el contrato, el normalizador y la entrega documental.
 * - index() pagina las versiones de una política.
 * - store() crea un borrador con su PDF.
 * - show() consulta el estado de una versión.
 * - replace() sustituye el documento del borrador.
 * - download() entrega la copia verificada.
 * - destroy() elimina un borrador.
 * - publish(), archive() y withdraw() delegan las transiciones.
 * - verify() comprueba el documento sin exponer su huella.
 * - version() resuelve una versión por identidad.
 */
final class AdminVersionController extends ApiController
{
    /**
     * El consumidor concede la capacidad correspondiente antes de cada acción.
     */
    public function __construct(
        private readonly PoliciesContract $policies,
        private readonly DocumentPath $paths,
        private readonly PdfDelivery $delivery
    ) {
    }

    /**
     * Incluye el historial de políticas borradas lógicamente.
     */
    public function index(VersionRequest $request, int $id): JsonResponse
    {
        $policy = Policy::onWriteConnection()->withTrashed()->findOrFail($id);
        $query = PolicyVersion::onWriteConnection()->where('policy_id', $policy->id)->orderByDesc('id');
        if ($request->has('locale')) {
            $query->where('locale', $this->paths->locale($request->validated('locale')));
        }
        if ($request->has('status')) {
            $query->where('status', $request->validated('status'));
        }

        return $this->page($request, $query, VersionResource::class);
    }

    /**
     * La acción calcula todos los atributos internos.
     */
    public function store(VersionRequest $request, int $id): JsonResponse
    {
        $fields = $request->validated();
        $draft = $this->policies->createDraft($id, $fields['title'], $fields['version'], $fields['locale'], $fields['file']);

        return $this->data(new VersionResource($draft), 201);
    }

    /**
     * Presenta únicamente los campos administrativos admitidos.
     */
    public function show(VersionRequest $request, int $id): JsonResponse
    {
        return $this->data(new VersionResource($this->version($id)));
    }

    /**
     * El reemplazo conserva la identidad del borrador.
     */
    public function replace(VersionRequest $request, int $id): JsonResponse
    {
        return $this->data(new VersionResource($this->policies->replaceDraft($this->version($id), $request->validated('file'))));
    }

    /**
     * No exige vigencia pública. Vuelve a resolver la misma versión para detectar cambios.
     */
    public function download(VersionRequest $request, int $id): Response|StreamedResponse
    {
        return $this->delivery->stream($request, fn () => PolicyVersion::onWriteConnection()->find($id));
    }

    /**
     * Una advertencia de limpieza posterior se comunica por separado.
     */
    public function destroy(VersionRequest $request, int $id): Response
    {
        $this->policies->deleteDraft($this->version($id));

        return new Response('', 204);
    }

    /**
     * Sin fecha explícita el dominio determina el instante efectivo.
     */
    public function publish(VersionRequest $request, int $id): JsonResponse
    {
        $effective = $request->validated('effective_at');
        $version = $this->policies->publish($this->version($id), $effective === null ? null : new DateTimeImmutable($effective));

        return $this->data(new VersionResource($version));
    }

    /**
     * Solicita el archivo de la publicación.
     */
    public function archive(VersionRequest $request, int $id): JsonResponse
    {
        return $this->data(new VersionResource($this->policies->archive($this->version($id))));
    }

    /**
     * Solicita la retirada de la publicación.
     */
    public function withdraw(VersionRequest $request, int $id): JsonResponse
    {
        return $this->data(new VersionResource($this->policies->withdrawVersion($this->version($id))));
    }

    /**
     * Distingue la ausencia de la versión de una comprobación negativa.
     */
    public function verify(VersionRequest $request, int $id): JsonResponse
    {
        return $this->data(['valid' => $this->policies->verifyDocument($this->version($id)->id)]);
    }

    /**
     * Lee desde la conexión de escritura antes de delegar.
     */
    private function version(int $id): PolicyVersion
    {
        return PolicyVersion::onWriteConnection()->findOrFail($id);
    }
}
