<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Services\Admin\TrilhaConsultasService;
use App\Services\Admin\TrilhaExecucoesService;
use App\Services\Admin\TrilhaMonitoramentoService;
use App\Support\Planos\PlanoDaConta;
use App\Support\Trilha\CartoesTrilha;
use Illuminate\Http\Request;

/**
 * Trilha global das consultas — uma linha por LOTE, de todos os usuários, expansível nas fontes
 * daquele pedido. Gate: EnsureAdmin.
 *
 * Read-only de propósito. O caminho que já existia para ver a conta de alguém era a impersonação,
 * que troca a sessão e ainda assim mostra a tela DO CLIENTE — onde o código do provedor não
 * aparece. Aqui o suporte responde "a CND Estadual voltou 620 às 16h41" sem entrar na conta.
 *
 * Abas (`?aba=`): pedidos (com o que está em andamento), certidões monitoradas (assinaturas e os
 * lotes que elas disparam), processos/partes/OAB monitorados (alvos e verificações) e fora de pedido
 * (chamada a fornecedor que nenhuma outra aba mostra).
 */
class AdminTrilhaConsultasController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public const ABA_PEDIDOS = 'pedidos';

    public const ABA_CERTIDOES = 'certidoes';

    public const ABA_PROCESSOS = 'processos';

    public const ABA_FORA = 'fora';

    private const ABAS = [self::ABA_PEDIDOS, self::ABA_CERTIDOES, self::ABA_PROCESSOS, self::ABA_FORA];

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
            // Só a aba de processos e OAB lê: processo, parte ou OAB.
            'monitoramento_tipo' => in_array($request->input('monitoramento_tipo'), ['processo', 'parte', 'oab'], true)
                ? $request->input('monitoramento_tipo') : null,
            // As duas abas de monitoramento: se o alvo segue acompanhado hoje (a OAB removida, a assinatura cancelada).
            'monitoramento_situacao' => in_array($request->input('monitoramento_situacao'), TrilhaMonitoramentoService::SITUACOES, true)
                ? $request->input('monitoramento_situacao') : null,
            // "Ver todas as verificações deste alvo" (aba de processos): "tipo:id" de um monitoramento.
            'alvo' => preg_match('/^(processo|parte|oab):\d+$/', (string) $request->input('alvo')) ? $request->input('alvo') : null,
            // Só a aba "Fora de pedido" lê: chamadas sem lote nem conta.
            'execucao' => $request->input('execucao') === TrilhaExecucoesService::SEM_CLIENTE
                ? TrilhaExecucoesService::SEM_CLIENTE : null,
        ];

        // Quatro abas, cada uma com uma unidade (20/10/2026). Antes eram quatro listas empilhadas, e a
        // de execuções repetia as chamadas dos pedidos e das verificações.
        $aba = in_array($request->input('aba'), self::ABAS, true) ? $request->input('aba') : self::ABA_PEDIDOS;
        // Link direto para um lote cai na aba da família dele, venha de onde vier.
        if (filled($filtros['lote'])) {
            $aba = $this->trilha->loteDeMonitoramento((int) $filtros['lote']) ? self::ABA_CERTIDOES : self::ABA_PEDIDOS;
        }
        $filtros['aba'] = $aba;

        $data = [
            'aba' => $aba,
            'filtros' => $filtros,
            'usuarios' => $this->trilha->usuariosDaTrilha(),
            'fontes' => $aba === self::ABA_PROCESSOS ? $this->monitoramento->fontes()->sort() : $this->trilha->fontesComConsulta(),
            // O que já cobrou e ainda não fechou: sem isto a tela nega um pedido que existe. Vale
            // para todas as abas pelo selo da aba de pedidos.
            'emAndamento' => $this->trilha->emAndamento($filtros),
            // O selo vermelho da aba "Fora de pedido" — gasto sem dono não espera alguém abrir a aba.
            // Sem período escolhido, só os últimos 7 dias: o histórico inteiro deixava um "261"
            // aceso para sempre, e selo que nunca apaga deixa de ser lido.
            'semCliente' => (int) $this->execucoes->resumo(['fora_de_pedido' => true, 'execucao' => TrilhaExecucoesService::SEM_CLIENTE]
                + array_filter(array_intersect_key($filtros, array_flip(['user', 'de', 'ate'])))
                + (filled($filtros['de']) || filled($filtros['ate'])
                    ? [] : ['de' => now('America/Sao_Paulo')->subDays(6)->toDateString()]))->chamadas,
            'tab' => 'trilha-consultas',
        ];

        if ($aba === self::ABA_PEDIDOS) {
            $doLote = ['tipo_lote' => TrilhaConsultasService::LOTE_PEDIDO] + $filtros;
            $alvosPorLote = $this->trilha->alvosPorLote($doLote);
            $lotes = $this->trilha->lotes($doLote, alvosPorLote: $alvosPorLote)->withQueryString();
            $data['lotes'] = $lotes;
            // As fontes de todos os lotes da página, de uma vez: abrir um lote não vale uma
            // viagem ao servidor numa tela cujo maior pedido real tem 18 alvos.
            $linhas = $this->trilha->linhasDosLotes($doLote, collect($lotes->items())->pluck('id')->all());
            $data['linhasPorLote'] = $linhas->groupBy('lote_id');
            $data['temposPorLote'] = $this->trilha->temposAssincronos(collect($lotes->items())->pluck('id')->all(), $filtros['fonte'], $linhas);
            $data['resumo'] = $this->trilha->resumo($doLote, $alvosPorLote);
        }

        // Certidões monitoradas — UMA lista (redesenho de 21/10/2026): a assinatura, com os disparos
        // dela no expandir. O link direto de um disparo abre a assinatura dele; resultado e código
        // (que só existem no disparo) recortam as assinaturas.
        if ($aba === self::ABA_CERTIDOES) {
            $data['resumo'] = $this->trilha->resumo(['tipo_lote' => TrilhaConsultasService::LOTE_MONITORAMENTO] + $filtros);
            $abrir = filled($filtros['lote']) ? $this->trilha->assinaturaDoLote((int) $filtros['lote']) : null;
            $recorte = $abrir !== null ? [$abrir] : $this->trilha->assinaturasComDisparo($filtros);
            $data['certidoes'] = $this->monitoramento->certidoes($filtros + ['assinaturas' => $recorte])->withQueryString();
            $data['contagemCertidoes'] = $this->monitoramento->contagemCertidoes($filtros);
            $disparos = $this->trilha->disparosDasAssinaturas($filtros, collect($data['certidoes']->items())->pluck('id')->all());
            $data['disparosPorAssinatura'] = $disparos['por_assinatura'];
            $data['disparosSemAssinatura'] = $abrir !== null ? collect() : $disparos['sem_assinatura'];
            $data['assinaturaAberta'] = $abrir;
            // "Ver fontes" de um disparo: o lote dele aberto, com as fontes, abaixo da assinatura.
            if (filled($filtros['lote'])) {
                $doLote = ['tipo_lote' => TrilhaConsultasService::LOTE_MONITORAMENTO] + $filtros;
                $data['lotes'] = $this->trilha->lotes($doLote)->withQueryString();
                $linhas = $this->trilha->linhasDosLotes($doLote, collect($data['lotes']->items())->pluck('id')->all());
                $data['linhasPorLote'] = $linhas->groupBy('lote_id');
                $data['temposPorLote'] = $this->trilha->temposAssincronos(collect($data['lotes']->items())->pluck('id')->all(), $filtros['fonte'], $linhas);
            }
        }

        if ($aba === self::ABA_PROCESSOS) {
            // Um por alvo, com início e fim, os ativos primeiro — a pergunta "o que está sendo
            // acompanhado" não se responde pelo histórico de verificações.
            $data['monitoramentos'] = $this->monitoramento->monitoramentos($filtros)->withQueryString();
            $data['contagemMonitoramentos'] = $this->monitoramento->contagemMonitoramentos($filtros);
            // As verificações moram dentro de cada monitoramento (redesenho de 21/10/2026): uma lista
            // só na aba. Com `alvo`, a lista fica com ele, aberto e com todas as verificações.
            $chaves = collect($data['monitoramentos']->items())->map(fn ($m) => $m->tipo.':'.$m->alvo_id)->all();
            $data['verificacoesPorAlvo'] = $this->monitoramento->verificacoesDosAlvos($chaves, $filtros, filled($filtros['alvo']) ? null : 10);
            // O que não tem monitoramento na lista (consulta avulsa, alvo apagado) não pode sumir da trilha.
            $data['semMonitoramento'] = filled($filtros['alvo']) ? null : $this->monitoramento->verificacoesSemMonitoramento($filtros);
            $data['resumoMonitoramento'] = $this->monitoramento->resumo($filtros);
            $data['custoMonitoramento'] = (float) $this->execucoes->resumo(['so_monitoramento' => true] + $filtros)->custo;
        }

        if ($aba === self::ABA_FORA) {
            // A chamada que não nasceu de lote nem de varredura — investigação, canário, smoke,
            // linha de comando e o gasto no ONR sem dono —, que nenhuma outra aba mostra.
            $fora = ['fora_de_pedido' => true] + $filtros;
            $data['execucoes'] = $this->execucoes->execucoes($fora)->withQueryString();
            $data['resumoExecucoes'] = $this->execucoes->resumo($fora);
        }

        // O plano da conta de quem aparece na página (Felipe, 23/10/2026), pela regra da lista de
        // usuários: o membro herda o do dono. Só os donos da página, carregados de uma vez.
        $data['planos'] = PlanoDaConta::deUsuarios(collect(['lotes' => 'user_id', 'certidoes' => 'user_id', 'monitoramentos' => 'user_id', 'execucoes' => 'quem_id'])
            ->flatMap(fn ($coluna, $lista) => isset($data[$lista]) ? collect($data[$lista]->items())->pluck($coluna) : []));

        // Os números da aba em cartões (redesenho de 21/10/2026): os mesmos valores que o cabeçalho de
        // cada lista mostrava em frase corrida.
        $data['cartoes'] = match ($aba) {
            self::ABA_PEDIDOS => CartoesTrilha::pedidos($data['resumo'], $data['lotes']->total()),
            self::ABA_CERTIDOES => CartoesTrilha::certidoes($data['contagemCertidoes'], $data['resumo']),
            self::ABA_PROCESSOS => CartoesTrilha::processos($data['contagemMonitoramentos'], $data['resumoMonitoramento'], $data['custoMonitoramento']),
            self::ABA_FORA => CartoesTrilha::fora($data['resumoExecucoes'],
                route('app.admin.consultas', array_filter(array_merge($filtros, ['execucao' => TrilhaExecucoesService::SEM_CLIENTE])))),
        };

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }
}
