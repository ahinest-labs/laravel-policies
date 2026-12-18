<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http\Api\Requests;

/**
 * Acota los filtros del catálogo público.
 *
 * - rules() limita el filtro de idioma al listado.
 */
final class PublicRequest extends ApiRequest
{
    /**
     * PublicVersions normaliza el idioma con las reglas del paquete.
     */
    public function rules(): array
    {
        return $this->route()->getActionMethod() === 'index' ? ['locale' => 'string'] : [];
    }
}
