<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\CertidaoPedido;
use App\Services\Consultas\CertidaoPedidoService;
use App\Support\NomeFonte;
use Illuminate\Http\Request;

/**
 * Console admin — **fila do atendimento ASSISTIDO**: os pedidos cuja etapa 1 é humana, porque a
 * origem não tem porta automática (hoje, a Certidão de Regularidade Florestal do IEF/MG, que só
 * sai por requerimento no SEI — ver `docs/verticais/utam.md` §F6b).
 *
 * 🔴 Esta tela é a ÚNICA diferença entre uma fonte assistida e qualquer outra. Para o cliente não
 * há diferença nenhuma: ele compra na vitrine, vê a previsão de entrega no card e é avisado quando
 * o documento fica pronto. O trabalho manual mora aqui, e não pode vazar para o lado dele.
 *
 * O operador faz duas coisas:
 *   1. **Protocola** na origem e registra o número — o pedido passa a se chamar pelo protocolo
 *      oficial no card do cliente, no lugar do nosso interno.
 *   2. **Entrega** o PDF quando ele chega, escolhendo o veredito. Dali em diante é o caminho comum
 *      (`finalizarPorEmail`): arquiva em Meus Arquivos, grava em `certidoes`, avisa o cliente e
 *      liga o alerta de vencimento.
 *
 * Se a origem mandar o PDF por e-mail para o endereço do pedido, o `CertidaoEmailIngestor` faz o
 * passo 2 sozinho e o item some da fila — esta tela é a rede para quando isso não acontece.
 *
 * Gate: `EnsureAdmin` na rota.
 */
class AdminAtendimentoAssistidoController extends Controller
{
    use RespondeAjax;

    /**
     * 🔴 A view é PARCIAL: quem a envolve é o layout autenticado, via `initialView`. Devolver
     * `view($parcial)` direto entrega um fragmento sem `<html>`, sem CSS e sem sidebar — a tela
     * chega ao operador como texto cru. É o contrato de toda tela do console admin, e a navegação
     * SPA depende dele (por isso o ramo AJAX devolve só o fragmento).
     */
    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(private CertidaoPedidoService $pedidos) {}

    /** Chaves atendidas por humano. Fonte única: o provider `assistido` do registry. */
    private function chavesAssistidas(): array
    {
        return collect(app(\App\Services\Consultas\FonteRegistry::class)->todas())
            ->filter(fn ($fonte) => $fonte->provider() === 'assistido')
            ->keys()
            ->all();
    }

