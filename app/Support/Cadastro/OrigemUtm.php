<?php

namespace App\Support\Cadastro;

/**
 * Primeiro toque do visitante (UTM + referrer), como o navegador guardou em `sessionStorage`
 * e mandou no POST do cadastro. Vem do cliente, então é tratado como lixo até prova em
 * contrário: só chaves conhecidas, só texto, com teto — JSON inválido vira `null`, nunca 500.
 */
final class OrigemUtm
{
    public const CHAVES = [
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content',
        'gclid', 'fbclid', 'referrer', 'landing',
    ];

    private const TETO = 200;

    public static function sanitizar(?string $json): ?array
    {
        if ($json === null || $json === '') {
            return null;
        }

        $dados = json_decode($json, true);
        if (! is_array($dados)) {
            return null;
        }

        $limpo = [];
        foreach (self::CHAVES as $chave) {
            $valor = $dados[$chave] ?? null;
            if (is_string($valor) && trim($valor) !== '') {
                $limpo[$chave] = mb_substr(trim($valor), 0, self::TETO);
            }
        }

        return $limpo === [] ? null : $limpo;
    }
}
