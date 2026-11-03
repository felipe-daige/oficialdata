<?php

namespace App\Services\Captcha;

/** Seleção explícita por UF/canal; nunca tenta um segundo fornecedor. */
final class ImagemEstadual
{
    public static function selecionar(string $uf, bool $api, TwoCaptcha $padrao): TwoCaptcha|CapSolver|null
    {
        if (! $api) {
            return $padrao;
        }

        return match (config('consultas.providers.sefaz_'.strtolower($uf).'.ocr_api', '2captcha')) {
            '2captcha' => $padrao,
            'capsolver' => app(CapSolver::class),
            default => null,
        };
    }
}
