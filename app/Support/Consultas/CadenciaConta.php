<?php

namespace App\Support\Consultas;

use Illuminate\Support\Facades\Cache;

/**
 * Teto de chamadas por minuto, por CONTA — anti-abuso, não limite comercial.
 *
 * 🔴 Protege a ORIGEM, não o caixa, e é por isso que a franquia não substitui isto. As fontes
 * próprias custam R$ 0 de provedor, então nenhum teto mensal em dinheiro as alcança; o que um
 * cliente em loop gasta é o nosso ACESSO. O contêiner de RPA é uma máquina só e já disputa com a
 * CND Federal, o TJMS exige reCAPTCHA v3 e o TST bloqueia datacenter (por isso a CNDT sai por
 * proxy BR). Portal de tribunal não tem SLA nem suporte para ligar: quando bloqueia, bloqueia para
 * TODOS os clientes.
 *
 * ⚠️ Não vai para a vitrine. É da mesma classe que rate limit de login — nenhum humano encosta
 * nele, e anunciá-lo transformaria uma proteção de infraestrutura em letra de contrato.
 *
 * ⚠️ Quem estoura é ADIADO, nunca recusado: recusar viraria erro na tela de quem pagou.
 */
final class CadenciaConta
{
    /** Janela de contagem. Minuto cheio, alinhado ao relógio — simples de auditar no cache. */
    private const JANELA_SEGUNDOS = 120;

    public function permite(int $accountId): bool
    {
        $teto = (int) config('consultas.cadencia_max_por_minuto', 60);

        if ($teto <= 0) {
            return true;
        }

        $chave = 'cadencia:'.$accountId.':'.now()->format('YmdHi');

        // `add` só grava se a chave não existir: é o que torna o início da janela atômico, sem
        // corrida entre dois workers que despacham no mesmo instante.
        if (Cache::add($chave, 1, self::JANELA_SEGUNDOS)) {
            return true;
        }

        return Cache::increment($chave) <= $teto;
    }
}
