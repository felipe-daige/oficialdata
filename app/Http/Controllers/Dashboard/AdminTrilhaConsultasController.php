<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Admin\TrilhaExecucoesService;
use App\Services\Admin\TrilhaMonitoramentoService;
use Illuminate\Http\Request;

/**
 * Trilha global das consultas — uma linha por LOTE, de todos os usuários, expansível nas fontes
 * daquele pedido. Gate: EnsureAdmin.
 *
 * Read-only de propósito. O caminho que já existia para ver a conta de alguém era a impersonação,
 * que troca a sessão e ainda assim mostra a tela DO CLIENTE — onde o código do provedor não
 * aparece. Aqui o suporte responde "a CND Estadual voltou 620 às 16h41" sem entrar na conta.
 */
class AdminTrilhaConsultasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        private TrilhaConsultasService $trilha,
        private TrilhaMonitoramentoService $monitoramento,
        private TrilhaExecucoesService $execucoes,
    ) {}

    public function index(Request $request)
    {
        $view = 'autenticado.admin.consultas.index';

        $filtros = [
            'user' => $request->input('user'),
            // Conta inteira é o PADRÃO: o lote é cobrado do dono e executado por qualquer assento,
            // então marcar um nome e ver só o que aquele login apertou esconderia o escritório.
            'escopo' => $request->input('escopo') === TrilhaConsultasService::ESCOPO_PESSOA
                ? TrilhaConsultasService::ESCOPO_PESSOA
                : TrilhaConsultasService::ESCOPO_CONTA,
            'lote' => $request->input('lote'),
            'fonte' => $request->input('fonte'),
            'status' => $request->input('status'),
            'codigo' => $request->input('codigo'),
            'de' => $request->input('de'),
            'ate' => $request->input('ate'),
            'q' => trim((string) $request->input('q')),
            // Só o bloco de monitoramento lê: processo, parte ou OAB.
            'monitoramento_tipo' => in_array($request->input('monitoramento_tipo'), ['processo', 'parte', 'oab'], true)
                ? $request->input('monitoramento_tipo') : null,
            // Idem: se o alvo segue acompanhado hoje (a OAB removida, o processo desligado).
            'monitoramento_situacao' => in_array($request->input('monitoramento_situacao'), TrilhaMonitoramentoService::SITUACOES, true)
                ? $request->input('monitoramento_situacao') : null,
            // Só o bloco "Todas as execuções" lê: chamadas sem lote nem conta.
            'execucao' => $request->input('execucao') === TrilhaExecucoesService::SEM_CLIENTE
                ? TrilhaExecucoesService::SEM_CLIENTE : null,
        ];

        $lotes = $this->trilha->lotes($filtros)->withQueryString();

        $data = [
            'lotes' => $lotes,
            // As fontes de todos os lotes da página, de uma vez: abrir um lote não vale uma
            // viagem ao servidor numa tela cujo maior pedido real tem 18 alvos.
            'linhasPorLote' => $this->trilha->linhasDosLotes(
                $filtros,
                collect($lotes->items())->pluck('id')->all()
            )->groupBy('lote_id'),
            'resumo' => $this->trilha->resumo($filtros),
            // O que já cobrou e ainda não fechou: sem isto a tela nega um pedido que existe.
            'emAndamento' => $this->trilha->emAndamento($filtros),
            'filtros' => $filtros,
            'usuarios' => $this->trilha->usuariosDaTrilha(),
            'fontes' => $this->trilha->fontesComConsulta()->union($this->monitoramento->fontes())->sort(),
            // Monitoramento de processo, parte e OAB não nasce como lote: sem este bloco a trilha
            // dizia que uma conta com 38 processos varridos todo dia tinha feito 4 consultas.
            'monitoramento' => $this->monitoramento->aplicavel($filtros)
                ? $this->monitoramento->execucoes($filtros)->withQueryString()
                : null,
            'resumoMonitoramento' => $this->monitoramento->aplicavel($filtros)
                ? $this->monitoramento->resumo($filtros)
                : null,
            // Um por alvo, com início e fim, os ativos primeiro — a pergunta "o que está sendo
            // acompanhado" não se responde pelo histórico de verificações.
            'monitoramentos' => $this->monitoramento->aplicavel($filtros)
                ? $this->monitoramento->monitoramentos($filtros)->withQueryString()
                : null,
            'contagemMonitoramentos' => $this->monitoramento->aplicavel($filtros)
                ? $this->monitoramento->contagemMonitoramentos($filtros)
                : null,
            // Toda chamada a fornecedor, com quem pediu — inclusive a que não nasceu de lote nem
            // de monitoramento e por isso não aparece em nenhum bloco acima.
            'execucoes' => $this->execucoes->aplicavel($filtros)
                ? $this->execucoes->execucoes($filtros)->withQueryString()
                : null,
            'resumoExecucoes' => $this->execucoes->aplicavel($filtros)
                ? $this->execucoes->resumo($filtros)
                : null,
            'tab' => 'trilha-consultas',
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
