<?php

namespace App\Services\Analista;

use App\Models\EventoUso;

/**
 * Quantas SESSÕES desistiram no passo do preço, por fonte: é o que diz se uma fonte está cara ou
 * quebrada. Se vinte pessoas desistem na mesma fonte, o problema é o preço dela.
 *
 * 🔴 Conta por sessão, como `analista:derivar-desistencias` grava (um evento por user + sessao_id).
 * Mesmo assim deduplica por (user_id, sessao_id) aqui: se o comando rodar duas vezes em corrida, o
 * agregado não pode contar a mesma hesitação duas vezes — esta decisão alimenta preço.
 * 🔴 A janela é calculada no PHP (Postgres roda em America/Sao_Paulo; a coluna é UTC naive).
 */
class DesistenciaPorFonte
{
    /** Quão atrás o agregado olha: 30 dias dá volume para decidir preço sem arrastar preço antigo. */
    public const JANELA_DIAS = 30;

    /** @return list<array{fonte:string,sessoes:int,pessoas:int}> ordenado por sessões, desc */
    public static function agregar(): array
    {
        $eventos = EventoUso::query()
            ->where('tipo', EventoUso::CUSTO_SEM_EXECUTAR)
            ->where('criado_em', '>=', now()->subDays(self::JANELA_DIAS))
            ->whereNotNull('user_id')
            ->get(['user_id', 'sessao_id', 'contexto', 'id', 'criado_em']);

        $vistas = [];
        $sessoes = [];
        $pessoas = [];
        foreach ($eventos as $e) {
            // Sem sessão, colapsa por pessoa/dia — NUNCA por evento: uma pessoa hesitante
            // recalculando doze vezes viraria doze "sessões", inflando o número que define preço.
            $chave = $e->user_id.'|'.($e->sessao_id ?? 'dia-'.$e->criado_em?->format('Y-m-d'));
            if (isset($vistas[$chave])) {
                continue;
            }
            $vistas[$chave] = true;
            foreach (array_unique((array) ($e->contexto['fontes'] ?? [])) as $fonte) {
                if (! is_string($fonte) || $fonte === '') {
                    continue;
                }
                $sessoes[$fonte] = ($sessoes[$fonte] ?? 0) + 1;
                $pessoas[$fonte][$e->user_id] = true;
            }
        }

        arsort($sessoes);

        return array_map(
            fn ($fonte, $n) => ['fonte' => $fonte, 'sessoes' => $n, 'pessoas' => count($pessoas[$fonte])],
            array_keys($sessoes),
            array_values($sessoes),
        );
    }
}
