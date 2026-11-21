<?php

namespace App\Support\Consultas;

/**
 * Chaves de cache do estorno por alvo que o job escreve e o fechamento consome.
 *
 * 🔴 Existem em um lugar só desde a busca processual nacional (11/11/2026): a busca roda em CADEIA de
 * fatias no MESMO lote e alvo, e a chave por alvo é escrita com `Cache::put` (sobrescreve) — a
 * fatia 1 apagaria o estorno da fatia 0. Com `fatia`, cada job escreve a sua; sem `fatia`, a chave
 * é a de sempre, byte a byte.
 */
final class ChavesEstornoLote
{
    public static function valor(int $loteId, string $alvoTipo, int $alvoId, ?int $fatia = null): string
    {
        return "consulta_estorno:{$loteId}:{$alvoTipo}:{$alvoId}".self::sufixo($fatia);
    }

    public static function fontes(int $loteId, string $alvoTipo, int $alvoId, ?int $fatia = null): string
    {
        return "consulta_estorno_fontes:{$loteId}:{$alvoTipo}:{$alvoId}".self::sufixo($fatia);
    }

    /**
     * As fatias que um lote declara (`resultado_resumo.busca_nacional.fatias`), mais a chave sem
     * fatia — o fechamento consome todas.
     *
     * @return list<int|null>
     */
    public static function fatiasDoResumo(?array $resumo): array
    {
        $n = (int) ($resumo['busca_nacional']['fatias'] ?? 0);

        return [null, ...($n > 0 ? range(0, $n - 1) : [])];
    }

    private static function sufixo(?int $fatia): string
    {
        return $fatia === null ? '' : ":f{$fatia}";
    }
}
