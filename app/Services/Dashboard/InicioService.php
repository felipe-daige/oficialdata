<?php

namespace App\Services\Dashboard;

use App\Models\ConsultaLote;
use App\Models\Investigacao;
use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Models\ProcessoMovimentacao;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Services\Consultas\HistoricoConsultaPresenter;
use App\Services\Entitlements\EntitlementService;
use App\Services\Relatorios\RelatorioNoHistorico;
use Illuminate\Support\Carbon;

/**
 * Dados da tela inicial (entrega 2 da navegação, 10/12/2026): "Continue de onde parou" e
 * "Acompanhando". Cada bloco só lê o que o ator pode abrir: a lista de destinos permitidos é a do
 * Ctrl+K (`PaletteRegistry::build`), a mesma que acende a sidebar, então nenhum item leva a 403.
 *
 * As linhas são da CONTA (o `user_id` do dono), como no histórico de consultas.
 */
class InicioService
{
    public const LIMITE_RECENTES = 5;

    private const DIAS_NOVIDADE = 7;

    public function __construct(
        private DashboardDataService $dados,
        private HistoricoConsultaPresenter $historico,
        private DesfechoLoteResolver $desfecho,
        private RelatorioNoHistorico $relatorioNoHistorico,
        private EntitlementService $entitlements,
    ) {}

    /**
     * @param  list<string>  $permitidos  hrefs que o ator pode abrir
     * @return list<array{titulo: string, detalhe: string, status: ?array{label: string, hex: string}, data: Carbon, url: string}>
     */
    public function recentes(User $dono, array $permitidos): array
    {
        $itens = collect();

        if (in_array('/app/consulta/historico', $permitidos, true)) {
            $itens = $itens->concat($this->lotes($dono));
        }
        if (in_array('/app/investigacao', $permitidos, true)) {
            $itens = $itens->concat(Investigacao::doUsuario($dono->id)
                ->latest('updated_at')->limit(self::LIMITE_RECENTES)->get()
                ->map(fn (Investigacao $i) => [
                    'titulo' => $i->nome ?: $i->nomeDoAlvo(),
                    'detalhe' => 'Investigação',
                    'status' => null,
                    'data' => $i->updated_at,
                    'url' => '/app/investigacao/'.$i->id,
                ]));
        }
        if (in_array('/app/relatorios', $permitidos, true)) {
            $itens = $itens->concat(RelatorioPedido::where('user_id', $dono->id)
                ->latest()->limit(self::LIMITE_RECENTES)->get()
                ->map(fn (RelatorioPedido $p) => [
                    'titulo' => $p->nome_informado ?: $p->documentoFormatado(),
                    'detalhe' => 'Relatório '.$p->rotuloTipo(),
                    'status' => ['label' => $p->pronto() ? 'Pronto' : ($p->aberto() ? 'Em andamento' : 'Não concluído'),
                        'hex' => $p->pronto() ? '#047857' : ($p->aberto() ? '#b45309' : '#9ca3af')],
                    'data' => $p->created_at,
                    'url' => '/app/relatorios/'.$p->id,
                ]));
        }

        return $itens->sortByDesc(fn (array $item) => $item['data']?->getTimestamp() ?? 0)
            ->take(self::LIMITE_RECENTES)->values()->all();
    }

    /**
     * Processos e OABs acompanhados, só quando há algum; null some com o bloco.
     *
     * @param  list<string>  $permitidos
     * @return ?list<array{titulo: string, detalhe: string, url: string}>
     */
    public function acompanhando(User $dono, array $permitidos): ?array
    {
        $linhas = [];
        $desde = now()->subDays(self::DIAS_NOVIDADE);

        if (in_array('/app/processos', $permitidos, true)) {
            $monitorados = Processo::where('user_id', $dono->id)->where('monitorado', true)->count();
            if ($monitorados > 0) {
                $novidades = ProcessoMovimentacao::where('created_at', '>=', $desde)
                    ->whereHas('processo', fn ($q) => $q->where('user_id', $dono->id)->where('monitorado', true))
                    ->distinct()->count('processo_id');
                $linhas[] = [
                    'titulo' => 'Processos',
                    'detalhe' => $monitorados.($monitorados === 1 ? ' acompanhado' : ' acompanhados')
                        .($novidades > 0 ? ' · '.$novidades.($novidades === 1 ? ' com novidade' : ' com novidades').' na semana' : ''),
                    'url' => '/app/processos',
                ];
            }
        }

        if (in_array('/app/oab', $permitidos, true)) {
            $oabs = OabMonitorada::where('user_id', $dono->id)->count();
            if ($oabs > 0) {
                $linhas[] = [
                    'titulo' => 'OAB',
                    'detalhe' => $oabs.($oabs === 1 ? ' OAB acompanhada' : ' OABs acompanhadas'),
                    'url' => '/app/oab',
                ];
            }
        }

        return $linhas === [] ? null : $linhas;
    }

    /** @return \Illuminate\Support\Collection<int, array<string, mixed>> */
    private function lotes(User $dono)
    {
        // Mesmo recorte do histórico: lote de consulta, fora da empresa própria, dentro da
        // retenção do plano. Lote de relatório sai inteiro: o relatório tem a própria linha.
        $retencao = $this->entitlements->retencaoMeses($dono);
        $lotes = ConsultaLote::where('user_id', $dono->id)
            ->deConsulta()
            ->whereDoesntHave('cliente', fn ($q) => $q->where('is_empresa_propria', true))
            ->when($retencao !== null, fn ($q) => $q->where('consulta_lotes.created_at', '>=', now()->subMonths($retencao)))
            ->whereNotIn('consulta_lotes.id', array_keys($this->relatorioNoHistorico->pedidoPorLote($dono->id)))
            ->with([
                'plano:id,codigo,nome',
                'cliente:id,razao_social,nome',
                'resultados' => fn ($q) => $q->select(['id', 'consulta_lote_id', 'resultado_dados']),
            ])
            ->latest()->limit(self::LIMITE_RECENTES)->get();

        $contagem = $this->desfecho->contagemPorLote($lotes->pluck('id')->all());

        return $lotes->map(fn (ConsultaLote $lote) => [
            'titulo' => $this->dados->descreverConsulta($lote),
            'detalhe' => 'Consulta',
            'status' => $this->historico->seloDoLote($lote, $contagem[$lote->id] ?? null),
            'data' => $lote->created_at,
            'url' => '/app/consulta/lote/'.$lote->id,
        ]);
    }
}
