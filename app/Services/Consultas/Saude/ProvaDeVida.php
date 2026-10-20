<?php

namespace App\Services\Consultas\Saude;

use Illuminate\Support\Facades\Cache;

/**
 * Último canário VERDE por fonte — a prova de vida que a aba "Todas as fontes" lê.
 *
 * Existe porque `rpa:canario` e `consulta:canario-tribunal` não deixavam rastro de QUANDO passaram:
 * o marcador do `rpa:canario` diz só "aferido hoje", inclusive por veredito de forma quebrada, e o
 * canário de tribunal chama o provider direto, fora de `fonte_chamadas`. Só a corrida verde grava.
 * Docs: docs/plataforma/camada-consultas/monitor-fontes-proprias.md.
 */
final class ProvaDeVida
{
    public const PREFIXO = 'saude:prova:canario:';

    public static function registrarCanario(string $fonte): void
    {
        Cache::forever(self::PREFIXO.$fonte, now()->utc()->toIso8601String());
    }

    /** ISO 8601 em UTC do último canário verde, ou `null` sem prova legível. */
    public static function canario(string $fonte): ?string
    {
        $valor = Cache::get(self::PREFIXO.$fonte);

        return is_string($valor) && $valor !== '' && strtotime($valor) !== false ? $valor : null;
    }
}
