<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\User;
use App\Models\VigilanciaParte;
use App\Services\Monitoramento\TribunalRouter;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\SaldoService;
use App\Support\Documento;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Vigilância da parte: contratação e gestão.
 *
 * ⚠️ A tela declara a **cobertura real** (7 dos 27 tribunais estaduais) ANTES do pagamento. É o
 * requisito bloqueante desta feature: o produto promete detectar o que o usuário não sabe que
 * existe, e quem não sabe que existe também não percebe que não foi avisado. Vender silêncio aqui
 * transformaria um limite conhecido em prejuízo do cliente.
 *
 * Spec: docs/verticais/advocacia/feats/vigilancia-da-parte.md
 */
class VigilanciaController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Por que uma vigilância parou, dito do mesmo jeito na tela e na gaveta do Estúdio. */
    public const MOTIVO_PAUSA = [
        'saldo' => 'Pausada por saldo insuficiente, sem verificação até a recarga.',
        'cobertura' => 'Tribunal indisponível no momento, verificação suspensa até a origem voltar.',
        'documento' => 'Documento inválido para consulta, corrija o cadastro da parte.',
        'cota_plano' => 'Fora da cota do plano, verificação suspensa.',
    ];

    public const FORA_DA_COBERTURA = 'Fora da cobertura atual, não há verificação neste tribunal e grau.';

    public function __construct(
        private VigilanciaPartes $vigilancias,
        private TribunalRouter $router,
        private SaldoService $saldo,
    ) {}

    public function index(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response('Não autenticado', 401)
                : redirect()->route('login');
        }

        $view = 'autenticado.processos.vigilancia';

        $vigilancias = VigilanciaParte::where('user_id', Auth::id())
            ->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)
            ->with(['participante', 'cliente'])
            ->orderByDesc('id')
            ->get();

        if (\Illuminate\Support\Facades\Schema::hasTable('vigilancia_execucoes')) {
            $vigilancias->load('ultimaExecucaoTjsp');
        }

        /*
         * Quantos processos do acervo cada assinatura vigia — contado por (parte, tribunal, grau),
         * que é exatamente o que ela É. Até 2026-09-06 esta tela não tinha link para processo
         * nenhum: o cliente pagava a mensalidade e, para ver o que foi encontrado, saía daqui e
         * filtrava o acervo na mão.
         *
         * UMA query agregada para a tela inteira, não uma por linha: são poucas assinaturas hoje,
         * mas `count()` dentro do laço da view é o N+1 que nasce inocente e cresce com a venda.
         *
         * Zero é resposta legítima e precisa aparecer: vigilância se manifesta pelo SILÊNCIO, e
         * sem o contador "ainda não achou nada" e "está quebrada" ficam indistinguíveis.
         */
        $achados = \App\Models\Processo::query()
            ->where('user_id', Auth::id())
            ->whereNotNull('tribunal')
            ->whereNotNull('grau')
            ->selectRaw('participante_id, cliente_id, tribunal, grau, count(*) as total')
            ->groupBy('participante_id', 'cliente_id', 'tribunal', 'grau')
            ->get()
            ->mapWithKeys(fn ($l) => [
                ($l->participante_id ? 'participante:'.$l->participante_id : 'cliente:'.$l->cliente_id)
                    .'|'.$l->tribunal.'|'.$l->grau => (int) $l->total,
            ]);

        $franquiaPartes = app(\App\Services\Monitoramento\FranquiaPartes::class);
        $limitePartes = $franquiaPartes->limite(Auth::user());
        $usadasPartes = $limitePartes > 0 ? $franquiaPartes->inclusas(Auth::user())->count() : 0;
        $precosPorDestino = $this->precosPorDestino(Auth::user());
        $cobertura = $this->router->coberturaPorDocumento();

        $data = [
            'cobrancaPorVerificacao' => $this->vigilancias->novaCobrancaPorVerificacao(),
            // Detalhe da carteira: os processos mais recentes de cada parte NOS destinos que ela
            // assina, e o preço de cada cadência para CADA assinatura (a troca de frequência
            // mostra o valor antes de confirmar, inclusive a perda da inclusão semanal).
            'processosRecentes' => $this->processosRecentes($vigilancias),
            'precosAssinatura' => $this->precosAssinatura($vigilancias, $precosPorDestino),
            'cotaPartes' => ['limite' => $limitePartes, 'usadas' => $usadasPartes, 'disponiveis' => max(0, $limitePartes - $usadasPartes)],
            'achadosPorVigilancia' => $achados,
            'habilitada' => $this->vigilancias->habilitada(),
            // O preço é o da CADÊNCIA, e a tela mostra a tabela inteira: quem contrata escolhe o
            // ritmo, e é o ritmo que define a mensalidade. Sem desconto de plano em nenhum ponto
            // (a margem é de ~R$ 1,00 — ver CobrancaMonitoramento).
            // Preços do PLANO deste usuário: a linha diária tem degrau (R$ 7 · 6 · 5) e a tela
            // precisa mostrar o que a cobrança vai debitar, não a tabela cheia.
            'cadencias' => $this->vigilancias->cadencias(Auth::user()),
            'cadenciaPadrao' => $this->vigilancias->cadenciaPadrao(),
            'precoMensal' => $this->vigilancias->precoMensal(null, Auth::user()),
            'vigilancias' => $vigilancias,
            // O que JÁ é vigiado, na chave `parte|tribunal|grau`. A tela de lote precisa disso para
            // não cobrar duas vezes na CONTA que mostra ao usuário: sem essa lista, re-selecionar
            // uma parte já vigiada exibiria um total maior do que o que será cobrado.
            'jaVigiadas' => $vigilancias
                ->map(fn (VigilanciaParte $v) => $v->chaveParte().'|'.$v->tribunal.'|'.$v->grau)
                ->values()
                ->all(),
            'loteMax' => VigilanciaPartes::LOTE_MAX,
            // A cobertura é conteúdo da tela, não nota de rodapé. E é a de busca POR DOCUMENTO:
            // a vigilância só sabe consultar por CPF/CNPJ, então tribunal que só atende por número
            // (a unificada da Justiça do Trabalho) não pode aparecer aqui — seria vender uma
            // assinatura mensal incapaz de encontrar qualquer coisa.
            'cobertura' => $cobertura,
            // Destinos que entram na cota semanal do plano. Sem isso a etapa 2 mostrava o preço da
            // tabela (R$ 3,12/mês) e a revisão, R$ 0,00 para a mesma escolha (27/10/2026).
            'elegiveisCota' => $this->elegiveisCota(Auth::user(), $cobertura),
            // UF de cada tribunal coberto: o mapa da revisão pinta por estado.
            'ufsSegmento' => collect($cobertura)->mapWithKeys(fn ($item) => [
                (string) $item['segmento'] => \App\Support\Monitoramento\TribunalCnj::ufs((string) $item['segmento']),
            ])->all(),
            // Preço por DESTINO (`segmento|grau`) e por cadência: desde 2026-09-02 a mensalidade
            // segue a fonte — tribunal de robô próprio custa R$ 0,00 e tem tabela própria
            // (grátis no Corporativo), InfoSimples segue em 7/3/2/1. Um número só para a tela
            // inteira voltaria a cobrar do cliente um custo que não existe naquele tribunal.
            'precosPorDestino' => $precosPorDestino,
            // O plano paga AO CUSTO? A tela precisa saber para DIZER isso: sem a frase, a faixa
            // "grátis a R$ 5,04" parece uma tabela de preços qualquer, quando é o repasse da
            // consulta. É o único benefício do tier que aparece justo na hora de pagar.
            'aoCusto' => app(\App\Services\Monitoramento\PrecoMonitoramento::class)->planoAoCusto(Auth::user()),
            'partes' => $this->partesDisponiveis(),
            'saldo' => $this->saldo->getBalance(Auth::user()),
            // Quanto a vigilância REALMENTE cobrou nos últimos 30 dias. `carteiraMensal` é o
            // compromisso contratado (soma dos `preco_mensal`); este é o que saiu do caixa, e os
            // dois divergem de propósito — assinatura nova ainda não teve ciclo, e vigilância
            // pausada por saldo não cobra o mês em que ficou parada.
            'gastoVigilancia30' => app(\App\Services\Monitoramento\PrecoMonitoramento::class)
                ->gastoUltimos30DiasDe(Auth::user(), 'vigilancia_parte'),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    public function assinar(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'alvo' => ['required', 'string', 'regex:/^(participante|cliente):\d+$/'],
            'tribunal' => ['required', 'string', 'max:8'],
            'grau' => ['nullable', 'integer', 'min:1', 'max:2'],
            // Cadência = preço. Vem da tabela do config, então o `in` é gerado dela — hardcodar a
            // lista aqui faria a validação divergir do preço na primeira mudança comercial.
            'frequencia_dias' => ['nullable', 'integer', Rule::in(array_keys($this->vigilancias->precos()))],
            // Preço que a tela MOSTROU. Opcional (a tela de vigilância não manda), mas quem manda
            // é travado: o botão do card de consulta exibe o valor antes do clique, e a tabela pode
            // mudar entre a prévia e a confirmação — mesma regra do `ProcessosController::monitorar`.
            'preco_confirmado' => ['sometimes', 'numeric', 'min:0'],
        ]);

        [$tipo, $id] = explode(':', $validado['alvo']);

        if (array_key_exists('preco_confirmado', $validado)) {
            $vigente = $this->vigilancias->precoMensal(
                isset($validado['frequencia_dias']) ? (int) $validado['frequencia_dias'] : null,
                Auth::user(),
                $validado['tribunal'],
                (int) ($validado['grau'] ?? 1),
            );

            if (round((float) $validado['preco_confirmado'], 2) !== round($vigente, 2)) {
                return response()->json(['erro' => 'O preço mudou. Confira o valor atualizado antes de confirmar.'], 409);
            }
        }

        try {
            $vigilancia = $this->vigilancias->assinar(
                Auth::user(),
                ['tipo' => $tipo, 'id' => (int) $id],
                $validado['tribunal'],
                (int) ($validado['grau'] ?? 1),
                isset($validado['frequencia_dias']) ? (int) $validado['frequencia_dias'] : null,
            );
        } catch (\RuntimeException $e) {
            // Recusa de negócio (feature desligada, tribunal não coberto, parte sem documento) é
            // 422 com a mensagem — o usuário precisa saber POR QUE não dá, não levar um erro seco.
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $vigilancia->id,
            'parte' => $vigilancia->nomeDaParte(),
            // O valor CRAVADO na linha, sem desconto: é o que a cobrança debita.
            'preco_mensal' => (float) $vigilancia->preco_mensal,
            'por_verificacao' => (bool) $vigilancia->cobranca_por_verificacao,
            'frequencia_dias' => (int) $vigilancia->frequencia_dias,
            'cadencia' => $this->vigilancias->rotuloCadencia((int) $vigilancia->frequencia_dias),
        ]);
    }

    /**
     * Contratação em LOTE: N partes × M destinos (tribunal+grau) num submit.
     *
     * ⚠️ Cada combinação é uma assinatura mensal cheia. Por isso a resposta devolve a conta feita
     * pelo servidor (quantas nasceram, quanto somam, quantas já existiam) em vez de um "ok" — a
     * tela precisa poder confrontar o que prometeu com o que aconteceu, e o usuário precisa ver o
     * valor recorrente que acabou de contratar.
     */
    public function assinarLote(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        if ($request->has('previa_token')) {
            $request->validate(['previa_token' => ['required', 'uuid'], 'aceite' => ['required', 'accepted']]);
            // Teto do lote: o token só existe para a entrada exata que a prévia calculou, então a
            // entrada de parte única do acervo continua sendo de uma parte só.
            $entrada = $this->entradaPrevia($request, VigilanciaPartes::LOTE_MAX);
            try {
                return response()->json(app(\App\Services\Monitoramento\PreviaVigilancia::class)
                    ->confirmar(Auth::user(), $request->string('previa_token')->toString(), $entrada));
            } catch (\RuntimeException $e) {
                return response()->json(['erro' => $e->getMessage()], $e->getCode() === 409 ? 409 : 422);
            }
        }

        $validado = $request->validate([
            'alvos' => ['required', 'array', 'min:1', 'max:'.VigilanciaPartes::LOTE_MAX],
            'alvos.*' => ['string', 'regex:/^(participante|cliente):\d+$/'],
            'destinos' => ['required', 'array', 'min:1', 'max:60'],
            // `segmento|grau` — o mesmo par que a tela oferece (ex.: `8.26|2`).
            'destinos.*' => ['string', 'regex:/^(?:[0-9.]{2,8}\|[12]|TRT(?:[1-9]|1[0-9]|2[0-4])\|1)$/'],
            'frequencia_dias' => ['nullable', 'integer', Rule::in(array_keys($this->vigilancias->precos()))],
        ]);

        $alvos = array_map(function (string $chave) {
            [$tipo, $id] = explode(':', $chave);

            return ['tipo' => $tipo, 'id' => (int) $id];
        }, $validado['alvos']);

        $destinos = array_map(function (string $par) {
            [$tribunal, $grau] = explode('|', $par);

            return ['tribunal' => $tribunal, 'grau' => (int) $grau];
        }, $validado['destinos']);

        try {
            // A aba que vai acompanhar a varredura. Gerada AQUI (e não no cliente) porque é a
            // chave do cache de progresso, e chave de espera vinda do navegador seria endereço
            // escolhido por quem lê. Spec: docs/plataforma/design-system/progresso-card.md
            $tabId = 'vig-'.Str::random(16);

            $r = $this->vigilancias->assinarEmLote(
                Auth::user(),
                $alvos,
                $destinos,
                isset($validado['frequencia_dias']) ? (int) $validado['frequencia_dias'] : null,
                $tabId,
            );
        } catch (\RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json($r + ['saldo' => (float) $this->saldo->getBalance(Auth::user())]);
    }

    /**
     * Estado da varredura de linha de base, para o cartão de espera da tela.
     *
     * O escopo é a PRÓPRIA chave do cache, montada com o id de quem pede: um `tab` de outra pessoa
     * simplesmente não resolve nada, em vez de resolver e depender de um `abort` depois.
     *
     * Spec: docs/plataforma/design-system/progresso-card.md
     */
    public function status(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $tab = (string) $request->query('tab', '');
        $p = $tab === '' ? null : Cache::get('progresso:'.Auth::id().':'.$tab);

        if (! is_array($p)) {
            // TTL de 600 s vencido, ou aba que nunca existiu. A tela trata os dois igual: não há
            // espera para mostrar. Devolver 404 faria o JS pintar erro onde só houve o tempo passar.
            return response()->json(['estado' => 'ausente']);
        }

        $total = (int) ($p['total_vigilancias'] ?? 0);
        $feitos = (int) ($p['vigilancias_feitas'] ?? 0);

        return response()->json([
            'estado' => (string) ($p['status'] ?? 'processando'),
            'feitos' => $feitos,
            'total' => $total,
            'unidade' => 'partes',
            'mensagem' => (string) ($p['mensagem'] ?? ''),
            'progresso' => (int) ($p['progresso'] ?? 0),
            'achados' => (int) ($p['achados'] ?? 0),
            // Medido no SERVIDOR: é o que permite ao contador estimar o que falta em vez de só
            // contar. Relógio de navegador erra por fuso e por máquina atrasada.
            'decorrido' => max(0, now()->timestamp - (int) ($p['iniciado_em'] ?? now()->timestamp)),
        ]);
    }

    /**
     * Troca a cadência (e a mensalidade) de uma vigilância viva.
     *
     * Ação própria em vez de "cancele e assine de novo": reassinar cobraria um ciclo inteiro na
     * hora e apagaria a linha de base do acervo — quem quer pagar menos pagaria mais para chegar
     * lá, e voltaria a receber alerta de processo que já conhecia.
     */
    public function cadencia(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $validado = $request->validate([
            'frequencia_dias' => ['required', 'integer', Rule::in(array_keys($this->vigilancias->precos()))],
        ]);

        $vigilancia = VigilanciaParte::where('user_id', Auth::id())->findOrFail($id);

        try {
            $this->vigilancias->alterarCadencia($vigilancia, (int) $validado['frequencia_dias']);
        } catch (\RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $vigilancia->id,
            'frequencia_dias' => (int) $vigilancia->frequencia_dias,
            'cadencia' => $this->vigilancias->rotuloCadencia((int) $vigilancia->frequencia_dias),
            'preco_mensal' => (float) $vigilancia->preco_mensal,
            'por_verificacao' => (bool) $vigilancia->cobranca_por_verificacao,
            'preco_verificacao' => $vigilancia->cobranca_por_verificacao && ! $vigilancia->inclusa_plano
                ? $this->vigilancias->precoPorVerificacao($vigilancia->user, $vigilancia->tribunal, $vigilancia->grau, $vigilancia->documento()) : 0.0,
            // O ciclo corrente foi entregue no ritmo antigo e não é refeito: a tela precisa poder
            // dizer isso, senão a troca parece uma cobrança nova que não aconteceu.
            'vigente_ate' => $vigilancia->cobrado_ate?->toIso8601String(),
        ]);
    }

    /** Uma vigilância aberta na gaveta do Estúdio, com o preço de cada frequência antes da troca. */
    public function detalhe(int $id)
    {
        $user = Auth::user();
        $v = VigilanciaParte::where('user_id', $user->id)->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)
            ->with(['participante', 'cliente'])->findOrFail($id);
        if (\Illuminate\Support\Facades\Schema::hasTable('vigilancia_execucoes')) {
            $v->load('ultimaExecucaoTjsp');
        }
        $tjsp = app(\App\Services\Monitoramento\EstadoVigilanciaTjsp::class)->apresentar($v);
        $coberta = $this->router->cobreDestinoPorDocumento($v->tribunal, (int) $v->grau);
        $pausada = $v->pausada_motivo !== null || $v->status === VigilanciaParte::STATUS_PAUSADA;
        $documento = (string) $v->documento();
        $destino = $v->tribunal.'|'.$v->grau;
        $precos = $this->precosAssinatura(collect([$v]), [$destino => $this->vigilancias->precos($user, $v->tribunal, (int) $v->grau)])[$v->id] ?? [];

        return response()->json([
            'id' => $v->id,
            'parte' => $v->nomeDaParte(),
            'documento' => $documento === '' ? null : Documento::formatar($documento),
            'pessoa' => Documento::ehCpf($documento) ? 'PF' : 'PJ',
            'destino' => \App\Support\Monitoramento\TribunalCnj::sigla($v->tribunal).', '.$v->grau.'º Grau',
            'situacao' => match (true) {
                $pausada => 'Pausada', ! $coberta => 'Sem Cobertura', default => 'Ativa',
            },
            'aviso' => match (true) {
                $pausada => self::MOTIVO_PAUSA[$v->pausada_motivo] ?? 'Pausada, sem verificação no momento.',
                ! $coberta => self::FORA_DA_COBERTURA,
                default => $tjsp['aviso'] ?? null,
            },
            'acervos' => array_map(fn ($a) => ['nome' => $a['rotulo'], 'texto' => $a['texto']], $tjsp['acervos'] ?? []),
            'ultima' => $v->ultima_varredura_em?->toIso8601String(),
            'frequencia_dias' => (int) $v->frequencia_dias,
            'inclusa' => (bool) $v->inclusa_plano,
            'por_verificacao' => (bool) $v->cobranca_por_verificacao,
            'frequencias' => array_map(fn ($dias, $preco) => [
                'dias' => $dias, 'nome' => $this->vigilancias->rotuloCadencia($dias),
                'verificacoes' => $this->vigilancias->verificacoesNoMes($dias), 'preco' => $preco,
            ], array_keys($precos), $precos),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function cancelar(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['erro' => 'Não autenticado'], 401);
        }

        $vigilancia = VigilanciaParte::where('user_id', Auth::id())->findOrFail($id);

        $this->vigilancias->cancelar($vigilancia);

        return response()->json(['cancelada' => true]);
    }

    /**
     * Partes que PODEM ser vigiadas: as que têm documento.
     *
     * Parte sem CPF/CNPJ não entra na lista em vez de entrar e falhar no submit — oferecer o que
     * não funciona é o mesmo erro de oferecer filtro sem resultado.
     *
     * @return list<array{chave:string,nome:string,documento:string}>
     */
    /**
     * Tabela `destino => [cadência => R$/mês]` para a tela de contratação.
     *
     * A chave é a mesma que o checkbox e o `jaVigiadas` usam (`segmento|grau`), porque o total do
     * lote é somado no navegador: sem o mapa, o JS multiplicaria a quantidade por um preço único e
     * mostraria um total que a cobrança não confirma.
     *
     * @return array<string, array<int, float>>
     */
    public function opcoesAcervo(Request $request)
    {
        abort_unless(Auth::check(), 401);
        $request->validate(['alvo' => ['nullable', 'regex:/^(participante|cliente):\d+$/']]);
        $partes = $this->partesDisponiveis();
        $alvo = $request->query('alvo');
        if ($alvo) {
            abort_unless(collect($partes)->contains('chave', $alvo), 404);
        }
        $destinos = [];
        foreach ($this->router->coberturaPorDocumento() as $item) {
            foreach ($item['graus'] as $grau) {
                if ($alvo) {
                    [$tipo, $id] = explode(':', $alvo);
                    try {
                        $this->vigilancias->validarParteDestino(Auth::user(), ['tipo' => $tipo, 'id' => (int) $id], $item['segmento'], (int) $grau);
                    } catch (\RuntimeException) {
                        continue;
                    }
                }
                $destinos[] = ['chave' => $item['segmento'].'|'.$grau,
                    'rotulo' => \App\Support\Monitoramento\TribunalCnj::sigla($item['segmento']).' · '.$grau.'º grau'];
            }
        }
        $franquia = app(\App\Services\Monitoramento\FranquiaPartes::class);

        return response()->json(['habilitada' => $this->vigilancias->habilitada(), 'partes' => $partes,
            'cadencias' => $this->vigilancias->cadencias(Auth::user()), 'padrao' => $this->vigilancias->cadenciaPadrao(),
            'destinos' => $destinos, 'cota' => ['limite' => $franquia->limite(Auth::user()), 'disponiveis' => $franquia->restante(Auth::user())],
            'existentes' => VigilanciaParte::where('user_id', Auth::id())->where('status', '!=', VigilanciaParte::STATUS_CANCELADA)
                ->get()->map(fn ($v) => $v->chaveParte().'|'.$v->tribunal.'|'.$v->grau)->values()]);
    }

    public function previaAcervo(Request $request)
    {
        abort_unless(Auth::check(), 401);
        $entrada = $this->entradaPrevia($request);
        try {
            return response()->json(app(\App\Services\Monitoramento\PreviaVigilancia::class)->emitir(Auth::user(), $entrada));
        } catch (\RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    /**
     * Revisão do lote da tela de vigilância: partes × destinos, com inclusão na cota, preço efetivo
     * e recusas calculados no servidor. Não escreve nada; a ativação exige o token desta resposta.
     */
    public function previa(Request $request)
    {
        abort_unless(Auth::check(), 401);
        $entrada = $this->entradaPrevia($request, VigilanciaPartes::LOTE_MAX);
        try {
            return response()->json(app(\App\Services\Monitoramento\PreviaVigilancia::class)->emitir(Auth::user(), $entrada));
        } catch (\RuntimeException $e) {
            return response()->json(['erro' => $e->getMessage()], 422);
        }
    }

    public function reciboAcervo(Request $request)
    {
        abort_unless(Auth::check(), 401);
        $request->validate(['token' => ['required', 'uuid']]);
        $resultado = app(\App\Services\Monitoramento\PreviaVigilancia::class)->recibo(Auth::user(), $request->string('token')->toString());

        return response()->json($resultado ?? ['estado' => 'nao_confirmado'], $resultado ? 200 : 202);
    }

    private function entradaPrevia(Request $request, int $maxAlvos = 1): array
    {
        $r = $request->validate([
            'alvos' => ['required', 'array', 'min:1', 'max:'.$maxAlvos],
            'alvos.*' => ['required', 'string', 'regex:/^(participante|cliente):\d+$/'],
            'destinos' => ['required', 'array', 'min:1', 'max:60'],
            'destinos.*' => ['required', 'string', 'distinct', 'regex:/^(?:[0-9.]{2,8}\|[12]|TRT(?:[1-9]|1[0-9]|2[0-4])\|1)$/'],
            'frequencia_dias' => ['required', 'integer', Rule::in(array_keys($this->vigilancias->precos()))],
        ]);
        $r['frequencia_dias'] = (int) $r['frequencia_dias'];

        return $r;
    }

    /**
     * `segmento|grau` => entra na cota semanal do plano (custo da combinação dentro do teto).
     *
     * Estimativa SEM o documento da parte: o custo pode variar com ele, então a revisão no
     * servidor (`PreviaVigilancia`) continua sendo quem decide a inclusão de cada combinação.
     *
     * @param  list<array<string, mixed>>  $cobertura
     * @return array<string, bool>
     */
    private function elegiveisCota(User $user, array $cobertura): array
    {
        $franquia = app(\App\Services\Monitoramento\FranquiaPartes::class);
        if ($franquia->limite($user) <= 0) {
            return [];
        }

        $mapa = [];
        foreach ($cobertura as $item) {
            foreach ($item['graus'] as $grau) {
                // Qualquer cadência de 7 dias ou mais vale; 7 é a mais curta que a cota aceita.
                $mapa[$item['segmento'].'|'.$grau] = $franquia->destinoElegivel($user, (string) $item['segmento'], (int) $grau, 7);
            }
        }

        return $mapa;
    }

    private function precosPorDestino(User $user): array
    {
        $mapa = [];

        foreach ($this->router->coberturaPorDocumento() as $item) {
            foreach ($item['graus'] as $grau) {
                $mapa[$item['segmento'].'|'.$grau] = $this->vigilancias->precos(
                    $user,
                    (string) $item['segmento'],
                    (int) $grau,
                );
            }
        }

        return $mapa;
    }

    /**
     * Até 5 processos mais recentes por parte, só nos (tribunal, grau) que ela assina — o recorte
     * da própria vigilância. Uma query para a carteira inteira (janela por parte), não uma por item.
     * É o ACERVO: inclui processo que chegou por outro caminho (OAB, cadastro por número), e a tela
     * diz isso em vez de atribuir tudo à vigilância.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function processosRecentes(\Illuminate\Support\Collection $vigilancias): array
    {
        if ($vigilancias->isEmpty()) {
            return [];
        }

        $chave = "case when participante_id is not null then 'participante:' || participante_id else 'cliente:' || cliente_id end";

        // Mesma atribuição do contador `achados` do index: participante primeiro, cliente só sem ele.
        $linhas = \App\Models\Processo::query()
            ->where('user_id', Auth::id())
            ->where(function ($q) use ($vigilancias) {
                foreach ($vigilancias as $v) {
                    $q->orWhere(fn ($p) => ($v->participante_id
                        ? $p->where('participante_id', $v->participante_id)
                        : $p->whereNull('participante_id')->where('cliente_id', $v->cliente_id))
                        ->where('tribunal', $v->tribunal)->where('grau', $v->grau));
                }
            })
            ->selectRaw("id, numero_cnj, numero_formatado, tribunal, grau, classe, assunto, primeira_vez_em, monitorado, {$chave} as parte_chave, "
                ."row_number() over (partition by {$chave} order by primeira_vez_em desc nulls last, id desc) as ordem");

        $assinados = $vigilancias->map(fn (VigilanciaParte $v) => $v->chaveParte().'|'.$v->tribunal.'|'.$v->grau)->flip();
        $mapa = [];

        foreach (\Illuminate\Support\Facades\DB::query()->fromSub($linhas, 'p')->where('ordem', '<=', 5)->orderBy('ordem')->get() as $p) {
            // A janela corre sobre os pares da carteira inteira; aqui fica só o par desta parte.
            if (! $assinados->has($p->parte_chave.'|'.$p->tribunal.'|'.$p->grau)) {
                continue;
            }

            $mapa[$p->parte_chave][] = [
                'id' => (int) $p->id,
                'numero' => $p->numero_formatado ?: $p->numero_cnj,
                'destino' => \App\Support\Monitoramento\TribunalCnj::sigla($p->tribunal).' · '.$p->grau.'º grau',
                'classe' => $p->classe,
                'assunto' => $p->assunto,
                'desde' => $p->primeira_vez_em ? \Illuminate\Support\Carbon::parse($p->primeira_vez_em) : null,
                'monitorado' => (bool) $p->monitorado,
            ];
        }

        return $mapa;
    }

    /**
     * `id => [dias => R$/mês]` de cada assinatura viva: o mesmo cálculo de `alterarCadencia`.
     * Incluída no plano continua grátis só em cadência semanal ou mais espaçada e em destino
     * elegível; abaixo disso vale a tabela do destino.
     *
     * @param  array<string, array<int, float>>  $precosPorDestino
     * @return array<int, array<int, float>>
     */
    private function precosAssinatura(\Illuminate\Support\Collection $vigilancias, array $precosPorDestino): array
    {
        $franquia = app(\App\Services\Monitoramento\FranquiaPartes::class);
        $mapa = [];

        foreach ($vigilancias as $v) {
            $tabela = $v->cobranca_por_verificacao
                ? ($precosPorDestino[$v->tribunal.'|'.$v->grau] ?? [])
                : $this->vigilancias->precosLegados(Auth::user(), (string) $v->tribunal, (int) $v->grau);
            $elegivel = $v->inclusa_plano
                && $franquia->destinoElegivel(Auth::user(), (string) $v->tribunal, (int) $v->grau, 7, $v->documento());

            foreach ($tabela as $dias => $valor) {
                $mapa[$v->id][(int) $dias] = $elegivel && (int) $dias >= 7 ? 0.0 : (float) $valor;
            }
        }

        return $mapa;
    }

    private function partesDisponiveis(): array
    {
        $itens = [];

        // `clientes` tem `nome`; `participantes` NÃO. Selecionar coluna inexistente derruba a
        // query inteira e a tela toda.
        $fontes = [
            ['participante', Participante::class, ['id', 'documento', 'razao_social']],
            ['cliente', Cliente::class, ['id', 'documento', 'razao_social', 'nome', 'nome_fantasia', 'tipo_pessoa']],
        ];

        foreach ($fontes as [$tipo, $modelo, $colunas]) {
            foreach ($modelo::where('user_id', Auth::id())->get($colunas) as $parte) {
                $documento = Documento::normalizar((string) $parte->documento);

                if ($documento === '') {
                    continue;
                }

                $itens[] = [
                    'chave' => $tipo.':'.$parte->id,
                    'nome' => $parte instanceof Cliente ? $parte->nomeExibicao() : trim((string) ($parte->razao_social ?: $documento)),
                    'documento' => $documento,
                    'documento_formatado' => Documento::formatar($documento),
                    'tipo' => $tipo === 'cliente' ? 'Cliente' : 'Participante',
                ];
            }
        }

        usort($itens, fn ($a, $b) => strcmp($a['nome'], $b['nome']));

        return $itens;
    }
}
