<?php

namespace App\Support\Ficha;

use App\Support\Cadastro\OrigemUtm;

final class OrigemFicha
{
    public static function doFormulario(mixed $valor): ?array
    {
        if (! is_string($valor) || strlen($valor) > 16_384) {
            return null;
        }

        $origem = OrigemUtm::sanitizar($valor);

        return array_diff_key($origem ?? [], ['landing' => true]) !== [] ? $origem : null;
    }

    /** Preserva os parâmetros de campanha quando uma rota pública redireciona para outra página. */
    public static function parametros(array $consulta): array
    {
        $chaves = array_diff(OrigemUtm::CHAVES, ['referrer', 'landing']);
        $origem = array_intersect_key($consulta, array_flip($chaves));

        return self::doFormulario(json_encode($origem)) ?? [];
    }

    public static function consulta(array $parametros): string
    {
        return $parametros === [] ? '' : '?'.http_build_query($parametros);
    }

    /** O marcador cadastral do Google convive com as chaves de atribuição. */
    public static function primeiroToque(array $atual, ?array $origem): ?array
    {
        if (array_intersect_key($atual, array_flip(OrigemUtm::CHAVES)) === []) {
            $atual += $origem ?? [];
        }

        return $atual ?: null;
    }
}
