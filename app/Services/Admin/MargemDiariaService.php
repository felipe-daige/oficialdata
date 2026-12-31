<?php

namespace App\Services\Admin;

use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\FichaPedido;
use App\Models\Investigacao;
use App\Models\MatriculaLeitura;
use App\Models\RelatorioPedido;
use App\Support\Financeiro\TipoSaldo;
use App\Support\TelaOrigemConsulta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MargemDiariaService
{
    public function __construct(private AuditoriaReceitaService $auditoria) {}

    public function apurar(CarbonImmutable $dia): array
    {
        $de = $dia->startOfDay()->utc();
        $ate = $dia->startOfDay()->addDay()->utc();
        $vazio = ['consumo' => 0.0, 'custo' => 0.0, 'pendencias' => 0];
        $linhas = array_fill_keys(['API', 'Processos', 'Consultas', 'Relatórios', 'Investigação'], $vazio);

        foreach ($this->consumo($de, $ate)->get() as $movimento) {
            $grupo = $this->produto($movimento->origem);
            $linhas[$grupo] ??= $vazio;
            $linhas[$grupo]['consumo'] += (float) $movimento->valor;
            $linhas[$grupo]['pendencias'] += (int) $movimento->pendencias;
        }
        foreach ($this->custos($de, $ate)->get() as $movimento) {
            $grupo = $this->produto($movimento->origem);
            $linhas[$grupo] ??= $vazio;
            $linhas[$grupo]['custo'] += (float) $movimento->valor;
        }

        // A leitura de texto do relatório tem medição própria. A leitura da matrícula e
        // as etapas de consulta já estão no ledger de provedores, inclusive em reexecuções.
        $pedidos = DB::table('relatorio_pedidos')->where('updated_at', '>=', $de)
            ->whereNotIn('user_id', $this->auditoria->usuariosInternos())
            ->select(['composicao->medicoes_operacionais as medicoes', 'composicao->referencia_parceiro as parceiro'])
            ->whereNotNull('composicao->medicoes_operacionais')->cursor();
        foreach ($pedidos as $pedido) {
            foreach (json_decode($pedido->medicoes, true) ?? [] as $medicao) {
                if (empty($medicao['registrado_em'])) {
                    continue;
                }
                $em = CarbonImmutable::parse($medicao['registrado_em']);
                if ($em < $de || $em >= $ate) {
                    continue;
                }
                $grupo = $pedido->parceiro !== null ? 'API' : 'Relatórios';
                $ia = $medicao['ia_texto'] ?? [];
                $linhas[$grupo]['custo'] += (float) ($ia['custo_reais'] ?? 0);
                $linhas[$grupo]['pendencias'] += (int) (! isset($ia['custo_reais']) && ($ia['solicitada'] ?? true));
            }
        }

        // O provedor pode declarar chamada faturada e omitir seu preço. Mesma evidência
        // usada pela trilha administrativa para distinguir lote gratuito de custo ausente.
        $semCusto = DB::table('consulta_resultados as r')->join('consulta_lotes as l', 'l.id', '=', 'r.consulta_lote_id')
            ->where('r.updated_at', '>=', $de)->where('r.updated_at', '<', $ate)
            ->whereNotIn('l.user_id', $this->auditoria->usuariosInternos())
            ->whereRaw("l.origem IS DISTINCT FROM 'smoke'")
            ->whereRaw("jsonb_path_exists(r.resultado_dados, '$._fontes_meta.* ? (@.billable == true)')")
            ->whereNotExists(fn ($q) => $q->from('provedor_custos as c')->whereColumn('c.consulta_lote_id', 'l.id'));
        foreach ($this->comPedidoDoLote($semCusto)->selectRaw($this->origemDoLote().' as origem, count(distinct l.id) as n')
            ->groupByRaw('1')->get() as $linha) {
            $grupo = $this->produto($linha->origem);
            $linhas[$grupo] ??= $vazio;
            $linhas[$grupo]['pendencias'] += (int) $linha->n;
        }

        $total = $vazio;
        // Milésimos de várias chamadas podem virar centavos. Arredondar o acumulado
        // preserva o custo total exato em centavos e a soma das linhas exibidas.
        $custoAcumulado = 0.0;
        foreach ($linhas as &$linha) {
            $custoAcumulado += $linha['custo'];
            $linha['custo'] = round(round($custoAcumulado, 2) - $total['custo'], 2);
            $total['custo'] = round($custoAcumulado, 2);
            $total['consumo'] += $linha['consumo'];
            $total['pendencias'] += $linha['pendencias'];
            $linha['margem'] = round($linha['consumo'] - $linha['custo'], 2);
        }
        unset($linha);
        $total['consumo'] = round($total['consumo'], 2);
        $total['margem'] = round($total['consumo'] - $total['custo'], 2);

        return ['data' => $dia->format('d/m/Y'), 'linhas' => $linhas, 'total' => $total]
            + $this->entradas($dia->startOfDay(), $dia->startOfDay()->addDay());
    }

    /** @return array{planos:float,depositos:float} Período local com fim exclusivo. */
    public function entradas(CarbonImmutable $inicio, CarbonImmutable $fim): array
    {
        $de = $inicio->utc();
        $ate = $fim->utc();
        // Uma cobrança pode ficar pendente de um dia para o outro. O Asaas informa a
        // data local do pagamento e os depósitos têm o instante em que o saldo entrou.
        $dataAsaas = "case when p.gateway = 'asaas' then coalesce(nullif(p.payload->>'paymentDate', ''), nullif(p.payload->'cobranca'->>'paymentDate', '')) end";
        $entradas = $this->auditoria->pagamentosAprovados()
            ->whereNotIn('p.user_id', $this->auditoria->usuariosInternos())
            ->whereIn('p.tipo', ['subscription', 'avulso', 'recarga', 'recarga_ativacao', 'auto_topup'])
            ->where(fn ($q) => $q->whereRaw("$dataAsaas >= ? and $dataAsaas < ?", [$inicio->toDateString(), $fim->toDateString()])
                ->orWhere(fn ($q) => $q->whereRaw("$dataAsaas is null")
                    ->whereRaw('coalesce(p.credited_at, p.created_at) >= ? and coalesce(p.credited_at, p.created_at) < ?', [$de, $ate])))
            ->selectRaw("coalesce(sum(p.valor) filter (where p.tipo = 'subscription'), 0) as planos,
                coalesce(sum(p.valor) filter (where p.tipo <> 'subscription'), 0) as depositos")->first();

        return ['planos' => (float) $entradas->planos, 'depositos' => (float) $entradas->depositos];
    }

    private function consumo(CarbonImmutable $de, CarbonImmutable $ate): Builder
    {
        $query = DB::table('credit_transactions as t')
            ->leftJoin('certidao_pedidos as cp', fn ($j) => $j->on('cp.id', '=', 't.source_id')->where('t.source_type', CertidaoPedido::class))
            ->leftJoin('consulta_lotes as l', fn ($j) => $j->on('l.id', '=', 'cp.consulta_lote_id')
                ->orOn(fn ($j) => $j->on('l.id', '=', 't.source_id')->where('t.source_type', ConsultaLote::class)))
            ->leftJoin('relatorio_pedidos as rp', fn ($j) => $j->on('rp.id', '=', 't.source_id')->where('t.source_type', RelatorioPedido::class))
            ->leftJoin('matricula_leituras as m', fn ($j) => $j->on('m.id', '=', 't.source_id')->where('t.source_type', MatriculaLeitura::class))
            ->whereIn('t.type', [...TipoSaldo::tiposDeConsumo(), ...TipoSaldo::tiposDeEstorno()])
            ->where('t.created_at', '>=', $de)->where('t.created_at', '<', $ate)
            ->whereNotIn('t.user_id', $this->auditoria->usuariosInternos())->whereRaw("l.origem IS DISTINCT FROM 'smoke'");

        return $this->comPedidoDoLote($query)->selectRaw("CASE
            WHEN cp.correlacao->>'canal' = 'api' OR rp.composicao->>'referencia_parceiro' IS NOT NULL OR m.origem = 'api' THEN 'api'
            WHEN t.source_type = ? THEN 'investigacao'
            WHEN t.source_type = ? THEN 'ficha'
            ELSE coalesce(".$this->origemDoLote().", CASE
                WHEN t.type in ('relatorio','relatorio_refund') THEN 'relatorio'
                WHEN t.type in ('leitura_matricula','leitura_matricula_refund') THEN 'leitura_matricula'
                WHEN cp.id IS NOT NULL THEN 'cartorio'
                ELSE t.type END)
            END as origem, sum(t.valor_promocional - t.amount) as valor,
            count(*) filter (where t.valor_promocional is null) as pendencias", [Investigacao::class, FichaPedido::class])
            ->groupByRaw('1');
    }

    private function custos(CarbonImmutable $de, CarbonImmutable $ate): Builder
    {
        $query = DB::table('provedor_custos as c')
            ->leftJoin('consulta_lotes as l', 'l.id', '=', 'c.consulta_lote_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'c.account_id')
            ->where('c.created_at', '>=', $de)->where('c.created_at', '<', $ate)
            ->whereNotIn(DB::raw('coalesce(l.user_id, a.owner_user_id, 0)'), $this->auditoria->usuariosInternos())
            ->whereRaw("l.origem IS DISTINCT FROM 'smoke'")
            ->whereRaw("coalesce(c.origem, '') not in ('smoke','manual','teste','canario','interno_legado','sem_cliente')")
            ->where(fn ($q) => $q->whereNotNull('l.id')->orWhereNull('c.origem')->orWhere('c.origem', 'not like', 'cli:%'));

        return $this->comPedidoDoLote($query)->selectRaw('coalesce('.$this->origemDoLote().", CASE
            WHEN c.origem IN ('consulta','backfill') THEN NULL ELSE c.origem END) as origem, sum(c.custo_reais) as valor")
            ->groupByRaw('1');
    }

    // Os ids vêm do tab_id gerado por LoteRelatorio/PesquisaNacional ou do resumo da expansão.
    // A chave primária do pedido mantém uma única linha por movimento, mesmo com várias etapas.
    private function comPedidoDoLote(Builder $query): Builder
    {
        return $query
            ->leftJoin('relatorio_pedidos as pai', fn ($j) => $j->where('l.origem', ConsultaLote::ORIGEM_RELATORIO)
                ->on('pai.id', '=', DB::raw("coalesce(substring(l.tab_id from '^relatorio-([0-9]+)-'), l.resultado_resumo->>'relatorio_pedido_id')::bigint")))
            ->leftJoin('certidao_pedidos as nacional', fn ($j) => $j->where('l.origem', ConsultaLote::ORIGEM_PREVIA_NACIONAL)
                ->on('nacional.id', '=', DB::raw("substring(l.tab_id from '^nacional-([0-9]+)-')::bigint")));
    }

    private function origemDoLote(): string
    {
        return "CASE WHEN pai.composicao->>'referencia_parceiro' IS NOT NULL OR nacional.correlacao->>'canal' = 'api' THEN 'api'
            WHEN l.origem = 'parceiro' THEN 'api' ELSE nullif(l.origem, '') END";
    }

    private function produto(?string $origem): string
    {
        return match ($origem) {
            'api', 'leitura_matricula_api', 'relatorio_imovel_api' => 'API',
            'monitoramento', 'processos', 'monitoramento_processo', 'monitoramento_processo_refund', 'busca_processual_abatida' => 'Processos',
            'consulta', 'consultas' => 'Consultas',
            'relatorio', 'relatorio_imovel' => 'Relatórios',
            'cartorio', 'web', 'certidao', 'previa_nacional' => 'Cartório',
            'leitura_matricula' => 'Leitura de matrícula',
            'ficha' => 'Ficha do Imóvel',
            'monitoramento_auto', 'monitoramento_assinatura' => 'Monitoramento de CNPJ',
            'vigilancia_parte' => 'Vigilância de partes',
            'clearance_lote', 'clearance_refund' => 'Clearance',
            'addon_purchase', 'addon_renewal' => 'Assentos e espaço',
            null, 'consulta_lote', 'consulta_retry', 'consulta_refund', 'consulta_retry_refund', 'refund' => 'Origem não identificada',
            default => TelaOrigemConsulta::rotulo($origem) ?? 'Origem não identificada',
        };
    }
}
