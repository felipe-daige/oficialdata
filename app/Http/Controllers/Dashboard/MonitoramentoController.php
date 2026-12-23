<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Certidao;
use App\Models\Cliente;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteGrupo;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\MonitoramentoEstudio;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\PricingCatalogService;
use App\Services\SaldoService;
use App\Support\AccountContext;
use App\Support\CertidaoBadge;
use App\Support\CndFederal;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\FrequenciaMonitoramento;
use App\Support\Monitoramento\RenovacaoCertidao;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class MonitoramentoController extends Controller
{
    use RespondeAjax;

    private const AUTH_VIEW_PREFIX = 'autenticado.monitoramento.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        protected SaldoService $saldoService,
        protected PricingCatalogService $pricingCatalogService,
        protected EntitlementService $entitlements,
    ) {}

    /**
     * Página instrucional com detalhes dos planos de consulta.
     */
    public function planos(Request $request)
    {
        $planosView = self::AUTH_VIEW_PREFIX.'planos';

        if (! view()->exists($planosView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();

        $data = [
            'saldoReais' => ($this->saldoService->getBalance($user)),
            'planos' => MonitoramentoPlano::ativos(),
            'hasMadeFirstPurchase' => $this->pricingCatalogService->userHasFirstPurchase($user),
            'firstPurchaseLockedProducts' => $this->pricingCatalogService->getFirstPurchaseLockedProducts(),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($planosView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $planosView,
        ], $data));
    }

    /**
     * Histórico de consultas realizadas.
     */
    public function historico(Request $request)
    {
        $historicoView = self::AUTH_VIEW_PREFIX.'historico';

        if (! view()->exists($historicoView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'tipo' => 'nullable|in:avulso,assinatura',
            'status' => 'nullable|in:sucesso,pendente,processando,erro',
        ]);
        $query = MonitoramentoConsulta::where('user_id', $userId);
        if ($busca = trim($filtros['busca'] ?? '')) {
            $query->where(function ($q) use ($busca) {
                $q->whereHas('participante', fn ($alvo) => \App\Services\Consultas\BuscaHistorico::campos($alvo, ['razao_social', 'nome_fantasia', 'documento'], $busca))
                    ->orWhereHas('cliente', fn ($alvo) => \App\Services\Consultas\BuscaHistorico::campos($alvo, ['nome', 'razao_social', 'nome_fantasia', 'documento'], $busca));
            });
        }
        foreach (['tipo', 'status'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }
        $totalConsultas = (clone $query)->count();
        $consultasSucesso = (clone $query)->where('status', 'sucesso')->count();
        $totalCreditos = (clone $query)->sum('creditos_cobrados');
        $consultas = $query
            ->with(['participante', 'cliente', 'plano', 'assinatura'])
            ->orderBy('created_at', 'desc')
            ->orderByDesc('id')
            ->paginate(20)->withQueryString();

        $data = [
            'consultas' => $consultas,
            'filtros' => $filtros,
            'totalConsultas' => $totalConsultas,
            'totalCreditos' => $totalCreditos,
            'taxaSucesso' => $totalConsultas ? round($consultasSucesso * 100 / $totalConsultas) : 0,
            'saldoReais' => ($this->saldoService->getBalance($user)),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($historicoView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $historicoView,
        ], $data));
    }

    /**
     * Painel de monitoramento — a tela do produto, em `/app/monitoramento` desde 2026-08-17.
     *
     * Abre pela fila de trabalho (`PrecisaDeVoce`: piora no último ciclo · certidão a vencer ·
     * pausado) e só depois lista a carteira, o freio de consumo e os grupos. Até aqui era uma
     * tabela de assinaturas com a data da próxima execução: o motor detectava a piora, mandava o
     * alerta e a tela não dizia nada. Gestão de grupos embutida (substituiu a antiga view /grupos).
     */
    public function painel(Request $request)
    {
        $estudio = $request->boolean('estudio');
        if ($estudio) {
            app(EstudioController::class)->conta();
        }
        $painelView = self::AUTH_VIEW_PREFIX.'painel';

        if (! view()->exists($painelView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();

        // Cap e consumo do ciclo calculados 1x fora do map — monitoramentoCapEstourado
        // re-consultaria subscription + SUM(credit_transactions) por assinatura (N+1).
        $capConsumo = $this->entitlements->consumptionCap($user);
        $consumoCiclo = $this->entitlements->consumoMonitoramentoNoCiclo($user);
        $fimCiclo = $estudio ? null : $this->entitlements->fimCicloMonitoramento($user);

        $modelos = MonitoramentoAssinatura::with([
            'participante:id,documento,razao_social,nome_fantasia',
            'cliente:id,documento,razao_social,nome',
            'grupo' => fn ($q) => $q->select('id', 'nome')->withCount([
                'participantes as membros_cnpj' => fn ($q) => $q->somenteCnpj(),
            ]),
            'plano',
        ])
            ->where('user_id', $user->id)
            ->whereIn('status', ['ativo', 'pausado'])
            ->orderByDesc('created_at')
            ->get();

        // A fila de trabalho da tela. Roda ANTES do map porque o rank de urgência que ela devolve
        // é o que ordena a lista de monitorados — apontar "a Alfa piorou" no topo e deixar a Alfa
        // na 14ª linha, ordenada por data de criação, obriga o usuário a procurar o que a tela
        // acabou de apontar.
        $precisaDeVoce = app(\App\Services\Monitoramento\PrecisaDeVoce::class)->montar($modelos);

        // Inclui erros e ignora execuções ainda sem data. A fila de atenção usa outro critério.
        $ultimas = $modelos->isEmpty() ? collect() : MonitoramentoConsulta::query()
            ->where('user_id', $user->id)->whereIntegerInRaw('assinatura_id', $modelos->modelKeys())
            ->whereNotNull('executado_em')->distinct('assinatura_id')
            ->orderBy('assinatura_id')->orderByDesc('executado_em')->orderByDesc('id')
            ->get(['assinatura_id', 'executado_em', 'situacao_geral', 'status', 'consulta_lote_id'])
            ->keyBy('assinatura_id');
        $certidoes = app(RenovacaoCertidao::class)->daCarteira($user->id, $modelos);
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $freqMinDias = $this->entitlements->frequenciaMinimaMonitoramento($user);
        $estimativa = $estudio ? app(PrecoMonitoramento::class) : null;
        $precos = [];
        $assinaturas = $modelos
            ->map(function (MonitoramentoAssinatura $a) use ($user, $fimCiclo, $capConsumo, $consumoCiclo, $precisaDeVoce, $ultimas, $certidoes, $catalogo, $freqMinDias, $estimativa, &$precos) {
                $ultima = $ultimas->get($a->id);
                $alvo = $a->alvo();
                $fontesSelecionadas = $a->usaAlaCarte()
                    ? $a->fontesSelecionadas()
                    : ($a->plano?->resolvedConsultasIncluidas() ?? []);
                $fontesAtivas = $a->usaAlaCarte() ? $a->fontesDoCiclo() : $fontesSelecionadas;
                $fontesNomes = $a->usaAlaCarte()
                    ? array_map(fn (string $chave) => \App\Support\NomeFonte::de($chave), $fontesSelecionadas)
                    : \App\Support\Monitoramento\PlanoConsultaLabels::paraConsultas($fontesSelecionadas);
                $fontesPausadas = $a->usaAlaCarte()
                    ? array_values(array_diff($fontesSelecionadas, $fontesAtivas))
                    : [];
                $a->setRelation('user', $user);
                $membros = $a->grupo_id ? (int) $a->grupo?->membros_cnpj : null;
                // O custo unitário só depende da conta, do plano ou da seleção ATIVA (já filtrada pela finalidade).
                $chave = $a->usaAlaCarte() ? 'fontes:'.json_encode($fontesAtivas) : 'plano:'.$a->plano_id;
                $precos[$chave] ??= $a->custoUnitarioCiclo($catalogo);
                $custoCiclo = round(($membros ?? 1) * $precos[$chave], 2);

                return [
                    'id' => $a->id,
                    'alvo_tipo' => $a->alvoTipo(),
                    // Junta as renovações do mesmo alvo numa ficha ({@see fichasDaCarteira()}).
                    'alvo_chave' => $a->grupo_id ? null : ($a->cliente_id ? 'cliente:'.$a->cliente_id : 'participante:'.$a->participante_id),
                    'renovacao' => $a->ehRenovacao() ? $this->linhaDeRenovacao($a, $certidoes[$a->id] ?? null) : null,
                    'alvo_nome' => $a->grupo_id
                        ? $a->nomeDoAlvo()
                        : (string) ($alvo?->razao_social ?? $alvo?->nome ?? $alvo?->nome_fantasia ?? 'Sem nome informado'),
                    // 0 piorou · 1 certidão vencendo · 2 pausado · 3 quieto — a mesma ordem dos
                    // blocos acima, para a lista não contrariar a fila de trabalho.
                    'urgencia' => $precisaDeVoce['urgencia'][$a->id] ?? 3,
                    'alvo_doc' => $a->grupo_id ? null : \App\Support\Documento::formatar((string) ($alvo?->documento ?? '')),
                    'membros' => $membros,
                    'plano_nome' => $a->plano?->nome
                        ?? ($a->usaAlaCarte() ? count($a->fontesSelecionadas()).' consulta(s) selecionada(s)' : null),
                    // A tela anterior escondia a informação central atrás de "N consultas
                    // selecionadas". A ficha precisa nomear, uma por uma, as verificações que
                    // serão repetidas — e separar as que ficaram temporariamente fora do ciclo.
                    'fontes' => array_values($fontesNomes),
                    'fontes_total' => count($fontesNomes),
                    'fontes_pausadas' => array_map(
                        fn (string $chave) => \App\Support\NomeFonte::de($chave),
                        $fontesPausadas,
                    ),
                    'frequencia' => $a->frequencia,
                    'modo' => $a->modo,
                    // Nunca exponha o código técnico (`diario`, `semanal`...) na interface.
                    // O rótulo concorda com "Frequência" e mantém capitalização consistente.
                    'frequencia_label' => $a->ehRenovacao()
                        ? 'Renova pela validade'
                        : FrequenciaMonitoramento::rotuloCadencia($a->frequencia),
                    // Piso de cadência DESTA assinatura: o cadastral gratuito é mensal e ponto;
                    // o pago responde ao teto do plano. Vai por linha (e não uma vez para a tela)
                    // porque a mesma conta pode ter uma assinatura gratuita e uma paga, e um
                    // seletor que oferecesse "Diária" na gratuita só serviria para levar um 403.
                    'frequencia_min_dias' => $this->ehProdutoGratuito($a) ? 30 : $freqMinDias,
                    'status' => $a->status,
                    'pausada_motivo' => $a->pausada_motivo,
                    // Derivado, zero coluna: ativa + vencida + freio seguraria o disparo agora.
                    'aguardando_ciclo' => $a->status === 'ativo'
                        && $a->proxima_execucao_em?->isPast()
                        && $capConsumo > 0
                        && ($consumoCiclo + max(0, $custoCiclo)) > $capConsumo,
                    // Vai disparar (e gastar) dentro do ciclo de consumo corrente? Alimenta a projeção.
                    'vence_no_ciclo' => $fimCiclo !== null && $a->status === 'ativo'
                        && $a->proxima_execucao_em !== null
                        && $a->proxima_execucao_em->lt($fimCiclo),
                    'custo_ciclo' => $custoCiclo,
                    // Estimativa mensal: ciclos que cabem em 30 dias × custo do ciclo.
                    'custo_mes' => round($custoCiclo * ($estimativa && ! $a->ehRenovacao()
                        ? $estimativa->varredurasPorMes($a->frequencia_dias)
                        : 30 / max(1, (int) $a->frequencia_dias)), 2),
                    'frequencia_dias' => max(1, (int) $a->frequencia_dias),
                    'ultima' => $ultima ? [
                        'executado_em' => $ultima->executado_em?->format('d/m/Y H:i'),
                        'data' => $ultima->executado_em?->format('d/m/Y'),
                        // Quantos dias FAZ. A tela dizia só a data absoluta, e "13/09/2026" não
                        // responde a pergunta que o usuário faz olhando a linha ("está fresco?").
                        'dias' => $ultima->executado_em
                            ? (int) $ultima->executado_em->copy()->startOfDay()->diffInDays(now()->startOfDay())
                            : null,
                        'situacao' => $ultima->situacao_geral,
                        'status' => $ultima->status,
                        'lote_id' => $ultima->consulta_lote_id,
                    ] : null,
                    'proxima_em' => $a->proxima_execucao_em?->format('d/m/Y'),
                    // Negativo = venceu e ainda não rodou; 0 = hoje. Alimenta o "em N dias" e a
                    // barra de cadência da linha (quanto do intervalo já correu).
                    'proxima_dias' => $a->proxima_execucao_em
                        ? (int) now()->startOfDay()->diffInDays($a->proxima_execucao_em->copy()->startOfDay(), false)
                        : null,
                ];
            })
            // `sortBy` estável: dentro do mesmo rank a ordem por data de criação (desc) do query
            // acima é preservada, então o monitorado novo continua no topo dos quietos.
            ->sortBy('urgencia')
            ->values();
        $fichas = $this->fichasDaCarteira($assinaturas);

        if ($estudio) {
            $data = app(MonitoramentoEstudio::class)->painel(
                $user->id, app(AccountContext::class)->actor()->id, $modelos, $fichas, $certidoes, $capConsumo,
            ) + compact('assinaturas', 'precisaDeVoce', 'consumoCiclo');

            // Planos exibem atributos agrupados, enquanto o avulso já guarda chaves de fontes.
            $painel = app(EstudioController::class);
            $cadastro = app(\App\Services\Consultas\Fontes\CadastroFonte::class)->fornece();
            $porRotulo = array_flip(\App\Support\Monitoramento\PlanoConsultaLabels::mapa());
            $porId = $modelos->keyBy('id');
            $marcas = [];
            foreach ($assinaturas as $linha) {
                $modelo = $porId[$linha['id']];
                $chaves = $modelo->usaAlaCarte()
                    ? array_values($modelo->fontesSelecionadas())
                    : array_map(fn ($nome) => $porRotulo[$nome], $linha['fontes']);
                $data['marcasPorId'][$linha['id']] = [];
                foreach ($chaves as $chave) {
                    if (! $modelo->usaAlaCarte() && in_array($chave, $cadastro, true)) {
                        $chave = 'cadastro';
                    }
                    $marcas[$chave] ??= $painel->marcaFonte($catalogo, $chave);
                    $data['marcasPorId'][$linha['id']][] = $marcas[$chave];
                }
            }

            return response()->view('autenticado.investigacao.monitoramento', $data)->header('Cache-Control', 'private, no-store');
        }

        $grupos = ParticipanteGrupo::doUsuario($user->id)
            ->withCount('participantes')
            ->orderBy('nome')
            ->get();
        $gruposMonitorados = MonitoramentoAssinatura::where('user_id', $user->id)
            ->whereIn('status', ['ativo', 'pausado'])
            ->whereNotNull('grupo_id')->pluck('grupo_id')->all();

        $planos = MonitoramentoPlano::all()
            ->filter(fn ($p) => (bool) $p->is_active)
            ->sortBy('custo_creditos')->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nome' => $p->nome,
                'custo' => round((float) $p->custo_creditos, 2),
                'gratuito' => (bool) $p->is_gratuito || (float) $p->custo_creditos <= 0,
                'fontes' => null,
            ])
            ->all();

        // Opções à la carte (migração por-fonte, backward-compat): os kits fiscais do sistema
        // aparecem no MESMO seletor, mas submetem como `fontes[]` (plano_id null). Só os PAGOS —
        // o monitor cadastral grátis segue no plano Gratuito legado.
        foreach ($catalogo->kits($user->id) as $kit) {
            if (($kit['preco_total'] ?? 0) <= 0 || empty($kit['fontes'])) {
                continue;
            }
            $planos[] = [
                'id' => 'alacarte:'.$kit['slug'],
                'nome' => $kit['nome'],
                'custo' => round((float) $kit['preco_total'], 2),
                'gratuito' => false,
                'fontes' => array_values($kit['fontes']),
            ];
        }

        $data = [
            'assinaturas' => $assinaturas,
            'fichas' => $fichas,
            'precisaDeVoce' => $precisaDeVoce,
            'grupos' => $grupos,
            'gruposMonitorados' => $gruposMonitorados,
            'planos' => $planos,
            'saldoReais' => ($this->saldoService->getBalance($user)),
            // Apenas o produto gratuito restringe a recorrência a 30 dias; produtos pagos
            // podem usar qualquer frequência disponível enquanto houver saldo.
            'freqMinDias' => $freqMinDias,
            // Compatibilidade com a view antiga. Os planos comerciais não impõem teto de CNPJs.
            'reconciliacaoDowngrade' => $this->entitlements->excedeLimiteMonitoramento($user),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($painelView, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $painelView], $data));
    }

    /**
     * Endpoint legado de reconciliação. Sem limite comercial de monitorados, ele responde sem
     * alterar assinaturas; isso também impede que um cliente antigo pause monitoramentos ao
     * reenviar uma requisição guardada pelo navegador.
     */
    public function reconciliarLimite(Request $request)
    {
        $user = Auth::user();
        if ($user === null) {
            return response()->json(['success' => false, 'error' => 'Não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $dados = $request->validate([
            'manter' => ['present', 'array'],
            'manter.*' => ['integer'],
        ]);

        $limite = $this->entitlements->limiteCnpjsMonitorados($user);
        $manter = array_values(array_unique(array_map('intval', $dados['manter'])));

        if ($limite === null) {
            return response()->json([
                'success' => true,
                'mensagem' => 'Seu plano não limita a quantidade de CNPJs monitorados; o saldo é o limite de uso.',
                'ocupados' => $this->entitlements->cnpjsMonitoradosOcupados($user),
            ]);
        }

        if (count($manter) > $limite) {
            return response()->json([
                'success' => false,
                'error' => "Seu plano permite manter até {$limite} CNPJ(s) monitorado(s). Selecione no máximo {$limite}.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        DB::transaction(function () use ($user, $manter) {
            $assinaturas = MonitoramentoAssinatura::where('user_id', $user->id)
                ->whereIn('status', ['ativo', 'pausado'])
                ->lockForUpdate()
                ->get();

            foreach ($assinaturas as $assinatura) {
                if (in_array((int) $assinatura->id, $manter, true)) {
                    // Mantidos: reativa se estavam pausados por downgrade; ativos ficam como estão.
                    if ($assinatura->pausada_motivo === MonitoramentoAssinatura::MOTIVO_DOWNGRADE) {
                        $assinatura->reativar();
                    }
                } else {
                    // Excedente: pausa automática por downgrade (preserva dados, libera slot).
                    $assinatura->pausar(MonitoramentoAssinatura::MOTIVO_DOWNGRADE);
                }
            }
        });

        return response()->json([
            'success' => true,
            'mensagem' => 'Monitoramentos reconciliados com o plano atual.',
            'ocupados' => $this->entitlements->cnpjsMonitoradosOcupados($user),
        ]);
    }

    /**
     * Detalhes de uma consulta específica (retorna JSON).
     */
    public function consultaDetalhes(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $consulta = MonitoramentoConsulta::where('id', $id)
            ->where('user_id', $user->id)
            ->with(['participante', 'plano'])
            ->first();

        if (! $consulta) {
            return response()->json([
                'success' => false,
                'message' => 'Consulta não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        $resultado = $consulta->resultado ?? [
            'cnpj' => $consulta->participante?->documento,
            'razao_social' => $consulta->participante?->razao_social,
            'situacao_cadastral' => $consulta->participante?->situacao_cadastral,
            'regime_tributario' => $consulta->participante?->regime_tributario,
            'detalhes' => [],
        ];

        if (is_array($resultado) && isset($resultado['detalhes']['cnd_federal'])) {
            $analiseCnd = CndFederal::analisar($resultado['detalhes']['cnd_federal']);

            if ($analiseCnd['indeterminado']) {
                $resultado['detalhes']['cnd_federal'] = array_merge(
                    (array) $resultado['detalhes']['cnd_federal'],
                    [
                        'indeterminado' => true,
                        'label' => $analiseCnd['label'],
                        'hex' => $analiseCnd['hex'],
                        'motivo' => $analiseCnd['motivo'],
                    ]
                );
            }
        }

        // Badge canônico por fonte (CertidaoBadge é a fonte única de classificação —
        // "Positiva com efeitos de negativa" é REGULAR; comparação exata no front errava).
        if (is_array($resultado) && is_array($resultado['detalhes'] ?? null)) {
            $fontesCertidao = [
                'cnd_federal', 'cnd_estadual', 'cnd_municipal',
                'fgts', 'crf_fgts', 'cndt', 'sintegra',
            ];

            foreach ($fontesCertidao as $fonte) {
                if (! isset($resultado['detalhes'][$fonte])) {
                    continue;
                }

                $valor = $resultado['detalhes'][$fonte];
                $resultado['detalhes'][$fonte] = array_merge(
                    is_array($valor) ? $valor : ['status' => $valor],
                    ['badge' => CertidaoBadge::classificar($valor, $fonte === 'cnd_federal')]
                );
            }
        }

        return response()->json([
            'success' => true,
            'id' => $consulta->id,
            'tipo' => $consulta->tipo,
            'status' => $consulta->status,
            'creditos_cobrados' => $consulta->creditos_cobrados,
            'executado_em' => $consulta->executado_em?->format('d/m/Y H:i'),
            'created_at' => $consulta->created_at->format('d/m/Y H:i'),
            'plano' => $consulta->plano ? [
                'nome' => $consulta->plano->nome,
                'codigo' => $consulta->plano->codigo,
            ] : null,
            'resultado' => $resultado,
            'error_message' => $consulta->publicErrorMessage(),
        ]);
    }

    /**
     * Adiciona CNPJs avulsos para monitoramento.
     */
    public function adicionarCnpj(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $cnpjsInput = $request->input('cnpjs', '');

        // Aceita string separada por vírgula, quebra de linha ou array
        if (is_string($cnpjsInput)) {
            $cnpjs = preg_split('/[,;\n\r]+/', $cnpjsInput);
        } else {
            $cnpjs = $cnpjsInput;
        }

        $cnpjs = array_filter(array_map(function ($cnpj) {
            return preg_replace('/[^0-9]/', '', trim($cnpj));
        }, $cnpjs), function ($cnpj) {
            return strlen($cnpj) === 14;
        });

        if (empty($cnpjs)) {
            return response()->json([
                'success' => false,
                'message' => 'Nenhum CNPJ válido informado.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $donoPadrao = \App\Support\VinculoParticipante::donoPadrao($user);

        if ($donoPadrao === null) {
            return response()->json([
                'success' => false,
                'message' => 'Empresa própria não encontrada. Complete o cadastro da sua empresa antes de adicionar CNPJs.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $adicionados = 0;
        $duplicados = 0;
        $documentosClientes = Cliente::where('user_id', $user->id)
            ->pluck('documento')
            ->map(fn ($documento) => Documento::normalizar((string) $documento))
            ->filter()
            ->flip();

        try {
            DB::beginTransaction();

            foreach ($cnpjs as $cnpj) {
                if (isset($documentosClientes[$cnpj])) {
                    $duplicados++;

                    continue;
                }

                // Verificar se já existe
                $existente = Participante::where('user_id', $user->id)
                    ->where('documento', $cnpj)
                    ->first();

                if ($existente) {
                    $duplicados++;

                    continue;
                }

                Participante::create([
                    'user_id' => $user->id,
                    'cliente_id' => $donoPadrao,
                    'documento' => $cnpj,
                    'origem_tipo' => 'MANUAL',
                    // Vigilância pura: entrou por digitação, sem nota e sem processo.
                    'papel' => \App\Support\PapelParticipante::INVESTIGADO,
                ]);

                $adicionados++;
            }

            DB::commit();

            Log::info('CNPJs avulsos adicionados', [
                'user_id' => $user->id,
                'adicionados' => $adicionados,
                'duplicados' => $duplicados,
            ]);

            $message = $adicionados.' CNPJ(s) adicionado(s) com sucesso.';
            if ($duplicados > 0) {
                $message .= ' '.$duplicados.' já existiam e foram ignorados.';
            }

            return response()->json([
                'success' => true,
                'message' => $message,
                'adicionados' => $adicionados,
                'duplicados' => $duplicados,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erro ao adicionar CNPJs', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erro ao adicionar CNPJs. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Cria assinatura de monitoramento para um ou mais participantes.
     */
    public function criarAssinatura(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'message' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        // Aceita participante_id (único) ou participantes (array)
        $participanteId = $request->input('participante_id');
        $participanteIds = $request->input('participantes', []);
        $planoId = $request->input('plano_id');
        $frequencia = $request->input('frequencia', 'quinzenal');

        // Se participante_id foi passado, converter para array
        if ($participanteId && empty($participanteIds)) {
            $participanteIds = [$participanteId];
        }

        // Aceita cliente_id (único) ou clientes (array) — alvo alternativo ao participante
        $clienteId = $request->input('cliente_id');
        $clienteIds = $request->input('clientes', []);
        if ($clienteId && empty($clienteIds)) {
            $clienteIds = [$clienteId];
        }

        // Grupo como alvo (monitoramento contínuo de grupo — dinâmico: membros avaliados a cada ciclo).
        $grupoId = $request->input('grupo_id');

        // Modo à la carte (migração por-fonte, backward-compat): quando o request traz `fontes[]`
        // em vez de `plano_id`, a assinatura guarda a seleção de fontes (plano_id null) e o custo
        // vem do catálogo. Só seleção PAGA — o monitor cadastral GRÁTIS segue no plano legado.
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        // 🔴 SEM `array_intersect` aqui. A versão anterior filtrava a entrada contra
        // `chavesDisponiveis()` e seguia calada: quem mandasse 3 fontes com 1 inválida assinava
        // 2 e pagava por 2, sem nunca saber que a terceira sumiu. Agora a entrada entra crua e o
        // gate abaixo REJEITA nomeando cada fonte — silenciar seleção é o que faz o cliente achar
        // que monitora algo que ninguém monitora.
        $fontesInput = array_values(array_unique(array_map('strval', (array) $request->input('fontes', []))));
        $alaCarte = $fontesInput !== [];

        // Gate único do que pode virar assinatura (o catálogo é a autoridade — ver
        // `motivoNaoMonitoravel`). Antes daqui só o sensível era barrado, então fonte que exige
        // nº de matrícula/CAR/ano entrava, o ciclo disparava sem o campo e a consulta falhava
        // todo ciclo — 3 falhas seguidas pausam a assinatura sozinha.
        if ($alaCarte) {
            $barradas = $catalogo->fontesNaoMonitoraveis($fontesInput);
            if ($barradas !== []) {
                $detalhes = [];
                foreach ($barradas as $chave => $motivo) {
                    $nome = \App\Support\NomeFonte::de($chave);
                    $detalhes[] = $nome.' - '
                        .(\App\Services\Advocacia\CatalogoFontesAvulsas::MOTIVO_NAO_MONITORAVEL_LABEL[$motivo] ?? $motivo);
                }

                return response()->json([
                    'success' => false,
                    'error' => 'Estas consultas não podem ser monitoradas: '.implode('; ', $detalhes)
                        .'. Remova-as da seleção ou use o produto indicado.',
                    // chave => {motivo, motivo_label, destino_url, destino_label, ...}: a recusa diz
                    // para onde ir (a Vigilância, no caso processual), não só "não".
                    'fontes_barradas' => collect($catalogo->descreverNaoMonitoraveis($barradas))->keyBy('chave')->all(),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        if ((empty($participanteIds) && empty($clienteIds) && empty($grupoId)) || (empty($planoId) && ! $alaCarte)) {
            return response()->json([
                'success' => false,
                'error' => 'Dados incompletos. Selecione participantes ou clientes e um plano ou consultas.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // À la carte só cobre seleção paga: seleção sem custo (só `cadastro`) usaria o produto
        // gratuito sem o teto do plano legado — barra e aponta o monitor cadastral gratuito.
        if ($alaCarte) {
            $custoUnitAlaCarte = (float) $catalogo->precificar($fontesInput, (int) $user->id)['total'];
            if ($custoUnitAlaCarte <= 0) {
                return response()->json([
                    'success' => false,
                    'error' => 'Selecione ao menos uma consulta paga. Para o monitoramento cadastral gratuito, use o plano Gratuito.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Validar frequência
        $frequenciasValidas = ['diario', 'semanal', 'quinzenal', 'mensal'];
        if (! in_array($frequencia, $frequenciasValidas)) {
            return response()->json([
                'success' => false,
                'error' => 'Frequência inválida.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Buscar plano (só no modo legado — à la carte não tem plano)
        $plano = null;
        if (! $alaCarte) {
            $plano = MonitoramentoPlano::find($planoId);
            if (! $plano || ! $plano->is_active) {
                return response()->json([
                    'success' => false,
                    'error' => 'Plano não encontrado ou inativo.',
                ], Response::HTTP_NOT_FOUND);
            }
        }

        // Ownership dos clientes — backend nunca confia no front (403 se algum não for do usuário)
        $clientes = collect();
        if (! empty($clienteIds)) {
            $clienteIds = array_values(array_unique($clienteIds));
            $clientes = Cliente::whereIn('id', $clienteIds)->where('user_id', $user->id)->get();
            if ($clientes->count() !== count($clienteIds)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Cliente não encontrado ou sem permissão.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        // Ownership do grupo — e alvo exclusivo (grupo não combina com participantes/clientes
        // no mesmo request; a semântica de cobrança/dedup é por assinatura de grupo).
        $grupo = null;
        if ($grupoId) {
            if (! empty($participanteIds) || ! empty($clienteIds)) {
                return response()->json([
                    'success' => false,
                    'error' => 'Monitore o grupo OU alvos individuais, não os dois no mesmo pedido.',
                ], Response::HTTP_BAD_REQUEST);
            }
            $grupo = ParticipanteGrupo::where('id', $grupoId)->where('user_id', $user->id)->first();
            if (! $grupo) {
                return response()->json([
                    'success' => false,
                    'error' => 'Grupo não encontrado ou sem permissão.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        // Produtos pagos não têm teto comercial: cada ciclo consome saldo. A única proteção de
        // quantidade/frequência é do produto cadastral gratuito, para evitar automação sem custo
        // em escala. Grupos não podem usar o produto gratuito (contornariam o teto com N membros).
        // À la carte é sempre pago (barrado acima se custo 0), então nunca cai no produto gratuito.
        $produtoGratuito = ! $alaCarte && ((bool) $plano->is_gratuito || (float) $plano->custo_creditos <= 0);
        if ($produtoGratuito && $grupo !== null) {
            return response()->json([
                'success' => false,
                'error' => 'O monitoramento cadastral gratuito aceita um CNPJ individual. Para grupos, escolha um produto pago.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limiteCnpjs = $produtoGratuito ? 1 : null;
        $ativos = $produtoGratuito
            ? MonitoramentoAssinatura::where('user_id', $user->id)
                ->where('plano_id', $plano->id)
                ->whereIn('status', ['ativo', 'pausado'])
                ->count()
            : 0;

        if ($limiteCnpjs !== null && $ativos >= $limiteCnpjs) {
            return response()->json([
                'success' => false,
                'error' => 'O monitoramento cadastral gratuito cobre 1 CNPJ mensal. Para outros CNPJs, escolha um produto pago com saldo.',
            ], Response::HTTP_FORBIDDEN);
        }

        // Cadência: duas travas, e elas respondem a perguntas diferentes.
        // 1) O cadastral GRATUITO é mensal — é o teto do produto de graça.
        // 2) O teto do PLANO (`frequencia_minima_dias`) vale para os produtos pagos desde
        //    2026-08-20, quando o Essencial passou a ter mínimo semanal. Aqui, e não só no
        //    caminho de `/app/consultas`: este POST é chamável direto, e cadência abaixo do
        //    teto viraria débito recorrente que o plano não vendeu. Profundidade continua
        //    aberta em qualquer tier — quem paga por verificação escolhe o que verificar.
        $frequenciaDias = $this->frequenciaParaDias($frequencia);
        if ($barrada = $this->motivoCadenciaBarrada($user, $frequenciaDias, $produtoGratuito)) {
            return response()->json([
                'success' => false,
                'error' => $barrada,
            ], Response::HTTP_FORBIDDEN);
        }

        // Freio §6.2 v2: alvo cujo ciclo excede o cap não é erro (o freio adia, não pausa),
        // mas o usuário precisa saber que essas consultas vão esperar o limite subir.
        $capConsumo = $this->entitlements->consumptionCap($user);
        $algumaExcedeCap = false;

        try {
            DB::beginTransaction();

            $assinaturasCriadas = 0;
            $jaExistentes = 0;
            $bloqueadosPorLimite = 0;

            foreach ($participanteIds as $pId) {
                // Verificar se participante pertence ao usuário
                $participante = Participante::where('id', $pId)
                    ->where('user_id', $user->id)
                    ->first();

                if (! $participante) {
                    continue;
                }

                // Verificar se já existe assinatura ativa/pausada
                $assinaturaExistente = MonitoramentoAssinatura::where('participante_id', $participante->id)
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['ativo', 'pausado'])
                    ->first();

                if ($assinaturaExistente) {
                    $jaExistentes++;

                    continue;
                }

                if ($limiteCnpjs !== null && $ativos >= $limiteCnpjs) {
                    $bloqueadosPorLimite++;

                    continue;
                }

                // Converter frequência para dias
                $frequenciaDias = $this->frequenciaParaDias($frequencia);
                $proximaExecucao = Carbon::now()->addDays($frequenciaDias)->setTime(8, 0, 0);

                // Criar assinatura
                $nova = MonitoramentoAssinatura::create([
                    'user_id' => $user->id,
                    'participante_id' => $participante->id,
                    'plano_id' => $alaCarte ? null : $plano->id,
                    'fontes' => $alaCarte ? $fontesInput : null,
                    'frequencia_dias' => $frequenciaDias,
                    'status' => 'ativo',
                    'proxima_execucao_em' => $proximaExecucao,
                ]);

                if ($capConsumo > 0 && $nova->custoCiclo() > $capConsumo) {
                    $algumaExcedeCap = true;
                }

                $assinaturasCriadas++;
                $ativos++;
            }

            foreach ($clientes as $cliente) {
                $assinaturaExistente = MonitoramentoAssinatura::where('cliente_id', $cliente->id)
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['ativo', 'pausado'])
                    ->first();

                if ($assinaturaExistente) {
                    $jaExistentes++;

                    continue;
                }

                if ($limiteCnpjs !== null && $ativos >= $limiteCnpjs) {
                    $bloqueadosPorLimite++;

                    continue;
                }

                $frequenciaDias = $this->frequenciaParaDias($frequencia);

                $nova = MonitoramentoAssinatura::create([
                    'user_id' => $user->id,
                    'cliente_id' => $cliente->id,
                    'plano_id' => $alaCarte ? null : $plano->id,
                    'fontes' => $alaCarte ? $fontesInput : null,
                    'frequencia_dias' => $frequenciaDias,
                    'status' => 'ativo',
                    'proxima_execucao_em' => Carbon::now()->addDays($frequenciaDias)->setTime(8, 0, 0),
                ]);

                if ($capConsumo > 0 && $nova->custoCiclo() > $capConsumo) {
                    $algumaExcedeCap = true;
                }

                $assinaturasCriadas++;
                $ativos++;
            }

            if ($grupo) {
                $assinaturaExistente = MonitoramentoAssinatura::where('grupo_id', $grupo->id)
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['ativo', 'pausado'])
                    ->first();

                if ($assinaturaExistente) {
                    $jaExistentes++;
                } elseif ($limiteCnpjs !== null && $ativos >= $limiteCnpjs) {
                    $bloqueadosPorLimite++;
                } else {
                    $frequenciaDias = $this->frequenciaParaDias($frequencia);

                    $nova = MonitoramentoAssinatura::create([
                        'user_id' => $user->id,
                        'grupo_id' => $grupo->id,
                        'plano_id' => $alaCarte ? null : $plano->id,
                        'fontes' => $alaCarte ? $fontesInput : null,
                        'frequencia_dias' => $frequenciaDias,
                        'status' => 'ativo',
                        'proxima_execucao_em' => Carbon::now()->addDays($frequenciaDias)->setTime(8, 0, 0),
                    ]);

                    if ($capConsumo > 0 && $nova->custoCiclo() > $capConsumo) {
                        $algumaExcedeCap = true;
                    }

                    $assinaturasCriadas++;
                    $ativos++;
                }
            }

            DB::commit();

            Log::info('Assinatura(s) criada(s)', [
                'user_id' => $user->id,
                'criadas' => $assinaturasCriadas,
                'ja_existentes' => $jaExistentes,
                'plano_id' => $planoId,
                'frequencia' => $frequencia,
            ]);

            if ($assinaturasCriadas === 0 && $bloqueadosPorLimite > 0) {
                return response()->json([
                    'success' => false,
                    'error' => 'O monitoramento cadastral gratuito cobre 1 CNPJ mensal. Escolha um produto pago para adicionar outros.',
                ], Response::HTTP_FORBIDDEN);
            }

            if ($assinaturasCriadas === 0 && $jaExistentes > 0) {
                return response()->json([
                    'success' => false,
                    'error' => 'Já existe assinatura ativa para este(s) participante(s).',
                ], Response::HTTP_CONFLICT);
            }

            $msg = $assinaturasCriadas.' assinatura(s) criada(s) com sucesso.';
            if ($bloqueadosPorLimite > 0) {
                $msg .= " {$bloqueadosPorLimite} não cabe(m) no limite do monitoramento cadastral gratuito.";
            }

            return response()->json([
                'success' => true,
                'message' => $msg,
                'criadas' => $assinaturasCriadas,
                'ja_existentes' => $jaExistentes,
                'bloqueados_limite' => $bloqueadosPorLimite,
                'aviso' => $algumaExcedeCap
                    ? 'Atenção: o custo de um ciclo desse monitoramento excede seu limite de consumo automático ('
                        .Dinheiro::brl(($capConsumo))
                        .'/ciclo). As consultas dele vão aguardar até o limite ser aumentado.'
                    : null,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erro ao criar assinatura', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erro ao criar assinatura. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Freio de consumo do auto-monitor (§6.2): o contador define o teto de saldo que o
     * monitoramento automático pode gastar por ciclo. Armazenado na assinatura ATIVA do dono da conta, em
     * account_subscriptions.limite_consumo_automatico (null = volta ao default do plano).
     */
    public function definirLimiteConsumo(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'message' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'limite' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $user = Auth::user();
        // Teto de gasto da CONTA: só o dono altera (mesmo idioma do ApiTokenController). O membro vê.
        abort_unless(app(\App\Support\AccountContext::class)->isOwner(), 403, 'Só o dono da conta altera o limite de gastos automáticos.');
        // A MESMA linha que consumptionCap() lê: assinatura ATIVA do dono da conta. Gravar no
        // registro do próprio usuário (ou num cancelado) devolvia "atualizado" sem efeito algum.
        $subscription = $this->entitlements->assinaturaDoFreio($user);

        if ($subscription === null) {
            return response()->json([
                'success' => false,
                'error' => 'Sua conta não tem assinatura ativa. O limite automático fica no padrão de '
                    .Dinheiro::brl($this->entitlements->tetoPadraoDoFreio($user))
                    .' por ciclo e só pode ser personalizado com uma assinatura ativa.',
            ], Response::HTTP_CONFLICT);
        }

        $subscription->update(['limite_consumo_automatico' => $validated['limite'] ?? null]);

        return response()->json([
            'success' => true,
            'message' => 'Limite de consumo automático atualizado.',
            'limite_consumo_automatico' => $subscription->limite_consumo_automatico,
            'cap_efetivo' => $this->entitlements->consumptionCap($user),
        ]);
    }

    /** A URL assinada identifica a ocorrência exibida, mesmo se um ciclo novo já terminou. */
    public function marcarMudancaVista(EstudioController $estudio, AccountContext $contexto, int $id, string $mudanca)
    {
        $conta = $estudio->conta();
        MonitoramentoAssinatura::where('user_id', $conta)->findOrFail($id);
        DB::table('monitoramento_leituras')->insertOrIgnore([
            'user_id' => $contexto->actor()->id,
            'assinatura_id' => $id,
            'mudanca' => $mudanca,
            'visto_em' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    /**
     * Pausa uma assinatura de monitoramento.
     */
    public function pausarAssinatura(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $assinatura = MonitoramentoAssinatura::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $assinatura) {
            return response()->json([
                'success' => false,
                'error' => 'Assinatura não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($assinatura->status !== 'ativo') {
            return response()->json([
                'success' => false,
                'error' => 'Apenas assinaturas ativas podem ser pausadas.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $assinatura->pausar('manual');

        Log::info('Assinatura pausada', [
            'user_id' => $user->id,
            'assinatura_id' => $id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Assinatura pausada com sucesso.',
        ]);
    }

    /**
     * Reativa uma assinatura pausada.
     */
    public function reativarAssinatura(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $assinatura = MonitoramentoAssinatura::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $assinatura) {
            return response()->json([
                'success' => false,
                'error' => 'Assinatura não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($assinatura->status !== 'pausado') {
            return response()->json([
                'success' => false,
                'error' => 'Apenas assinaturas pausadas podem ser reativadas.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Renovação de certidão segue a validade, não `frequencia_dias` (a duração da certidão).
        if ($assinatura->ehRenovacao()) {
            app(\App\Support\Monitoramento\RenovacaoCertidao::class)->religar($assinatura);

            return response()->json(['success' => true, 'message' => 'Renovação reativada.']);
        }

        // Recalcular próxima execução baseado em frequencia_dias
        $proximaExecucao = Carbon::now()->addDays($assinatura->frequencia_dias)->setTime(8, 0, 0);

        $assinatura->update([
            'status' => 'ativo',
            'pausada_motivo' => null,
            'proxima_execucao_em' => $proximaExecucao,
        ]);

        Log::info('Assinatura reativada', [
            'user_id' => $user->id,
            'assinatura_id' => $id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Assinatura reativada com sucesso.',
        ]);
    }

    /**
     * Cancela uma assinatura de monitoramento.
     */
    public function cancelarAssinatura(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $assinatura = MonitoramentoAssinatura::where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $assinatura) {
            return response()->json([
                'success' => false,
                'error' => 'Assinatura não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($assinatura->status === 'cancelado') {
            return response()->json([
                'success' => false,
                'error' => 'Assinatura já foi cancelada.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $assinatura->update([
            'status' => 'cancelado',
        ]);

        Log::info('Assinatura cancelada', [
            'user_id' => $user->id,
            'assinatura_id' => $id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Assinatura cancelada com sucesso.',
        ]);
    }

    /**
     * Troca a cadência de um monitoramento já contratado.
     *
     * Ação própria em vez de "cancele e contrate de novo": recontratar cobraria um ciclo inteiro
     * na hora (o ciclo 1 da contratação É o lote que roda no ato) e apagaria a linha de base do
     * diff — quem quisesse pagar MENOS pagaria mais para chegar lá, e voltaria a receber alerta
     * de mudança que já conhecia. Mesmo desenho de `VigilanciaController::cadencia`.
     */
    public function alterarFrequencia(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        // `uma_vez` fica de fora de propósito: ela é a resposta de quem NÃO assina, e aqui a
        // assinatura já existe. Quem quer parar de repetir usa Pausar ou Cancelar — são estados
        // com semântica própria (a pausa preserva a base de comparação), não uma frequência.
        $frequencia = (string) $request->input('frequencia', '');
        if (! isset(FrequenciaMonitoramento::DIAS[$frequencia])) {
            return response()->json([
                'success' => false,
                'error' => 'Frequência inválida.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $assinatura = MonitoramentoAssinatura::with('plano')
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $assinatura) {
            return response()->json([
                'success' => false,
                'error' => 'Assinatura não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        if ($assinatura->status === 'cancelado') {
            return response()->json([
                'success' => false,
                'error' => 'Este monitoramento foi cancelado. Contrate novamente para voltar a acompanhar.',
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($assinatura->ehRenovacao()) {
            return response()->json([
                'success' => false,
                'error' => 'A renovação de certidão segue a validade do documento. Para mudar, desligue em Consultas, aba Vencimentos.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $frequenciaDias = $this->frequenciaParaDias($frequencia);
        if ($barrada = $this->motivoCadenciaBarrada($user, $frequenciaDias, $this->ehProdutoGratuito($assinatura))) {
            return response()->json([
                'success' => false,
                'error' => $barrada,
            ], Response::HTTP_FORBIDDEN);
        }

        $assinatura->frequencia_dias = $frequenciaDias;

        // Reagenda a partir da última execução REAL, nunca de agora. Afrouxar a cadência não pode
        // devolver ao cliente uma verificação que ele já teve; apertá-la não pode fazer a próxima
        // cair no passado, senão o sweep pegaria a linha no ato e a troca viraria uma varredura
        // extra cobrada por engano. Sem execução anterior gravada, a base é agora.
        if ($assinatura->status === 'ativo') {
            $base = $assinatura->ultima_execucao_em?->copy()->addDays($frequenciaDias);
            $assinatura->proxima_execucao_em = ($base === null || $base->isPast() ? Carbon::now() : $base)
                ->setTime(8, 0, 0);
        }

        $assinatura->save();

        Log::info('Frequência de monitoramento alterada', [
            'user_id' => $user->id,
            'assinatura_id' => $assinatura->id,
            'frequencia_dias' => $frequenciaDias,
        ]);

        $custoCiclo = $assinatura->custoCiclo();
        $proximaDias = $assinatura->proxima_execucao_em
            ? (int) Carbon::now()->startOfDay()->diffInDays($assinatura->proxima_execucao_em->copy()->startOfDay(), false)
            : null;

        return response()->json([
            'success' => true,
            'message' => 'Frequência atualizada.',
            'frequencia' => $assinatura->frequencia,
            'frequencia_label' => FrequenciaMonitoramento::rotuloCadencia($assinatura->frequencia),
            'frequencia_dias' => $frequenciaDias,
            'custo_ciclo' => $custoCiclo,
            'custo_mes' => round($custoCiclo * 30 / max(1, $frequenciaDias), 2),
            // A tela precisa poder dizer quando a próxima verificação caiu — sem isto a troca
            // parece uma cobrança nova, que não aconteceu.
            'proxima_em' => $assinatura->proxima_execucao_em?->format('d/m/Y'),
            'proxima_dias' => $proximaDias,
            'proxima_label' => \App\Support\Monitoramento\ProximaVerificacao::rotulo($proximaDias),
        ]);
    }

    /**
     * Por que esta cadência não pode ser usada — ou `null` quando ela pode.
     *
     * Duas travas, e elas respondem a perguntas diferentes:
     * 1) O cadastral GRATUITO é mensal — é o teto do produto de graça.
     * 2) O teto do PLANO (`frequencia_minima_dias`) vale para os produtos pagos desde 2026-08-20,
     *    quando o Essencial passou a ter mínimo semanal. Profundidade continua aberta em qualquer
     *    tier — quem paga por verificação escolhe o que verificar.
     *
     * Vive aqui, e não inline na contratação, porque `alterarFrequencia` é o segundo caminho até
     * o mesmo débito recorrente: gate copiado é gate que diverge, e o lado esquecido passa a
     * vender cadência que o plano não cobre.
     */
    private function motivoCadenciaBarrada(User $user, int $frequenciaDias, bool $produtoGratuito): ?string
    {
        if ($produtoGratuito) {
            return $frequenciaDias < 30
                ? 'O monitoramento cadastral gratuito tem frequência mensal. Produtos pagos podem usar qualquer frequência disponível.'
                : null;
        }

        $freqMin = $this->entitlements->frequenciaMinimaMonitoramento($user);

        return $frequenciaDias < $freqMin
            ? "Seu plano permite monitorar no máximo a cada {$freqMin} dias. Escolha uma frequência menor ou faça upgrade."
            : null;
    }

    /**
     * A assinatura roda o produto cadastral GRATUITO?
     *
     * Mesmo critério de `criarAssinatura`: à la carte é sempre pago (seleção sem custo é barrada
     * na contratação), e o legado por plano só é gratuito quando o plano é.
     */
    private function ehProdutoGratuito(MonitoramentoAssinatura $assinatura): bool
    {
        return ! $assinatura->usaAlaCarte()
            && ((bool) ($assinatura->plano->is_gratuito ?? false)
                || (float) ($assinatura->plano->custo_creditos ?? 0) <= 0);
    }

    /**
     * O que a renovação faz com ESTA certidão, pela mesma certidão que o executor lê
     * ({@see RenovacaoCertidao::certidaoDa()}): sem certidão em mãos tenta emitir, com apontamento
     * acompanha até regularizar, senão renova pelo vencimento.
     *
     * @return array{fonte: string, acao: string, acao_label: string, situacao: ?string}
     */
    private function linhaDeRenovacao(MonitoramentoAssinatura $a, ?Certidao $c): array
    {
        $acao = RenovacaoCertidao::acaoPara($c);

        return [
            'fonte' => \App\Support\NomeFonte::de((string) ($a->fontesSelecionadas()[0] ?? '')),
            'acao' => $acao,
            'acao_label' => [
                'renovar' => app(\App\Support\Monitoramento\AgendaRenovacao::class)->antecedenciaDiasUteis((string) $c?->tipo) < 0
                    ? 'Renova após o vencimento' : 'Renova antes de vencer',
                'regularizar' => 'Acompanha até regularizar',
                'emitir' => 'Tenta emitir de novo',
            ][$acao],
            'situacao' => match ($acao) {
                'emitir' => 'a origem não emitiu',
                'regularizar' => 'certidão com apontamento',
                default => $c->valida_ate ? 'vence em '.$c->valida_ate->format('d/m/Y') : null,
            },
        ];
    }

    /**
     * Uma ficha por alvo para as renovações de certidão; o resto segue uma por assinatura.
     *
     * Cada certidão renovada é uma assinatura (o executor agenda cada uma pela própria validade),
     * e uma ficha por assinatura repetia a empresa N vezes, cada uma com "1 item" e o mesmo texto.
     * O monitoramento por frequência do mesmo alvo continua na ficha dele: outro produto, outra
     * cadência. A ficha fica na posição da linha mais urgente, porque a lista já chega ordenada.
     */
    private function fichasDaCarteira(\Illuminate\Support\Collection $linhas): \Illuminate\Support\Collection
    {
        $fichas = [];
        foreach ($linhas as $linha) {
            if ($linha['renovacao'] === null || $linha['alvo_chave'] === null) {
                $fichas[] = $linha;

                continue;
            }
            $fichas['renovacao:'.$linha['alvo_chave']]['renovacoes'][] = $linha;
        }

        return collect(array_values($fichas))
            ->map(fn (array $f) => isset($f['renovacoes']) ? $this->fichaDeRenovacoes($f['renovacoes']) : $f);
    }

    /**
     * A ficha soma as linhas: ativa se alguma estiver ativa, custo das ativas, urgência da pior.
     * Dentro dela, ativas primeiro e a próxima a rodar no topo.
     */
    private function fichaDeRenovacoes(array $itens): array
    {
        usort($itens, fn (array $x, array $y) => [$x['status'] !== 'ativo', $x['proxima_dias'] ?? PHP_INT_MAX]
            <=> [$y['status'] !== 'ativo', $y['proxima_dias'] ?? PHP_INT_MAX]);
        $ativas = array_values(array_filter($itens, fn (array $i) => $i['status'] === 'ativo'));
        $motivos = array_values(array_unique(array_column($itens, 'pausada_motivo')));

        return array_merge($itens[0], [
            'urgencia' => min(array_column($itens, 'urgencia')),
            'status' => $ativas !== [] ? 'ativo' : 'pausado',
            'pausada_motivo' => $ativas === [] && count($motivos) === 1 ? $motivos[0] : null,
            'aguardando_ciclo' => in_array(true, array_column($ativas, 'aguardando_ciclo'), true),
            'custo_mes' => round(array_sum(array_column($ativas, 'custo_mes')), 2),
            'fontes' => array_map(fn (array $i) => $i['renovacao']['fonte'], $itens),
            'ultima' => null,
            'renovacoes' => $itens,
        ]);
    }

    /**
     * Menor intervalo em dias que esta assinatura pode usar — o que o seletor da ficha oferece.
     *
     * Recebe o `$user` em vez de ler `$assinatura->user`: o painel chama isto por linha, e a
     * relação lazy viraria um SELECT por monitorado para devolver sempre o dono da tela.
     */
    private function pisoDeCadencia(MonitoramentoAssinatura $assinatura, User $user): int
    {
        return $this->ehProdutoGratuito($assinatura)
            ? 30
            : $this->entitlements->frequenciaMinimaMonitoramento($user);
    }

    /**
     * Converte frequência textual para número de dias.
     */
    private function frequenciaParaDias(string $frequencia): int
    {
        return FrequenciaMonitoramento::dias($frequencia) ?? 15;
    }

    /**
     * SSE para acompanhar resultado de consultas em tempo real.
     * Verifica o banco de dados para consultas que foram concluídas.
     *
     * GET /app/monitoramento/consulta/stream
     *
     * Query params:
     * - consultas: IDs das consultas separados por vírgula (ex: "1,2,3")
     */
    public function streamConsultas(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $consultasIds = $request->query('consultas', '');

        // Parse IDs das consultas
        $ids = array_filter(array_map('intval', explode(',', $consultasIds)));

        if (empty($ids)) {
            return response()->json([
                'success' => false,
                'error' => 'Nenhuma consulta especificada.',
            ], Response::HTTP_BAD_REQUEST);
        }

        return response()->stream(function () use ($user, $ids) {
            $tentativas = 0;
            $maxTentativas = 300; // 5 minutos
            $consultasConcluidas = [];

            // Enviar comentário inicial
            echo ": SSE connection established for monitoramento consultas\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();

            while ($tentativas < $maxTentativas) {
                try {
                    // Buscar consultas que ainda estão pendentes ou processando
                    $consultas = MonitoramentoConsulta::where('user_id', $user->id)
                        ->whereIn('id', $ids)
                        ->whereNotIn('id', $consultasConcluidas)
                        ->get();

                    foreach ($consultas as $consulta) {
                        // Se a consulta foi concluída (sucesso ou erro)
                        if (in_array($consulta->status, ['sucesso', 'erro'])) {
                            $data = [
                                'type' => $consulta->status === 'sucesso' ? 'consulta_sucesso' : 'consulta_erro',
                                'consulta_id' => $consulta->id,
                                'participante_id' => $consulta->participante_id,
                                'status' => $consulta->status,
                                'situacao_geral' => $consulta->situacao_geral,
                                'tem_pendencias' => $consulta->tem_pendencias,
                                'executado_em' => $consulta->executado_em?->toIso8601String(),
                            ];

                            if ($consulta->status === 'erro') {
                                $data['error_message'] = $consulta->publicErrorMessage();
                                $data['ui_error'] = $consulta->publicErrorUi([
                                    'url' => '/app/consultas',
                                ]);
                            }

                            echo 'data: '.json_encode($data)."\n\n";
                            $consultasConcluidas[] = $consulta->id;

                            Log::info('SSE: Consulta concluída notificada', [
                                'user_id' => $user->id,
                                'consulta_id' => $consulta->id,
                                'status' => $consulta->status,
                            ]);
                        }
                    }

                    // Se todas as consultas foram concluídas, encerrar
                    if (count($consultasConcluidas) >= count($ids)) {
                        echo 'data: '.json_encode(['type' => 'complete', 'message' => 'Todas as consultas concluídas'])."\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                        break;
                    }

                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();

                    sleep(2); // Verifica a cada 2 segundos
                    $tentativas++;

                    // Verificar se a conexão ainda está ativa
                    if (connection_aborted()) {
                        break;
                    }
                } catch (\Exception $e) {
                    Log::error('SSE: Erro no stream de consultas', [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                    sleep(2);
                    $tentativas++;
                }
            }

            // Se chegou no limite, encerra
            if ($tentativas >= $maxTentativas) {
                echo 'data: '.json_encode(['type' => 'timeout', 'error' => 'Tempo limite atingido'])."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * Redireciona para login.
     */
    private function redirectToLogin(Request $request)
    {
        if ($this->isAjaxRequest($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Você não está logado',
                'redirect' => '/login',
            ]);
        }

        return redirect('/login');
    }

    /**
     * Verifica se a requisição é AJAX.
     */
}
