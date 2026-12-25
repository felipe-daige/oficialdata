<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Dashboard\AdminTrilhaConsultasController;
use App\Models\ConsultaLote;
use App\Services\Admin\FilasConsultasAdmin;
use App\Services\Admin\TrilhaAdmin;
use App\Support\HoraBr;
use Illuminate\Http\Request;

class ConsultasController extends Controller
{
    public function __construct(
        private TrilhaAdmin $trilha,
        private FilasConsultasAdmin $filas,
        private AdminTrilhaConsultasController $detalhada,
    ) {}

    public function __invoke(Request $request)
    {
        // As URLs de suporte ainda abrem os detalhes e recortes que já eram compartilhados,
        // inclusive o link do aviso de gasto no ONR sem cliente (`?execucao=sem_cliente`).
        if ($request->filled('lote') || $request->filled('execucao')
            || in_array($request->query('aba'), [TrilhaAdmin::ABA_CERTIDOES, TrilhaAdmin::ABA_PROCESSOS, TrilhaAdmin::ABA_FORA], true)) {
            return $this->detalhada->index($request);
        }

        if ($request->ajax()) {
            return response()->noContent(409);
        }

        $request->validate([
            'de' => 'nullable|date_format:Y-m-d',
            'ate' => 'nullable|date_format:Y-m-d',
            'q' => 'nullable|string|max:180',
            'fonte' => 'nullable|string|max:150',
            'user' => 'nullable|integer|min:1',
            'status' => 'nullable|string|max:40',
            'codigo' => 'nullable|integer',
            'periodo' => 'nullable|in:hoje,7dias',
            'falha' => 'nullable|boolean',
        ]);

        // Os chips do topo são os recortes (desenho aprovado): Hoje, 7 dias, Pela API e Com falha.
        // Sem nada escolhido a tela abre em Hoje; um filtro explícito do formulário vale para todo
        // o histórico, senão a busca por um CPF de ontem voltaria vazia.
        $hoje = now(HoraBr::FUSO)->startOfDay();
        $semana = $hoje->copy()->subDays(6);
        $filtroExplicito = $request->anyFilled(['q', 'user', 'fonte', 'status', 'codigo', 'de', 'ate', 'origem']);
        $periodo = $request->query('periodo') ?? ($filtroExplicito || $request->boolean('falha') ? null : 'hoje');
        $recorte = match (true) {
            $periodo === '7dias' && $request->boolean('falha') => 'falha',
            $periodo === '7dias' && $request->query('origem') === ConsultaLote::ORIGEM_API => 'api',
            $periodo !== null && ! $filtroExplicito && ! $request->boolean('falha') => $periodo,
            default => 'filtro',
        };
        $dados = $this->trilha->pedidos($request, [
            'desde' => match ($periodo) {
                'hoje' => $hoje->copy()->utc()->toDateTimeString(),
                '7dias' => $semana->copy()->utc()->toDateTimeString(),
                default => null,
            },
            'falha' => $request->boolean('falha'),
        ]);
        foreach ($dados['lotes'] as $lote) {
            $lote->situacao = $this->situacao($lote);
            $lote->tom = $this->tom($lote);
        }

        if ($request->query('exportar') === 'csv') {
            return response()->streamDownload(function () use ($dados) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Pedido', 'Fonte ou produto', 'Conta', 'Data', 'Canal', 'Situação', 'Valor líquido (R$)'], ';', '"', '');
                foreach ($dados['lotes'] as $lote) {
                    fputcsv($out, [
                        $lote->id, $this->celula($lote->produto ?? 'Consulta'),
                        $this->celula($lote->user_nome ?? ''), HoraBr::de($lote->criado_em),
                        $lote->origem === ConsultaLote::ORIGEM_API ? 'API' : $this->celula($lote->tela ?? 'Tela'),
                        $this->celula($lote->situacao), number_format($lote->cobrado, 2, ',', ''),
                    ], ';', '"', '');
                }
                fclose($out);
            }, 'consultas-pagina-'.$dados['lotes']->currentPage().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $contagem = ConsultaLote::query()
            ->where('created_at', '>=', $semana->copy()->utc())
            ->where('created_at', '<', $hoje->copy()->addDay()->utc())
            ->selectRaw('count(*) AS semana, count(*) FILTER (WHERE created_at >= ?) AS hoje,
                count(*) FILTER (WHERE origem = ?) AS api',
                [$hoje->copy()->utc(), ConsultaLote::ORIGEM_API])->first();
        $quantidades = $this->filas->quantidades();
        $fila = $request->query('fila');
        // "Com falha" fica sem número, como no desenho: a falha é da fonte, não do pedido, e
        // contar pedidos aqui desmentiria a lista ao lado.
        $chips = [];
        foreach ([
            'hoje' => ['Hoje', (int) $contagem->hoje, []],
            '7dias' => ['7 dias', (int) $contagem->semana, ['periodo' => '7dias']],
            'api' => ['Pela API', (int) $contagem->api, ['periodo' => '7dias', 'origem' => ConsultaLote::ORIGEM_API]],
            'falha' => ['Com falha', null, ['periodo' => '7dias', 'falha' => 1]],
        ] as $chave => [$rotulo, $numero, $parametros]) {
            $chips[$chave] = ['rotulo' => $rotulo, 'contagem' => $numero, 'atual' => $recorte === $chave,
                'href' => route('app.admin.consultas', $parametros)];
        }

        return view('admin.consultas', [
            'aba' => 'consultas',
            'recorte' => $recorte,
            'chips' => $chips,
            'tituloLista' => [
                'hoje' => 'Hoje', '7dias' => 'Últimos 7 dias', 'api' => 'Pela API nos últimos 7 dias',
                'falha' => 'Com falha nos últimos 7 dias',
            ][$recorte] ?? 'Resultado do filtro',
            'quantidades' => $quantidades,
            'penduradas' => $quantidades[FilasConsultasAdmin::PENDURADAS] > 0 ? $this->filas->penduradas() : collect(),
            'quarentena' => $quantidades[FilasConsultasAdmin::CERTIDOES] > 0 ? $this->filas->certidoes(limite: 20, historico: false) : ['pendentes' => collect()],
            'gavetaAberta' => is_string($fila) && array_key_exists($fila, $quantidades) ? 'fila-'.$fila : null,
        ] + $dados);
    }

    private function situacao(object $lote): string
    {
        if ($lote->status_label !== $lote->status) {
            return $lote->status_label;
        }

        $falhas = array_sum(array_intersect_key($lote->desfechos, array_flip(['fatal', 'retry', 'erro_participante'])));
        if ($falhas > 0) {
            return $falhas === array_sum($lote->desfechos) ? 'Falhou' : 'Falha parcial';
        }
        if (($lote->desfechos['em_emissao'] ?? 0) > 0 || ($lote->desfechos['em_orcamento'] ?? 0) > 0) {
            return 'Aguardando emissão';
        }

        return ConsultaLote::isSuccessfulStatus($lote->status) ? 'Entregue' : ConsultaLote::statusLabel($lote->status);
    }

    /** Tom do chip pelas classes do admin (ok, at, rs, ci), que já trazem o par claro e escuro. */
    private function tom(object $lote): string
    {
        return match (true) {
            $lote->status === ConsultaLote::STATUS_ERRO, str_starts_with($lote->situacao, 'Falh') => 'rs',
            $lote->situacao === 'Entregue' => 'ok',
            str_starts_with($lote->situacao, 'Aguard'), str_starts_with($lote->situacao, 'Em '),
            in_array($lote->situacao, ['Processando', 'Pendente'], true) => 'at',
            default => 'ci',
        };
    }

    private function celula(string $valor): string
    {
        return preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $valor) ? "'".$valor : $valor;
    }
}