    public function index(Request $request)
    {
        $chaves = $this->chavesAssistidas();

        $abertos = CertidaoPedido::with(['user:id,name,sobrenome,email,empresa', 'cliente:id,razao_social,documento', 'participante:id,razao_social,documento'])
            ->whereIn('tipo', $chaves)
            ->whereIn('estado', CertidaoPedido::ABERTOS)
            ->orderBy('solicitado_em')
            ->limit(200)
            ->get();

        // 🔴 Expirados vêm SEPARADOS dos entregues porque ainda são trabalho: o prazo estourou e o
        // cliente já foi estornado, mas o requerimento segue vivo no órgão e o PDF costuma chegar
        // depois. Enquanto eles apareciam misturados em "encerrados", como uma linha de texto sem
        // formulário, o operador não tinha por onde entregar um documento que já estava na mão.
        $expirados = CertidaoPedido::with(['user:id,name,sobrenome,email,empresa', 'cliente:id,razao_social,documento', 'participante:id,razao_social,documento'])
            ->whereIn('tipo', $chaves)
            ->where('estado', CertidaoPedido::FALHOU)
            ->orderByDesc('concluido_em')
            ->limit(30)
            ->get();

        $concluidos = CertidaoPedido::with(['user:id,name,sobrenome,email,empresa', 'cliente:id,razao_social,documento', 'participante:id,razao_social,documento'])
            ->whereIn('tipo', $chaves)
            ->where('estado', CertidaoPedido::BAIXADA)
            ->orderByDesc('concluido_em')
            ->limit(30)
            ->get();

        $view = 'autenticado.admin.atendimento-assistido.index';
        $data = [
            'orcamentosTjgo' => CertidaoPedido::with('user:id,name,email')
                ->whereIn('tipo', array_keys(\App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES))
                ->whereIn('estado', \App\Services\Consultas\Tjgo\OrcamentoCertidao::PREVIOS)
                ->orderBy('solicitado_em')->limit(200)->get(),
            'abertos' => $abertos,
            'expirados' => $expirados,
            'concluidos' => $concluidos,
            'nomeFonte' => fn (string $chave) => NomeFonte::de($chave),
            // 🔴 O ROTEIRO sai da própria fonte, nunca de uma lista no blade. Fonte assistida nova
            // que implemente `FonteAtendimentoAssistido` já nasce ensinando; a que não implementar
            // aparece sem o painel, e o teste é quem cobra — não um erro na cara do operador.
            // Quem pode "entrar em ação": os mesmos que recebem o aviso automático. Sem papel novo
            // no schema — quem opera a fila é quem já recebe alerta de operação.
            'assistentes' => \App\Models\User::where('is_admin', true)
                ->whereNotNull('email')
                ->orderBy('name')
                ->get(['id', 'name', 'sobrenome', 'email', 'alertas_operacionais']),
            'roteiro' => function (string $chave): ?array {
                $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);

                if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido) {
                    return null;
                }

                return [
                    'portal' => $fonte->portalOperador(),
                    'balcao' => $fonte->balcaoOperador(),
                    'passos' => $fonte->passosOperador(),
                ];
            },
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Registra o protocolo da origem. Não muda o estado: o pedido segue aberto até o documento
     * chegar — protocolar é o começo do prazo, não o fim dele.
     *
     * 🔴 E o prazo COMEÇA MESMO AQUI, no relógio também. O `proxima_verificacao_em` nasce na
     * COMPRA (`criarEmail`), mas o prazo do art. 12 da Portaria IEF 114/2017 conta do pagamento da
     * DAE, que só acontece depois que alguém protocola. Entre a compra e o protocolo há a fila do
     * operador — um fim de semana já basta. Sem reiniciar o relógio, o sweep falhava e estornava um
     * pedido que a origem ainda estava processando dentro do prazo dela, e a certidão chegava
     * depois, sem pedido aberto para receber.
     */
    public function protocolar(Request $request, CertidaoPedido $pedido)
    {
        abort_unless(in_array($pedido->tipo, $this->chavesAssistidas(), true), 404);
        abort_unless(in_array($pedido->estado, CertidaoPedido::ABERTOS, true), 422, 'Pedido já encerrado.');

        if (array_key_exists($pedido->tipo, \App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES)) {
            $dados = $request->validate([
                'protocolo' => ['required', 'string', 'max:120'],
                'observacao' => ['nullable', 'string', 'max:500'],
                'guia' => ['required', 'string', 'max:120'],
                'valor_pago' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
                'pago_em' => ['required', 'date', 'before_or_equal:now',
                    'after_or_equal:'.\Carbon\Carbon::parse($pedido->correlacao['aprovado_em'])->format('Y-m-d')],
                'comprovante_pagamento' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            ]);
            app(\App\Services\Consultas\Tjgo\OrcamentoCertidao::class)->registrarProtocolo($pedido, $dados, $request->file('comprovante_pagamento'));

            return back()->with('status', 'Pagamento realizado e protocolo registrados. Nenhum pagamento bancário foi executado pelo sistema.');
        }

        $dados = $request->validate([
            'protocolo' => ['required', 'string', 'max:120'],
            'observacao' => ['nullable', 'string', 'max:500'],
        ]);

        $pedido->update([
            'correlacao' => array_merge((array) $pedido->correlacao, array_filter([
                'protocolo' => trim($dados['protocolo']),
                'observacao' => trim((string) ($dados['observacao'] ?? '')),
                'protocolado_em' => now()->toIso8601String(),
            ])),
            'proxima_verificacao_em' => $this->prazoDe($pedido),
        ]);

        return back()->with('status', "Protocolo {$dados['protocolo']} registrado no pedido #{$pedido->id}.");
    }

    /**
     * Deadline do pedido contada do PROTOCOLO. Só a estende — protocolar de novo (correção de
     * número, por exemplo) não pode encurtar um prazo já mais longo, nem devolver ao futuro um
     * pedido que o operador acabou de decidir encerrar.
     */
    private function prazoDe(CertidaoPedido $pedido): ?\Illuminate\Support\Carbon
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($pedido->tipo);

        if (! $fonte instanceof \App\Services\Consultas\Contracts\FonteEntregaEmail) {
            return $pedido->proxima_verificacao_em;
        }

        $novo = now()->addDays($fonte->prazoEmailDias());
        $atual = $pedido->proxima_verificacao_em;

