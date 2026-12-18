<?php

declare(strict_types=1);

namespace Ahinest\LaravelPolicies\Http;

/**
 * Representa cada código mediante un único segmento sin alterar el catálogo.
 *
 * - segment() conserva los códigos simples y codifica los demás.
 * - decode() admite exclusivamente la representación canónica.
 */
final class PolicyCode
{
    /**
     * El prefijo reservado evita colisiones incluso cuando el código original comienza por él.
     */
    public static function segment(string $code): string
    {
        return preg_match('/\A[A-Za-z0-9_-]+\z/', $code) ? $code : '~' . bin2hex($code);
    }

    /**
     * Limita el hexadecimal a los bytes posibles de cien caracteres UTF-8.
     */
    public static function decode(string $segment): ?string
    {
        if (preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $segment)) {
            return $segment;
        }

        if (!preg_match('/\A~(?:[0-9a-f]{2}){1,400}\z/', $segment)) {
            return null;
        }

        $code = hex2bin(substr($segment, 1));
        if (!preg_match('//u', $code) || mb_strlen($code) > 100 || self::segment($code) !== $segment) {
            return null;
        }

        return $code;
    }
}
