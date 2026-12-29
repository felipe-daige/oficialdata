<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Busca nominal na lista consolidada de sanções do Conselho de Segurança da ONU.
 *
 * Contrato do painel InfoSimples, recebido em 2026-07-27 (sem chamada externa):
 * - origem: lista consolidada do Conselho de Segurança da ONU;
 * - query é obrigatória; min_score (0..100) é opcional e default 0;
 * - fluxo preparado: query = nome/razão social do alvo, sem inferir min_score;
 * - 200: count, resultados[], site_origem e site_receipt em data[0];
 * - o exemplo do painel não exibia score nos registros;
 * - o exemplo tem count=1 com dois itens em resultados[]; o total usa o array real e a
 *   contagem declarada pela origem fica preservada separadamente;
 * - 611: origem incompleta; 612: nenhuma correspondência; ambos billable no exemplo.
 *
 * Smoke autorizado de 2026-07-27: code 200, billable=true, price=0.2, count=2 e dois itens;
 * cada item incluiu `search_score`, campo ausente no exemplo do painel. Liberada em 2026-07-27
 * para teste manual, sem inferir `min_score`; todo match permanece sujeito a revisão humana.
 */
class OnuSancoesFonte extends FonteSancaoNominal
{
    public function chave(): string
    {
        return 'onu_sancoes';
    }

    public function slug(): string
    {
        return 'onu/sancoes';
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.onu_sancoes', 1.00);
    }

    protected function nomeLista(): string
    {
        return 'da ONU';
    }

    protected function camposResumo(): array
    {
        return [
            'type',
            'data_id',
            'first_name',
            'second_name',
            'third_name',
            'fourth_name',
            'un_list_type',
            'reference_number',
            'listed_on',
            'gender',
            'submitted_by',
            'submitted_on',
            'comments1',
            'nationality',
            'nationality2',
            'title',
            'designation',
            'list_type',
            'last_day_updated',
            'aliases',
            'document_number',
            'delisted_on',
            'search_score',
        ];
    }
}
