<?php

namespace App\Services\Clientes;

use App\Models\Cliente;
use App\Support\Cfop;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Agrega movimentações fiscais de UM cliente, escopado por user_id + cliente_id, unificando
 * EFD + XML deduplicado por chave (EFD vence). Espelha ParticipanteMovimentacaoService.
 * A unificação EFD+XML vive em MovimentoClienteUnificadoQuery (FONTE ÚNICA); esta classe é a
 * projeção do dossiê sobre ela.
 */
final class ClienteMovimentacaoService
{
    /**
     * Consolidado C190 (fonte canônica de ICMS/IPI no EFD) das notas fiscais não canceladas.
     * Usado SÓ por impostos() — no EFD o imposto vive no C190, não no item.
     */
    private function consolidadosQuery(Cliente $c): Builder
    {
        return DB::table('efd_notas_consolidados as c')
            ->join('efd_notas as n', 'n.id', '=', 'c.efd_nota_id')
            ->where('n.user_id', $c->user_id)
            ->where('n.cliente_id', $c->id)
            ->where('n.origem_arquivo', 'fiscal')
            ->where('n.cancelada', false);
    }

    public function kpis(Cliente $c): array
    {
        // Movimentação (qtd/valor/período) da fonte única EFD+XML deduplicada por chave — um
        // cliente só-XML deixa de aparecer sem movimento no dossiê. CFOP/CST/impostos abaixo
        // seguem só-EFD (C190): o XML não tem consolidado C190, então esse detalhe fica vazio
        // para notas exclusivamente XML — esperado, o total já reflete ambas as fontes.
        $a = MovimentoClienteUnificadoQuery::agregadoPorCliente($c->user_id, [$c->id])[$c->id] ?? null;

        $entQtd = $a['qtd_entrada'] ?? 0;
        $entVal = $a['comprado'] ?? 0.0;
        $saiQtd = $a['qtd_saida'] ?? 0;
        $saiVal = $a['vendido'] ?? 0.0;

        return [
            'total_notas' => $entQtd + $saiQtd,
            'valor_movimentado' => $entVal + $saiVal,
            'entradas_qtd' => $entQtd,
            'entradas_valor' => $entVal,
            'saidas_qtd' => $saiQtd,
            'saidas_valor' => $saiVal,
            'periodo_inicio' => ($a && $a['primeira']) ? substr($a['primeira'], 0, 7) : null,
            'periodo_fim' => ($a && $a['ultima']) ? substr($a['ultima'], 0, 7) : null,
        ];
    }

