<?php

namespace App\Support\Consultas;

use App\Models\CertidaoPedido;

/**
 * O freio das certidões por tipo e da pesquisa qualificada do ONR: quantos envios pagos estão
 * TRAVADOS (sem protocolo além do tempo normal, ou em conferência humana).
 *
 * 🔴 Até 07/12/2026 contava todo envio sem protocolo, e uma rajada normal de 11 pedidos recusava o
 * 11º ("temporariamente indisponível") sem defeito nenhum: a fila do robô, que leva minutos por
 * pedido, era lida como pane. Decisão do Felipe: o freio existe para parar a venda quando o portal ou
 * o robô estão com defeito, e o sinal de defeito é o pedido PARADO, não o pedido na fila.
 */
final class FreioEnvioOnr
{
    /**
     * @param  list<string>  $tipos  `certidao_pedidos.tipo` do produto
     * @param  string  $enviando  o estado de "enviado, sem protocolo" do produto
     * @param  string  $flagConferencia  chave em `correlacao` que marca a conferência humana
     */
    public static function travados(array $tipos, string $enviando, string $flagConferencia, int $minutos): int
    {
        $limite = now()->subMinutes(max(1, $minutos))->toIso8601String();

        return CertidaoPedido::query()
            ->whereIn('tipo', $tipos)
            ->where('estado', $enviando)
            ->where(function ($q) use ($flagConferencia, $limite) {
                // Sem `confirmado_em` (pedido antigo) conta: não dá para provar que está andando.
                $q->whereRaw("(correlacao->>'confirmado_em') is null")
                    ->orWhereRaw("(correlacao->>'confirmado_em')::timestamptz < ?::timestamptz", [$limite])
                    ->orWhereRaw("(correlacao->>?) = 'true'", [$flagConferencia]);
            })
            ->count();
    }
}