        return $atual !== null && $atual->greaterThan($novo) ? $atual : $novo;
    }

    /**
     * Entrega o documento. O PDF é obrigatório: sem ele não há o que arquivar nem o que provar, e
     * finalizar "no escuro" deixaria o cliente com um card concluído e nenhum documento.
     *
     * 🔴 Aceita também pedido que JÁ FALHOU, e isso é de propósito. Documento de origem humana
     * chega quando chega: se o prazo estourou, o dinheiro já voltou ao cliente e o card já disse
     * isso — mas o PDF que chegou depois é dele, foi pago (a DAE saiu do nosso bolso) e recusá-lo
     * aqui deixaria o operador com um documento na mão e nenhuma porta para entregá-lo. O
     * `concluir()` sabe tratar esse caso desde as fontes de cartório: não recobra, avisa o cliente
     * que o documento veio sem custo e registra o prejuízo do nosso lado.
     */
    public function entregar(Request $request, CertidaoPedido $pedido)
    {
        abort_unless(in_array($pedido->tipo, $this->chavesAssistidas(), true), 404);
        abort_unless(
            in_array($pedido->estado, [...CertidaoPedido::ABERTOS, CertidaoPedido::FALHOU], true),
            422,
            'Pedido já entregue.',
        );

        $dados = $request->validate([
            // O vocabulário é o da própria origem (art. 5º da Portaria IEF 114/2017), e não uma
            // simplificação nossa: "positiva com efeitos de negativa" é regularidade, e reduzi-la a
            // "Positiva" marcaria como irregular quem está em dia.
            'status' => ['required', \Illuminate\Validation\Rule::in(
                array_key_exists($pedido->tipo, \App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES)
                    ? ['Negativa', 'Positiva', 'Emitida']
                    : ['Negativa', 'Positiva', 'Positiva com efeitos de negativa']
            )],
            'certidao_codigo' => ['nullable', 'string', 'max:120'],
            'valida_ate' => ['nullable', 'date'],
            'conferencia_tjgo' => \Illuminate\Validation\Rule::when(
                array_key_exists($pedido->tipo, \App\Services\Consultas\Tjgo\CertidoesAssistidas::MODALIDADES), ['required', 'accepted'], ['nullable']),
            // 🔴 O teto vem do ARQUIVADOR, não de um número escolhido aqui. Enquanto o formulário
            // aceitava 20 MB e o `ComprovanteArquivador` cortava em 10, o PDF grande passava pela
            // validação, o arquivamento devolvia `null` — e o pedido era concluído do mesmo jeito:
            // cliente notificado de que a certidão ficou pronta, "Meus Arquivos" sem arquivo
            // nenhum, e o operador convencido de que entregou. Certidão escaneada passa dos 10 MB
            // com facilidade. Recusar na porta, com mensagem, é o único desfecho honesto.
            'arquivo' => [
                'required', 'file', 'mimes:pdf',
                'max:'.intdiv(\App\Services\Consultas\ComprovanteArquivador::tamanhoMaximoDe($pedido->tipo), 1024),
            ],
        ]);

        $negativa = $dados['status'] === 'Emitida' ? null : $dados['status'] !== 'Positiva';

        $this->pedidos->finalizarPorEmail(
            $pedido,
            array_filter([
                'status' => $dados['status'],
                'nada_consta' => $negativa,
                'certidao_codigo' => $dados['certidao_codigo'] ?? ($pedido->correlacao['protocolo'] ?? null),
                'data_validade' => ! empty($dados['valida_ate'])
                    ? \Carbon\Carbon::parse($dados['valida_ate'])->format('d/m/Y')
                    : null,
                'mensagem' => 'Documento emitido pela origem e entregue pelo atendimento.',
            ], fn ($v) => $v !== null),
            (string) file_get_contents($request->file('arquivo')->getRealPath()),
        );

        return back()->with('status', "Pedido #{$pedido->id} entregue ao cliente.");
    }

    /**
     * Reenvia o aviso deste pedido para quem a equipe escolher.
     *
     * 🔴 O automático já saiu na compra (ver `CertidaoPedidoService::avisarEquipeAssistida`). Este
     * existe para o caso que a automação não resolve: **cutucar a pessoa certa**. Quem está de
     * plantão, quem conhece aquele balcão, quem vai ao centro hoje. Sem isso, a fila avisa "a
     * equipe" e ninguém em particular se sente dono — que é como pedido pago dorme no fim de semana.
     *
     * ⚠️ Só admin recebe, e só quem foi marcado na tela. Não há envio para cliente aqui.
     */
    public function avisar(Request $request, CertidaoPedido $pedido)
    {
        abort_unless(in_array($pedido->tipo, $this->chavesAssistidas(), true), 404);

        $dados = $request->validate([
            'destinatarios' => ['required', 'array', 'min:1'],
            'destinatarios.*' => ['integer', 'exists:users,id'],
        ]);

        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($pedido->tipo);

        $destinatarios = \App\Models\User::whereIn('id', $dados['destinatarios'])
            ->where('is_admin', true)
            ->whereNotNull('email')
            ->get();

        if ($destinatarios->isEmpty()) {
            return back()->withErrors(['destinatarios' => 'Nenhum destinatário válido.']);
        }

        \Illuminate\Support\Facades\Notification::send(
            $destinatarios,
            new \App\Notifications\AtendimentoAssistidoPendenteAdmin(
                pedidoId: $pedido->id,
                fonte: NomeFonte::de($pedido->tipo),
                alvo: $pedido->alvo_documento,
                balcao: $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido ? $fonte->balcaoOperador() : '',
                portal: $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido ? $fonte->portalOperador() : '',
                campos: (array) ($pedido->alvo_contexto['operador'] ?? []),
                passos: $fonte instanceof \App\Services\Consultas\Contracts\FonteAtendimentoAssistido ? $fonte->passosOperador() : [],
            ),
        );

        return back()->with('status', 'Aviso enviado para '.$destinatarios->count().' pessoa(s).');
    }
}
