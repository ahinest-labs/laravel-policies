<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Controllers;

use Ahinest\LaravelPolicies\Contracts\PoliciesContract;
use Ahinest\LaravelPolicies\Enums\PolicyAcceptanceAction;
use Ahinest\LaravelPolicies\Enums\PolicyVersionStatus;
use Ahinest\LaravelPolicies\Http\Api\ApiErrors;
use Ahinest\LaravelPolicies\Http\Api\Requests\DecisionRequest;
use Ahinest\LaravelPolicies\Http\Api\Resources\DecisionResource;
use Ahinest\LaravelPolicies\Http\Api\Resources\PublicVersionResource;
use Ahinest\LaravelPolicies\Http\PublicVersions;
use Ahinest\LaravelPolicies\Models\PolicyVersion;
use Ahinest\LaravelPolicies\Services\AcceptanceQueries;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Gestiona exclusivamente las decisiones del sujeto autenticado.
 *
 * - __construct() recibe el contrato y las consultas de lectura.
 * - pending() enumera los requisitos pendientes por idioma.
 * - history() pagina el historial propio.
 * - show() consulta la última decisión sobre una versión.
 * - accept() y decline() envían la versión presentada a la acción de dominio.
 * - withdraw() permite retirar una aceptación histórica.
 * - version() oculta borradores y programaciones sin historial propio.
 */
final class DecisionController extends ApiController
{
    /**
     * La consulta paginada utiliza los mismos predicados que el contrato.
     */
    public function __construct(
        private readonly PoliciesContract $policies,
        private readonly AcceptanceQueries $queries,
        private readonly PublicVersions $public
    ) {
    }

    /**
     * El servicio carga las políticas en bloque.
     */
    public function pending(DecisionRequest $request): JsonResponse
    {
        $versions = $this->policies->pending($request->subject(), $request->validated('locale'));

        return $this->data(PublicVersionResource::collection($versions));
    }

    /**
     * Los filtros acotan el historial sin consultar las decisiones de terceros.
     */
    public function history(DecisionRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = $this->queries->historyQuery(
            $request->subject(),
            isset($filters['policy_id']) ? (int) $filters['policy_id'] : null,
            isset($filters['version_id']) ? (int) $filters['version_id'] : null,
            isset($filters['action']) ? PolicyAcceptanceAction::from($filters['action']) : null
        );

        return $this->page($request, $query, DecisionResource::class);
    }

    /**
     * Una versión no pública solo se reconoce si el sujeto ya tiene historial propio.
     */
    public function show(DecisionRequest $request, int $id): JsonResponse
    {
        $decision = $this->policies->latestDecision($request->subject(), $this->version($id));
        if ($decision === null && $this->public->byId($request, $id) === null) {
            return ApiErrors::error(404);
        }

        return $this->data($decision === null ? null : new DecisionResource($decision));
    }

    /**
     * El dominio vuelve a comprobar la vigencia bajo bloqueo.
     */
    public function accept(DecisionRequest $request, int $id): JsonResponse
    {
        $version = $this->version($id, $request);

        return $this->data(new DecisionResource($this->policies->accept($request->subject(), $version, $request->context())));
    }

    /**
     * Delega también la idempotencia del rechazo.
     */
    public function decline(DecisionRequest $request, int $id): JsonResponse
    {
        $version = $this->version($id, $request);

        return $this->data(new DecisionResource($this->policies->decline($request->subject(), $version, $request->context())));
    }

    /**
     * La retirada conserva la identidad de la aceptación original.
     */
    public function withdraw(DecisionRequest $request, int $id): JsonResponse
    {
        $version = $this->version($id, $request);
        $decision = $this->policies->withdrawAcceptance($request->subject(), $version, $request->context());

        return $this->data(new DecisionResource($decision));
    }

    /**
     * En escrituras, una versión que alcanzó su fecha de vigencia puede generar un conflicto.
     * El dominio decide bajo bloqueo si todavía es admisible la operación.
     */
    private function version(int $id, ?DecisionRequest $write = null): PolicyVersion
    {
        $version = PolicyVersion::onWriteConnection()->findOrFail($id);
        if ($write === null) {
            return $version;
        }

        $now = Carbon::now('UTC');
        $started = $version->status !== PolicyVersionStatus::Draft
            && $version->published_at?->lte($now) && $version->effective_at?->lte($now)
            && ($version->ended_at === null || $version->ended_at->gte($version->effective_at));

        if (!$started && $this->policies->latestDecision($write->subject(), $version) === null) {
            throw new NotFoundHttpException();
        }

        return $version;
    }
}
