<?php

namespace App\Services\Api;

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\RelatorioPedido;

/**
 * Quanto de cartório a conta isenta já pôs no NOSSO caixa hoje (dia de São Paulo): relatórios e documentos
 * somados, contra um teto só (`api.relatorios.isentas_teto_dia`). Sem débito não há saldo que limite um
 * token vazado; este número é o limite. Pedido que falhou conta.
 */
class CartorioIsentoHoje
{
    public function valor(Account $conta): float
    {
        $desde = now('America/Sao_Paulo')->startOfDay()->utc();

        $relatorios = RelatorioPedido::where('user_id', $conta->owner_user_id)->where('composicao->isento', true)
            ->where('created_at', '>=', $desde)->get(['id', 'composicao'])
            ->sum(fn (RelatorioPedido $p) => (float) (data_get($p->composicao, 'preco.emolumentos') ?? data_get($p->composicao, 'preco.emolumento') ?? 0));

        // A pesquisa no Brasil inteiro (09/12/2026) é um protocolo que junta um lote por estado: o cartório conta nos estados.
        $documentos = ConsultaLote::where('user_id', $conta->owner_user_id)->where('origem', ConsultaLote::ORIGEM_PARCEIRO)
            ->where('created_at', '>=', $desde)->get(['id', 'resultado_resumo'])
            ->reject(fn (ConsultaLote $l) => data_get($l->resultado_resumo, 'documento_parceiro.nacional') !== null)
            ->sum(fn (ConsultaLote $l) => (float) data_get($l->resultado_resumo, 'documento_parceiro.preco.emolumento', 0));

        return round($relatorios + $documentos, 2);
    }
}
