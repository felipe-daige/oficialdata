<?php

namespace App\Services\Dashboard;

use App\Models\ConsultaLote;

/**
 * Restou só a descrição de consulta usada pela tela inicial: o painel fiscal (cockpit, KPIs,
 * triagem e atividade) saiu em 10/12/2026.
 */
class DashboardDataService
{
    /**
     * Nome da consulta na Atividade recente.
     *
     * Antes era `$c->plano?->nome ?? 'Consulta'`, e desde o à la carte o lote avulso não tem plano
     * (`plano_id` null + `fontes_selecionadas`) — ou seja, a maior parte das linhas caía no
     * literal "Consulta" e a lista virava três entradas idênticas, sem dizer o que foi consultado.
     *
     * A descrição responde O QUE e DE QUEM: a fonte (ou o plano) mais o alvo, quando há cliente
     * vinculado. Duas ou mais fontes viram "primeira +N" — o detalhe completo é da tela do lote,
     * não de uma linha de 1 texto truncado.
     */
    public function descreverConsulta(ConsultaLote $lote): string
    {
        $fontes = is_array($lote->fontes_selecionadas)
            ? array_values(array_filter($lote->fontes_selecionadas, fn ($chave) => is_string($chave) && $chave !== ''))
            : [];

        if ($lote->plano?->nome) {
            $titulo = 'Consulta '.$lote->plano->nome;
        } elseif ($fontes !== []) {
            $titulo = \App\Support\NomeFonte::de($fontes[0]);
            if (count($fontes) > 1) {
                $titulo .= ' +'.(count($fontes) - 1);
            }
        } else {
            $total = (int) $lote->total_participantes;
            $titulo = 'Consulta de '.number_format($total, 0, ',', '.').' alvo'.($total === 1 ? '' : 's');
        }

        $alvo = trim((string) ($lote->cliente?->razao_social ?: $lote->cliente?->nome ?: ''));

        return $alvo !== '' ? $titulo.' - '.$alvo : $titulo;
    }
}