    public function porCompetencia(Cliente $c): array
    {
        $rows = DB::query()->fromSub(MovimentoClienteUnificadoQuery::base($c->user_id), 'n')
            ->where('cliente_id', $c->id)
            ->whereNotNull('data_emissao')
            ->selectRaw("to_char(data_emissao,'YYYY-MM') as comp, tipo_operacao, coalesce(sum(valor_total),0) as v")
            ->groupBy('comp', 'tipo_operacao')
            ->orderBy('comp')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->comp] ??= ['competencia' => $r->comp, 'entrada' => 0.0, 'saida' => 0.0];
            if ($r->tipo_operacao === 'entrada') {
                $map[$r->comp]['entrada'] = (float) $r->v;
            } elseif ($r->tipo_operacao === 'saida') {
                $map[$r->comp]['saida'] = (float) $r->v;
            }
        }

        return array_values($map);
    }

    /** Linhas CFOP agregadas (cfop text, qtd, valor) da base unificada — projeção comum de porCfop/topCfops. */
    private function cfopAgregado(Cliente $c, int $limite): \Illuminate\Support\Collection
    {
        return MovimentoClienteUnificadoQuery::baseCfop($c->user_id, [$c->id])
            ->whereNotNull('cfop')->where('cfop', '<>', '')
            ->selectRaw('cfop, count(*) as qtd, coalesce(sum(valor),0) as valor')
            ->groupBy('cfop')
            ->orderByDesc('valor')
            ->limit($limite)
            ->get();
    }

    public function porCfop(Cliente $c, int $limite = 10): array
    {
        return $this->cfopAgregado($c, $limite)
            ->map(fn ($r) => ['cfop' => (string) $r->cfop, 'qtd' => (int) $r->qtd, 'valor' => (float) $r->valor])
            ->all();
    }

    /** Top CFOPs (com descrição, cfop int) do dossiê — mesma base/linhas de porCfop, outra projeção. */
    public function topCfops(Cliente $c, int $limite = 10): array
    {
        return $this->cfopAgregado($c, $limite)
            ->map(fn ($r) => [
                'cfop' => (int) $r->cfop,
                'descricao' => Cfop::descricao((string) $r->cfop),
                'qtd' => (int) $r->qtd,
                'valor' => round((float) $r->valor, 2),
            ])
            ->all();
    }

    /**
     * Top produtos (itens) do cliente, source-agnostic (EFD+XML dedup por chave) via a FONTE
     * ÚNICA MovimentoClienteUnificadoQuery::produtosPorCliente. Shape do dossiê.
     *
     * @return array<int, array{cod_item:string, descricao:string, ncm:?string, valor:float, qtd:int}>
     */
    public function topProdutos(Cliente $c, int $limite = 10): array
    {
        return MovimentoClienteUnificadoQuery::produtosPorCliente($c->user_id, [$c->id], $limite)[$c->id] ?? [];
    }

    public function kpisEResumoParaPreview(Cliente $c): array
    {
        return [
            'kpis' => $this->kpis($c),
            'por_competencia' => $this->porCompetencia($c),
            'por_cfop' => $this->porCfop($c, 5),
        ];
    }

    public function porCst(Cliente $c): array
    {
        return MovimentoClienteUnificadoQuery::baseCfop($c->user_id, [$c->id])
            ->selectRaw('cst, count(*) as qtd, coalesce(sum(valor),0) as valor')
            ->groupBy('cst')
            ->orderByDesc('valor')
            ->get()
            ->map(fn ($r) => ['cst' => (string) $r->cst, 'qtd' => (int) $r->qtd, 'valor' => (float) $r->valor])
            ->all();
    }

    /**
     * ICMS/IPI vêm do C190 consolidado (fonte canônica; item-level valor_icms fica ~zero na EFD
     * ICMS/IPI, o imposto está no C190). PIS/COFINS vêm dos itens da EFD de contribuições. XML
     * soma o imposto item-level das notas cuja chave NÃO está no EFD — mas cada imposto é
     * deduplicado no SEU eixo: ICMS vs EFD FISCAL (fonte C190), PIS/COFINS vs EFD CONTRIBUIÇÕES
     * (fonte dos itens). Dedup no eixo errado dobraria (ex.: NFS-e nas duas fontes). Alíquota
     * média ponderada pela base (C190 + itens XML), consistente com o ICMS somado.
     * Nota: item XML só entra quando existe (xml_notas_itens); nota XML legada sem item não soma
     * imposto — mesma limitação de porCfop/porCst, resolvida pelo backfill de itens.
     */
    public function impostos(Cliente $c): array
    {
        $r = $this->consolidadosQuery($c)
            ->selectRaw('
                coalesce(sum(c.valor_icms),0) as icms,
                coalesce(sum(c.aliquota_icms * c.valor_operacao),0) as aliq_peso,
                coalesce(sum(c.valor_operacao),0) as base
            ')
            ->first();

        $pc = DB::table('efd_notas_itens as i')
            ->join('efd_notas as n', 'n.id', '=', 'i.efd_nota_id')
            ->where('n.user_id', $c->user_id)
            ->where('n.cliente_id', $c->id)
            ->where('n.origem_arquivo', 'contribuicoes')
            ->where('n.cancelada', false)
            ->selectRaw('coalesce(sum(i.valor_pis),0) as pis, coalesce(sum(i.valor_cofins),0) as cofins')
            ->first();

        // XML ICMS + peso de alíquota: dedup vs EFD FISCAL (mesmo eixo do C190).
        $xmlIcms = MovimentoClienteUnificadoQuery::xmlItensSemGemea($c->user_id, $c->id, 'fiscal')
            ->selectRaw('
                coalesce(sum(xi.valor_icms),0) as icms,
                coalesce(sum(xi.aliquota_icms * xi.valor_total),0) as aliq_peso,
                coalesce(sum(xi.valor_total),0) as base
            ')
            ->first();

        // XML PIS/COFINS: dedup vs EFD CONTRIBUIÇÕES (mesmo eixo dos itens de contribuições).
        $xmlPc = MovimentoClienteUnificadoQuery::xmlItensSemGemea($c->user_id, $c->id, 'contribuicoes')
            ->selectRaw('coalesce(sum(xi.valor_pis),0) as pis, coalesce(sum(xi.valor_cofins),0) as cofins')
            ->first();

        $base = (float) ($r->base ?? 0) + (float) ($xmlIcms->base ?? 0);
        $aliqPeso = (float) ($r->aliq_peso ?? 0) + (float) ($xmlIcms->aliq_peso ?? 0);

        return [
            'icms' => (float) ($r->icms ?? 0) + (float) ($xmlIcms->icms ?? 0),
            'pis' => (float) ($pc->pis ?? 0) + (float) ($xmlPc->pis ?? 0),
            'cofins' => (float) ($pc->cofins ?? 0) + (float) ($xmlPc->cofins ?? 0),
            'aliquota_icms_media' => $base > 0 ? round($aliqPeso / $base, 2) : 0.0,
        ];
    }
}
