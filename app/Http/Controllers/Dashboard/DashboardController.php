<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Alerta;
use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\EfdImportacao;
use App\Models\Participante;
use App\Models\SaldoTransacao;
use App\Services\AlertaCentralService;
use App\Services\Clientes\MovimentoClienteUnificadoQuery;
use App\Services\Consultas\PerfilConsultaHistoricoService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Dashboard\DashboardDataService;
use App\Services\NotaFiscalService;
use App\Services\Perfis\PerfilExecutivoService;
use App\Services\PricingCatalogService;
use App\Support\AccountContext;
use App\Support\BuscaAlvos;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\LimiteMemoria;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class DashboardController extends Controller
{
    use RespondeAjax;

    public function __construct(
        protected DashboardDataService $dashboardDataService,
        protected NotaFiscalService $notaFiscalService,
        protected AlertaCentralService $alertaCentralService,
        protected PricingCatalogService $pricingCatalogService,
        protected ResultadoDetalhePresenter $detalhePresenter,
        protected PerfilConsultaHistoricoService $perfilConsultaHistorico,
        protected \App\Services\GuiaAlertaService $guiaAlertaService,
        protected \App\Services\Efd\ConsolidadoFiscalService $consolidadoFiscal,
        protected \App\Services\Dashboard\PainelAdvogadoService $painelAdvogado,
        protected \App\Services\Dashboard\PainelImobiliariaService $painelImobiliaria,
        protected PerfilExecutivoService $perfilExecutivo,
        protected \App\Services\Financeiro\ExtratoConsumoService $extratoConsumo = new \App\Services\Financeiro\ExtratoConsumoService,
        protected \App\Services\Financeiro\FaixaComercialService $faixaComercial = new \App\Services\Financeiro\FaixaComercialService,
    ) {}

    /** Rótulo curto por fonte de certidão p/ os badges compactos na listagem de clientes. */
    private const FONTE_CURTA = [
        'cnd_federal' => 'Federal',
        'cnd_estadual' => 'Estadual',
        'cnd_municipal' => 'Municipal',
        'crf_fgts' => 'FGTS',
        'cndt' => 'CNDT',
        'sintegra' => 'Sintegra',
    ];

    private const AUTH_VIEW_PREFIX = 'autenticado.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /**
     * Atalhos do painel POR VISÃO (rótulo => rota).
     *
     * Fixos, não configuráveis: o painel "Personalizar" saiu em 2026-08-12 (checkbox de card e de
     * atalho, endpoint `/app/dashboard/prefs` e a whitelist de prefs junto). Ele resolvia com
     * configuração o problema que a VISÃO resolve com default — e como cada visão agora traz o
     * próprio conjunto, escolher a mão deixou de pagar o preço de existir.
     */
    public const ATALHOS_POR_VISAO = [
        'contador' => [
            'Nova consulta' => '/app/consultas',
            'Importar EFD' => '/app/importacao/efd',
            'Verificar notas' => '/app/clearance/notas',
            'BI Fiscal' => '/app/bi/dashboard',
        ],
        'advogado' => [
            'Monitorar processo' => '/app/processos',
            'Prazos e audiências' => '/app/prazos',
            'Vigilância de partes' => '/app/vigilancia',
            'Cálculos judiciais' => '/app/calculos',
        ],
        'imobiliaria' => [
            'Matrícula do imóvel' => '/app/consultas',
            'Busca de bens' => '/app/bens',
            'Certidões das partes' => '/app/consultas',
            'Clientes' => '/app/clientes',
        ],
    ];

    public function dashboard(Request $request)
    {
        $dashboardView = self::AUTH_VIEW_PREFIX.($request->boolean('painel') ? 'dashboard.painel' : 'dashboard.index');

        if (! view()->exists($dashboardView)) {
            abort(404);
        }

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Você não está logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $user = Auth::user();
        $userId = $user->id;

        // Visão é preferência PESSOAL: lê do ATOR, não do owner. Dentro de /app o
        // ResolveAccountContext troca `auth()->user()` pelo dono da conta, e usar isso aqui faria
        // o painel de um colaborador seguir a escolha de outra pessoa. Mesma leitura da sidebar.
        $visaoUser = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor()
            : $user;
        $visao = $visaoUser->visaoNavegacao();
        if ($request->boolean('painel') && $visao === 'contador' && ! $visaoUser->is_admin) {
            return redirect('/app/dashboard');
        }

        $avisos = [
            'trialResumo' => $this->buildTrialResumo($user),
            // Convite do bônus de qualificação: só o dono vê (cobrança é dele).
            'bonusConvite' => (! app()->bound(\App\Support\AccountContext::class) || app(\App\Support\AccountContext::class)->isOwner())
                && app(\App\Services\Comercial\BonusQualificacaoService::class)->elegivel($user->accountOwner()),
        ];
        if (! $request->boolean('painel')) {
            $data = $avisos + ['visao' => $visao, 'destinosInicio' => \App\Support\PaletteRegistry::build($visaoUser)];

            return $this->isAjaxRequest($request)
                ? view($dashboardView, $data)
                : view(self::AUTH_LAYOUT_VIEW, ['initialView' => $dashboardView] + $data);
        }

        // Comum às três visões. Saldo, trial e atividade recente não são de nenhuma persona —
        // são da conta.
        // `atividadeRecente` saiu daqui em 2026-10-27: o bloco é adiado e busca as próprias
        // linhas em `/app/dashboard/atividade` quando chega perto da dobra.
        $data = $avisos + [
            'visao' => $visao,
            'isUsuarioNovo' => $this->dashboardDataService->isUsuarioNovo($userId),
            'atalhos' => self::ATALHOS_POR_VISAO[$visao] ?? self::ATALHOS_POR_VISAO['contador'],
        ];

        // Cada visão monta o SEU painel e só ele: o cockpit fiscal é caro (dedup de notas,
        // agregados por mês) e não pode rodar para quem abriu a tela do advogado.
        $data += match ($visao) {
            'advogado' => ['painel' => $this->painelAdvogado->montar($userId, $user)],
            'imobiliaria' => ['painel' => $this->painelImobiliaria->montar($userId, $user)],
            default => [
                'cockpit' => $this->dashboardDataService->cockpit($userId, $user, null, 6),
                'clientesOpcoes' => Cliente::where('user_id', $userId)
                    ->where(function ($q) {
                        $q->where('is_empresa_propria', false)->orWhereNull('is_empresa_propria');
                    })
                    ->orderByRaw("COALESCE(razao_social, nome, '') asc")
                    ->get(['id', 'razao_social', 'nome'])
                    ->map(fn ($c) => ['id' => $c->id, 'label' => $c->razao_social ?: ($c->nome ?: ('Cliente #'.$c->id))])
                    ->all(),
            ],
        };

        if ($this->isAjaxRequest($request)) {
            return view($dashboardView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $dashboardView,
        ], $data));
    }

    /**
     * Linhas da atividade recente, buscadas pelo bloco adiado quando ele chega perto da dobra.
     *
     * Devolve o MIOLO (`partials.atividade-lista`), nunca a página: o `x-bloco-adiado` injeta o
     * HTML dentro da moldura que já está na tela, e um layout completo aqui aninharia header
     * dentro do card. O bloco nasce abaixo da dobra nas três visões, então as consultas de
     * `getAtividadeRecente()` deixaram de pesar no primeiro byte do painel (2026-10-27).
     */
    public function atividade(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response()->json(['success' => false, 'redirect' => '/login'], 401)
                : redirect('/login');
        }

        return response()
            ->view('autenticado.dashboard.partials.atividade-lista', [
                'atividadeRecente' => $this->dashboardDataService->getAtividadeRecente((int) Auth::id()),
            ]);
    }

    /** JSON do cockpit (KPIs + triagem + tendência), filtrável por cliente/período. */
    public function dados(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login'], 401);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $clienteId = (int) $request->integer('cliente');
        if ($clienteId > 0) {
            $existe = Cliente::where('id', $clienteId)->where('user_id', $userId)->exists();
            $clienteId = $existe ? $clienteId : null;
        } else {
            $clienteId = null;
        }

        $periodo = (int) $request->integer('periodo', 6);

        return response()->json(
            $this->dashboardDataService->cockpit($userId, $user, $clienteId, $periodo)
        );
    }

    /**
     * Troca a visão da navegação (contador / advogado / imobiliária).
     *
     * Grava em `dashboard_prefs['visao']` — a coluna jsonb já existia, então não houve migration.
     * `array_replace_recursive` e não atribuição: contas antigas ainda carregam as chaves órfãs do
     * Personalizar (`cards`, `atalhos_fixos`) e sobrescrever o jsonb inteiro as apagaria de forma
     * silenciosa numa troca de visão.
     *
     * Preferência do ATOR, não do owner: em conta com equipe, a visão escolhida
     * por um colaborador não deve mudar o menu de quem ele acompanha.
     *
     * Desde 2026-08-12 ela decide também QUAL PAINEL o /app/dashboard monta, não só quais seções
     * do menu nascem abertas. Continua empacotamento, nunca permissão — as rotas das três visões
     * seguem acessíveis por URL e pelo Ctrl+K em qualquer uma delas.
     */
    public function salvarVisao(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login'], 401);
        }

        $validated = $request->validate([
            'visao' => ['required', 'string', Rule::in(\App\Models\User::VISOES)],
        ]);

        $user = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->actor()
            : Auth::user();

        $user->dashboard_prefs = array_replace_recursive(
            $user->dashboard_prefs ?? [],
            ['visao' => $validated['visao']],
        );
        $user->save();

        if ($this->isAjaxRequest($request) || $request->wantsJson()) {
            // `secoes` diz quais blocos ficam ABERTOS na visão nova. Vai no corpo em vez de o
            // layout.js repetir VISOES_SEM_FISCAL/VISOES_SEM_DIREITO: a regra de empacotamento
            // mora no User e uma cópia no JS divergiria na primeira visão acrescentada.
            return response()->json([
                'success' => true,
                'visao' => $user->visaoNavegacao(),
                'secoes' => \App\Models\User::secoesAbertasPara($user->visaoNavegacao()),
            ]);
        }

        return back();
    }

    /**
     * Verifica se a requisição é AJAX de forma compatível com Laravel 11 e 12
     */
    private function renderAutenticado(Request $request, string $viewName)
    {
        $autenticadoView = self::AUTH_VIEW_PREFIX.$viewName;

        if (! view()->exists($autenticadoView)) {
            abort(404);
        }

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Você não está logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        if ($this->isAjaxRequest($request)) {
            return view($autenticadoView);
        }

        return view(self::AUTH_LAYOUT_VIEW, [
            'initialView' => $autenticadoView,
        ]);
    }

    public function novoCliente(Request $request)
    {
        return $this->renderAutenticado($request, 'clientes.novo');
    }

    public function clientes(Request $request)
    {
        $autenticadoView = self::AUTH_VIEW_PREFIX.'clientes.index';

        if (! view()->exists($autenticadoView)) {
            abort(404);
        }

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Você não está logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $userId = (int) Auth::id();
        $status = $request->string('status')->toString();
        $tipo = $request->string('tipo')->toString();
        $busca = trim($request->string('busca')->toString());
        $regime = trim($request->string('regime')->toString());
        $situacao = trim($request->string('situacao')->toString());
        $uf = trim($request->string('uf')->toString());
        $importacao = trim($request->string('importacao')->toString());

        // Regularidade / status de consulta — derivados da última consulta do
        // participante de mesmo documento (whitelist; valor inválido é ignorado).
        $regValida = ['regular', 'irregular', 'indeterminada', 'nao_consultado'];
        $regularidade = in_array($request->string('regularidade')->toString(), $regValida, true)
            ? $request->string('regularidade')->toString() : null;
        $stValida = ['nunca', 'desatualizada', 'recente'];
        $statusConsulta = in_array($request->string('status_consulta')->toString(), $stValida, true)
            ? $request->string('status_consulta')->toString() : null;
        $ordem = in_array($request->get('ordem'), ['movimentacao', 'nome', 'recentes'], true)
            ? $request->get('ordem') : 'recentes';

        // Mapa documento(normalizado) → regularidade / última consulta, para os dois
        // filtros acima. Só monta quando algum deles é usado.
        $resumoService = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class);
        $mapaRegularidade = ($regularidade !== null || $statusConsulta !== null)
            ? $resumoService->mapaRegularidadeCliente($userId)
            : ['consultados' => [], 'porRegularidade' => [], 'ultimaPorDoc' => []];

        $baseQuery = Cliente::where('user_id', $userId)
            ->when($importacao !== '', fn ($query) => $query->whereIn(
                'id',
                EfdImportacao::where('user_id', $userId)->where('id', $importacao)->select('cliente_id')
            ));

        $clientes = (clone $baseQuery)
            ->withCount('participantes')
            ->when($status !== '', function ($query) use ($status) {
                if ($status === 'ativos') {
                    $query->where('ativo', true);
                } elseif ($status === 'inativos') {
                    $query->where('ativo', false);
                }
            })
            ->when($tipo !== '', fn ($query) => $query->where('tipo_pessoa', strtoupper($tipo)))
            ->when($regime !== '', fn ($query) => $query->where('regime_tributario', 'ilike', $regime))
            ->when($situacao !== '', fn ($query) => $query->where('situacao_cadastral', 'ilike', $situacao))
            ->when($uf !== '', fn ($query) => $query->where('uf', strtoupper($uf)))
            ->when($regularidade !== null || $statusConsulta !== null, fn ($query) => $resumoService
                ->aplicarFiltroRegularidadeCliente($query, $regularidade, $statusConsulta, $mapaRegularidade));

        // Notas unificadas EFD+XML por empresa, DEDUPLICADAS por chave de acesso: a mesma
        // nota costuma existir nas duas origens (importada por XML e depois via SPED, ou
        // vice-versa) — em prod 10/10 notas XML eram duplicatas do EFD. EFD (fiscal, não
        // cancelada) vence; XML só entra quando a chave não está no EFD do usuário.
        // Fonte única de movimentação por cliente (EFD fiscal + XML dedup por chave, EFD vence).
        $notasUnificadas = fn () => MovimentoClienteUnificadoQuery::base($userId);

        // Busca depois dos filtros (o fallback aproximado olha o resultado filtrado) e antes
        // da ordem da tela: com nome digitado, o melhor casamento vem primeiro. O filtro antigo
        // fazia `documento LIKE '%%'` quando a busca era texto — casava todo mundo.
        $clientes = BuscaAlvos::filtrarLista($clientes, $busca, BuscaAlvos::COLUNAS_LISTA_CLIENTE);

        // Últimos cadastrados primeiro; movimentação permanece como ordenação opcional.
        // O ID desempata cadastros criados no mesmo instante.
        match ($ordem) {
            'nome' => $clientes = $clientes->orderByRaw("COALESCE(razao_social, nome, '') asc"),
            'recentes' => $clientes = $clientes->orderBy('created_at', 'desc')->orderBy('clientes.id', 'desc'),
            default => $clientes = $clientes
                ->leftJoinSub(
                    \Illuminate\Support\Facades\DB::query()->fromSub($notasUnificadas(), 'n')
                        ->groupBy('cliente_id')
                        ->selectRaw('cliente_id, SUM(valor_total) as valor'),
                    'mov', 'mov.cliente_id', '=', 'clientes.id'
                )
                // select() zera as colunas do withCount lá de cima — re-aplica depois.
                ->select('clientes.*')
                ->withCount('participantes')
                ->orderByRaw('COALESCE(mov.valor, 0) desc')
                ->orderByRaw("COALESCE(razao_social, nome, '') asc"),
        };

        $clientes = $clientes->paginate(20)->withQueryString();

        // Movimentação por empresa (entradas × saídas + última emissão) — só das
        // empresas da página (1 query agregada sobre o union deduplicado).
        $movPorCliente = \Illuminate\Support\Facades\DB::query()->fromSub($notasUnificadas(), 'n')
            ->whereIn('cliente_id', $clientes->getCollection()->pluck('id'))
            ->groupBy('cliente_id', 'tipo_operacao')
            ->selectRaw('cliente_id, tipo_operacao, COUNT(*) as qtd, SUM(valor_total) as valor, MAX(data_emissao) as ultima')
            ->get()
            ->groupBy('cliente_id');

        $agora = Carbon::now();
        $documentosClientes = $clientes->getCollection()
            ->pluck('documento')
            ->filter()
            ->map(fn ($documento) => Documento::normalizar((string) $documento))
            ->filter()
            ->unique()
            ->values();

        $participantesPorDocumento = Participante::query()
            ->where('user_id', $userId)
            ->whereIn('documento', $documentosClientes)
            ->get(['id', 'documento'])
            ->keyBy('documento');

        $ultimosResultadosClientes = ConsultaResultado::query()
            ->whereIn('participante_id', $participantesPorDocumento->pluck('id'))
            ->whereHas('lote', fn ($query) => $query->where('user_id', $userId))
            ->whereIn('status', [ConsultaResultado::STATUS_SUCESSO, ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT])
            ->orderBy('consultado_em', 'desc')
            ->get()
            ->groupBy('participante_id');

        // Consultas com ESCOPO CLIENTE gravam cliente_id direto no resultado (sem passar por
        // participante). Sem este caminho, cliente consultado aparecia "Não Consultado"/sem
        // certidões na lista quando não existia participante consultado de mesmo documento.
        $ultimosResultadosPorClienteId = ConsultaResultado::query()
            ->whereIn('cliente_id', $clientes->getCollection()->pluck('id'))
            ->whereHas('lote', fn ($query) => $query->where('user_id', $userId))
            ->whereIn('status', [ConsultaResultado::STATUS_SUCESSO, ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT])
            ->orderBy('consultado_em', 'desc')
            ->get()
            ->groupBy('cliente_id');

        $certidoesPorDocumento = \App\Models\Certidao::query()
            ->where('user_id', $userId)
            ->whereIn('alvo_documento', $documentosClientes)
            ->get()->groupBy('alvo_documento');
        $resumoConsultas = app(\App\Services\Cadastros\ConsultaResumo::class);

        $clientes->getCollection()->transform(function (Cliente $cliente) use ($agora, $participantesPorDocumento, $ultimosResultadosClientes, $ultimosResultadosPorClienteId, $movPorCliente, $certidoesPorDocumento, $resumoConsultas) {
            $mov = $movPorCliente->get($cliente->id, collect());
            $entrada = $mov->firstWhere('tipo_operacao', 'entrada');
            $saida = $mov->firstWhere('tipo_operacao', 'saida');
            $ultimaNota = $mov->max('ultima');
            $cliente->setAttribute('mov_valor', (float) ($entrada->valor ?? 0) + (float) ($saida->valor ?? 0));
            $cliente->setAttribute('mov_qtd', (int) ($entrada->qtd ?? 0) + (int) ($saida->qtd ?? 0));
            $cliente->setAttribute('mov_entradas', (float) ($entrada->valor ?? 0));
            $cliente->setAttribute('mov_saidas', (float) ($saida->valor ?? 0));
            $cliente->setAttribute('mov_ultima_nota', $ultimaNota ? Carbon::parse($ultimaNota)->format('m/Y') : null);

            $documento = Documento::normalizar((string) $cliente->documento);
            $participante = $participantesPorDocumento->get($documento);
            $resultados = collect($participante ? $ultimosResultadosClientes->get($participante->id, collect())->all() : [])
                ->merge($ultimosResultadosPorClienteId->get($cliente->id, collect()))
                ->unique('id')->sortByDesc('consultado_em');
            $ultimoResultado = $resultados->first();
            $ultimaConsulta = $ultimoResultado?->consultado_em;

            $consultaStatusLabel = 'Não Consultado';
            $consultaStatusHex = '#9ca3af';
            $consultaStatusMeta = 'Sem consulta realizada';

            if ($ultimaConsulta) {
                $diasSemConsulta = $ultimaConsulta->diffInDays($agora);

                if ($diasSemConsulta > 30) {
                    $consultaStatusLabel = 'Consulta desatualizada';
                    $consultaStatusHex = '#b45309';
                } else {
                    $consultaStatusLabel = 'Consultado recentemente';
                    $consultaStatusHex = '#047857';
                }

                $consultaStatusMeta = 'Última atualização em '.$ultimaConsulta->format('d/m/Y H:i');
            }

            $resumo = $resumoConsultas->resumir($resultados, $certidoesPorDocumento->get($documento, collect()));
            $certidoesBadges = $resumo['fontes'];
            $cliente->setAttribute('consulta_atencao', $resumo['contagens']);
            if (! $ultimaConsulta && $certidoesBadges !== []) {
                $consultaStatusLabel = 'Certidões arquivadas';
                $consultaStatusMeta = 'Consulte a validade nos detalhes';
            }

            $cliente->setAttribute('consulta_status_label', $consultaStatusLabel);
            $cliente->setAttribute('consulta_status_hex', $consultaStatusHex);
            $cliente->setAttribute('consulta_status_meta', $consultaStatusMeta);
            $cliente->setAttribute('certidoes_badges', $certidoesBadges);

            return $cliente;
        });

        // Estatísticas
        $totalAtivos = (clone $baseQuery)->where('ativo', true)->count();
        $totalInativos = (clone $baseQuery)->where('ativo', false)->count();
        $totalPJ = (clone $baseQuery)->where('tipo_pessoa', 'PJ')->count();
        $totalPF = (clone $baseQuery)->where('tipo_pessoa', 'PF')->count();
        $ufs = (clone $baseQuery)
            ->whereNotNull('uf')
            ->where('uf', '!=', '')
            ->distinct()
            ->orderBy('uf')
            ->pluck('uf');

        $importacoes = EfdImportacao::where('user_id', $userId)
            ->where('status', 'concluido')
            ->orderByDesc('created_at')
            ->get(['id', 'filename', 'tipo_efd', 'created_at']);

        // Dropdown do modal de dossiê em lote: lista leve, mesmo shape do filtro do BI.
        $clientesDossie = Cliente::where('user_id', $userId)
            ->where('ativo', true)
            ->select('id', 'nome', 'documento', 'is_empresa_propria')
            ->orderByDesc('is_empresa_propria')
            ->orderBy('nome')
            ->get();

        $data = [
            'clientes' => $clientes,
            'clientesDossie' => $clientesDossie,
            'totalAtivos' => $totalAtivos,
            'totalInativos' => $totalInativos,
            'totalPJ' => $totalPJ,
            'totalPF' => $totalPF,
            'ufs' => $ufs,
            'importacoes' => $importacoes,
            'filtros' => [
                'status' => $status,
                'tipo' => strtoupper($tipo),
                'busca' => $busca,
                'regime' => $regime,
                'situacao' => $situacao,
                'uf' => strtoupper($uf),
                'importacao' => $importacao,
                'regularidade' => $regularidade,
                'status_consulta' => $statusConsulta,
                'ordem' => $ordem,
            ],
        ];

        if ($this->isAjaxRequest($request)) {
            return view($autenticadoView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $autenticadoView,
        ], $data));
    }

    public function clienteParticipantes(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response('Nao autenticado', 401);
        }

        $userId = (int) Auth::id();
        $tipoDocumento = strtoupper(trim($request->string('tipo_documento')->toString()));
        $cliente = Cliente::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        // Sem participantes, o próprio parcial mostra `emptyMessage` — não é 404.
        $participantes = Participante::where('user_id', $userId)
            ->where('cliente_id', $cliente->id)
            ->when($tipoDocumento === 'CPF', fn ($query) => $query->somenteCpf())
            ->when($tipoDocumento === 'CNPJ', fn ($query) => $query->somenteCnpj())
            ->withCount('efdNotas')
            ->orderByRaw("COALESCE(razao_social, nome_fantasia, documento, '') asc")
            ->paginate(5)
            ->withQueryString();

        return view('autenticado.partials.relacionados-participantes', [
            'participantes' => $participantes,
            'titulo' => 'Participantes vinculados',
            'emptyMessage' => 'Nenhum participante vinculado a este cliente.',
            'scope' => 'cliente',
            'entityId' => $cliente->id,
            'ajaxBaseUrl' => "/app/cliente/{$cliente->id}/participantes",
            'filtros' => [
                'tipo_documento' => $tipoDocumento,
            ],
        ]);
    }

    public function clienteDetalhes(Request $request, int $id)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['success' => false, 'message' => 'Nao autenticado'], 401);
            }

            return redirect('/login');
        }

        $cliente = Cliente::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (! $cliente) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['success' => false, 'message' => 'Cliente nao encontrado'], 404);
            }
            abort(404);
        }

        // Empresa própria: redirect to /app/minha-empresa
        if ($cliente->is_empresa_propria) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['redirect' => '/app/minha-empresa']);
            }

            return redirect('/app/minha-empresa');
        }

        // Mesmo recorte da lista de /app/participantes (`excludingEmpresaPropria`): sem ele o botão
        // dizia "Participantes (1)" e a lista abria vazia quando o único vínculo era a própria empresa.
        $cliente->loadCount(['participantes' => fn ($query) => $query->where('user_id', Auth::id())->excludingEmpresaPropria()]);

        // A faixa de KPIs saiu do perfil, mas a paginação de notas continua no fluxo cadastral.
        $notasFiscais = $this->notaFiscalService->listarUnificadas(
            (int) Auth::id(),
            ['cliente_id' => $cliente->id],
            10,
            1,
            "/app/cliente/{$id}/notas"
        );
        $totalNotas = $notasFiscais->total();

        $showView = self::AUTH_VIEW_PREFIX.'clientes.show';

        $viewData = [
            'cliente' => $cliente,
            'notasAjaxUrl' => "/app/cliente/{$id}/notas",
            'notasContexto' => 'cliente',
            'notasEntityId' => $cliente->id,
            'historicoConsultasPerfil' => $this->perfilConsultaHistorico->paraCliente($cliente),
            // Consolidado fiscal ACUMULADO (todas as importações EFD deste cliente):
            // resumo tributário por CFOP/CST/alíquota — a visão que o varejo (NFC-e, sem
            // detalhe por item) precisa.
            'consolidadoFiscal' => $this->consolidadoFiscal
                ->porCliente($cliente->id, (int) Auth::id()),
        ];

        $viewData['planos'] = \App\Models\MonitoramentoPlano::ativos();

        $snapshot = app(\App\Services\Perfis\PerfilCnpjSnapshotService::class)
            ->resolver((int) Auth::id(), (string) $cliente->documento);
        $ultimaConsultaCliente = $snapshot['ultima_consulta'];
        $dadosConsultaCliente = $snapshot['dados'];
        $scorePersistidoCliente = $snapshot['score'];
        $scoreCliente = $scorePersistidoCliente
            ? [
                'score_total' => $scorePersistidoCliente->score_total,
                'classificacao' => $scorePersistidoCliente->classificacao,
                'eixos' => $scorePersistidoCliente->eixos,
                'cobertura' => (array) $scorePersistidoCliente->cobertura,
            ]
            : $ultimaConsultaCliente?->calcularScore();
        $viewData['score'] = $scoreCliente;
        $viewData['score_detalhamento'] = $scoreCliente
            ? app(\App\Services\RiskScoreService::class)->detalharParaAtor($scoreCliente['eixos'] ?? null)
            : [];

        $fontesConsulta = $ultimaConsultaCliente
            ? array_values(array_filter(
                $this->detalhePresenter->blocos($ultimaConsultaCliente),
                fn (array $bloco) => ($bloco['chave'] ?? null) !== 'cadastro'
            ))
            : [];
        $certidoesConsulta = $ultimaConsultaCliente
            ? $this->detalhePresenter->certidoes($ultimaConsultaCliente)
            : [];
        $fiscalResumo = app(\App\Services\Consultas\ClienteFiscalResumoService::class)
            ->paraClientes((int) Auth::id(), [$cliente->id], true)[$cliente->id] ?? null;
        $alertasPerfil = Alerta::doUsuario((int) Auth::id())
            ->ativos()
            ->where('cliente_id', $cliente->id)
            ->orderByDesc('prioridade')
            ->limit(10)
            ->get()
            ->map(fn (Alerta $alerta) => [
                'severidade' => $alerta->severidade,
                'titulo' => $alerta->titulo,
                'descricao' => $alerta->descricao,
            ])
            ->all();

        if ($alertasPerfil === [] && $ultimaConsultaCliente) {
            $alertasPerfil = app(\App\Services\ParecerFiscalService::class)
                ->gerar($ultimaConsultaCliente->getParecerFiscalPayload());
        }

        $viewData['perfilCnpj'] = [
            'is_cpf' => $cliente->is_cpf,
            'alertas' => $alertasPerfil,
            'cadastro' => app(\App\Services\Perfis\PerfilCnpjViewData::class)
                ->cadastro($cliente, $dadosConsultaCliente, $ultimaConsultaCliente?->consultado_em),
            'score_detalhamento' => $viewData['score_detalhamento'],
            'score_total' => $scoreCliente['score_total'] ?? null,
            'score_classificacao' => $scoreCliente['classificacao'] ?? 'nao_avaliado',
            'score_cobertura' => (array) ($scoreCliente['cobertura'] ?? []),
            'score_atualizado_em' => $scorePersistidoCliente?->ultima_consulta_em ?? $ultimaConsultaCliente?->consultado_em,
            'fontes_consulta' => $fontesConsulta,
            'certidoes_consulta' => $certidoesConsulta,
            'ultima_consulta' => $ultimaConsultaCliente,
            'fiscal' => $fiscalResumo,
            'produtos' => $fiscalResumo['top_produtos'] ?? [],
            'cfops' => $fiscalResumo['top_cfops'] ?? [],
            'notas' => $notasFiscais,
            'total_notas' => $totalNotas,
            'notas_ajax_url' => "/app/cliente/{$id}/notas",
            'notas_contexto' => 'cliente',
            'entity_id' => $cliente->id,
            'historico' => $viewData['historicoConsultasPerfil'],
            'documento' => $cliente->documento,
        ];

        $viewData['executivo'] = $this->perfilExecutivo->montar($cliente, $viewData['perfilCnpj'], $request);

        if ($this->isAjaxRequest($request)) {
            // Modal requests send Accept: application/json — return JSON for the modal to populate
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'cliente' => [
                        'id' => $cliente->id,
                        'nome' => $cliente->nome,
                        'razao_social' => $cliente->razao_social,
                        'documento_formatado' => $cliente->documento_formatado,
                        'tipo_pessoa' => $cliente->tipo_pessoa,
                        'email' => $cliente->email,
                        'telefone' => $cliente->telefone,
                        'ativo' => $cliente->ativo,
                        'is_empresa_propria' => $cliente->is_empresa_propria,
                        'uf' => $cliente->uf,
                        'cep' => $cliente->cep,
                        'municipio' => $cliente->municipio,
                        'created_at' => $cliente->created_at?->format('d/m/Y H:i'),
                    ],
                    'stats' => [
                        'total_participantes' => $cliente->participantes_count,
                        'total_notas' => $totalNotas,
                    ],
                ]);
            }

            // SPA navigation sends Accept: text/html — return HTML view
            return view($showView, $viewData);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $showView,
        ], $viewData));
    }

    /**
     * Gera e baixa o dossiê completo do cliente em PDF.
     */
    public function clienteDossiePdf(Request $request, int $id)
    {
        if (! Auth::check()) {
            return redirect('/login');
        }

        $cliente = Cliente::where('id', $id)
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $arquivo = 'dossie_'.Documento::normalizar((string) $cliente->documento).'.pdf';

        // ?top=10|20|50 → inclui os top N participantes por volume EFD junto no PDF
        // (via pipeline do dossiê em lote com 1 cliente). Sem/0 → só o cliente.
        $top = (int) $request->query('top', 0);
        if (in_array($top, \App\Services\Clientes\DossieLoteBuilder::TOPS_VALIDOS, true)) {
            $dados = app(\App\Services\Clientes\DossieLoteBuilder::class)
                ->montar((int) Auth::id(), [$cliente->id], $top);
            $dados['gerado_em'] = HoraBr::agora();

            // Dossiês multiplicam páginas/tabelas no dompdf — mesmos tetos do lote/BI.
            LimiteMemoria::garantir('1024M');
            set_time_limit(240);

            return $this->comTokenDownload(
                \App\Support\PdfReport::render('reports.dossie.lote', $dados, 'portrait')
                    ->download($arquivo),
                $request
            );
        }

        $dados = app(\App\Services\Clientes\DossieClienteBuilder::class)->montar($cliente);

        // ?formato=xlsx → planilha no modelo de design aprovado (mesma fonte do PDF)
        if ($request->query('formato') === 'xlsx') {
            return $this->comTokenDownload(
                app(\App\Services\Dossie\DossieXlsxBuilder::class)
                    ->download($dados, $cliente, str_replace('.pdf', '.xlsx', $arquivo)),
                $request
            );
        }

        return $this->comTokenDownload(
            \App\Support\PdfReport::render('reports.dossie.cliente', $dados, 'portrait')
                ->download($arquivo),
            $request
        );
    }

    /**
     * Notas fiscais unificadas do cliente (AJAX pagination).
     */
    public function clienteNotas(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response('Nao autenticado', 401);
        }

        $userId = (int) Auth::id();
        $cliente = Cliente::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        $page = max(1, (int) $request->get('page', 1));
        $notas = $this->notaFiscalService->listarUnificadas(
            $userId,
            ['cliente_id' => $cliente->id],
            10,
            $page,
            "/app/cliente/{$id}/notas"
        );

        return view('autenticado.partials.notas-fiscais-card', [
            'notas' => $notas,
            'totalNotas' => $notas->total(),
            'ajaxUrl' => "/app/cliente/{$id}/notas",
            'contexto' => 'cliente',
            'entityId' => $cliente->id,
        ]);
    }

    public function perfil(Request $request)
    {
        $perfilView = self::AUTH_VIEW_PREFIX.'usuario.perfil';

        if (! view()->exists($perfilView)) {
            abort(404);
        }

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Você não está logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $user = Auth::user();
        $accountOwner = app()->bound(\App\Support\AccountContext::class)
            ? app(\App\Support\AccountContext::class)->owner()
            : $user;

        $saldoReais = (($accountOwner->credits ?? 0));

        $dadosPerfil = [
            'user' => $user,
            'saldoReais' => $saldoReais,
            'trialAtivo' => $accountOwner->hasActiveTrial(),
            'trialExpiraEm' => $accountOwner->trial_expires_at,
            'trialCreditosRestantes' => $accountOwner->trial_credits_remaining,
        ];

        if ($this->isAjaxRequest($request)) {
            return view($perfilView, $dadosPerfil);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $perfilView,
        ], $dadosPerfil));
    }

    public function atualizarPerfil(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login'], 401);
        }

        $dados = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sobrenome' => ['nullable', 'string', 'max:255'],
            'telefone' => ['nullable', 'string', 'max:20', new \App\Rules\TelefoneBr],
            // CPF do solicitante das certidões judiciais (CEAT). Opcional; DV validado quando presente.
            'cpf' => ['nullable', 'string', 'max:14', new \App\Rules\CpfValido],
        ]);

        $user = Auth::user();
        $user->name = $dados['name'];
        if ($request->has('sobrenome')) {
            $user->sobrenome = $dados['sobrenome'];
        }
        if ($request->has('telefone')) {
            // Só dígitos, sempre (decisão do Felipe, 20/11/2026): a máscara é da tela, não do dado.
            $user->telefone = preg_replace('/\D/', '', (string) ($dados['telefone'] ?? ''));
        }
        if ($request->has('cpf')) {
            $novoCpf = \App\Support\Cpf::digitos($dados['cpf'] ?? '') ?: null;
            // CPF salvo trava no perfil (decisão do Felipe, 20/11/2026): é o documento do
            // solicitante das certidões. Correção só pelo admin, na edição do usuário.
            if ($user->cpf && $novoCpf !== $user->cpf) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cpf' => 'O CPF não pode ser alterado depois de salvo. Para corrigir, fale com o suporte.',
                ]);
            }
            $user->cpf = $novoCpf;
        }
        $user->save();

        if ($this->isAjaxRequest($request)) {
            return response()->json([
                'success' => true,
                'user' => [
                    'name' => $user->name,
                    'sobrenome' => $user->sobrenome,
                    'telefone' => $user->telefone,
                    'cpf' => $user->cpf,
                ],
                'pendencias_cadastro' => \App\Support\PendenciasCadastro::paraUsuario($user),
            ]);
        }

        return redirect('/app/perfil')->with('status', 'Perfil atualizado.');
    }

    public function atualizarSenha(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login'], 401);
        }

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = Auth::user();
        $user->password = $request->input('password');
        $user->save();

        if ($this->isAjaxRequest($request)) {
            return response()->json(['success' => true]);
        }

        return redirect('/app/perfil')->with('status', 'Senha alterada.');
    }

    public function alertas(Request $request)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['success' => false, 'redirect' => '/login']);
            }

            return redirect('/login');
        }

        $userId = Auth::id();
        $clientes = Cliente::where('user_id', $userId)
            ->select('id', 'razao_social')
            ->orderBy('razao_social')
            ->get();

        $resumo = $this->alertaCentralService->obterResumo($userId);

        $data = ['clientes' => $clientes, 'resumo' => $resumo];

        if ($this->isAjaxRequest($request)) {
            return view('autenticado.alertas.central', $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => 'autenticado.alertas.central',
        ], $data));
    }

    public function alertasDados(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        $userId = Auth::id();
        $filtros = [
            'status' => $request->input('status', 'ativo'),
            'severidade' => $request->input('severidade'),
            'categoria' => $request->input('categoria'),
            'cliente_id' => $request->input('cliente_id'),
            'busca' => $request->input('busca'),
            'ordem' => in_array($request->input('ordem'), ['risco', 'prazo'], true) ? $request->input('ordem') : null,
            // Vertical do catálogo de alertas. Validada no serviço (whitelist de User::VISOES);
            // ausente = todas, que é como a Central abre.
            'vertical' => $request->input('vertical'),
        ];

        $alertas = $this->alertaCentralService->obterAlertas($userId, $filtros);

        return response()->json($alertas);
    }

    public function alertasResumo(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        return response()->json($this->alertaCentralService->obterResumo(Auth::id()));
    }

    public function alertasEvolucao(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        return response()->json($this->alertaCentralService->obterEvolucao(Auth::id()));
    }

    public function alertasMarcarStatus(Request $request, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        $request->validate([
            'status' => 'required|in:ativo,visto,resolvido,ignorado',
            'notas' => 'nullable|string|max:1000',
        ]);

        $alerta = $this->alertaCentralService->marcarStatus(
            $id,
            Auth::id(),
            $request->input('status'),
            $request->input('notas'),
            app(AccountContext::class)->actor()->id,
        );

        return response()->json(['success' => true, 'alerta' => $alerta]);
    }

    public function alertasMarcarStatusLote(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        $request->validate([
            'ids' => 'required|array|max:1000',
            'ids.*' => 'integer',
            'status' => 'required|in:ativo,visto,resolvido,ignorado',
            'notas' => 'nullable|string|max:1000',
        ]);

        $total = $this->alertaCentralService->marcarStatusEmLote(
            $request->input('ids'),
            Auth::id(),
            $request->input('status'),
            $request->input('notas'),
            app(AccountContext::class)->actor()->id,
        );

        return response()->json([
            'success' => true,
            'total' => $total,
            'resumo' => $this->alertaCentralService->obterResumo(Auth::id()),
        ]);
    }

    public function alertasRecalcular(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'redirect' => '/login']);
        }

        $resultado = $this->alertaCentralService->recalcular(Auth::id());
        $resumo = $this->alertaCentralService->obterResumo(Auth::id());

        return response()->json([
            'success' => true,
            'resultado' => $resultado,
            'resumo' => $resumo,
        ]);
    }

    /**
     * Gera o PDF da Central de Alertas (padrão de export do design system:
     * download nativo via <x-download-button>). Escopo por cliente opcional (`cliente_id`).
     */
    public function alertasExportarPdf(Request $request)
    {
        if (! Auth::check()) {
            return redirect('/login');
        }

        $clienteParam = $request->query('cliente_id');
        $clienteId = ($clienteParam !== null && ctype_digit((string) $clienteParam)) ? (int) $clienteParam : null;

        $grupos = $this->alertaCentralService->alertasAtivosAgrupados(Auth::id(), null, $clienteId);

        $total = array_sum(array_map(fn ($g) => $g['alertas']->count(), $grupos));

        abort_if($total === 0, 404, 'Nenhum alerta ativo para exportar.');

        // Materialidade do recorte exportado (soma o valor em risco dos alertas incluídos).
        $valorRiscoTotal = array_sum(array_map(
            fn ($g) => (float) $g['alertas']->sum('valor_risco'),
            $grupos
        ));

        $arquivo = 'alertas-'.now()->format('Y-m-d').'.pdf';

        $pdf = \App\Support\PdfReport::render('reports.alertas', [
            'grupos' => $grupos,
            'total' => $total,
            'valorRiscoTotal' => round($valorRiscoTotal, 2),
            'geradoEm' => now(),
            'hashDoc' => \App\Support\PdfReport::hashDocumento(Auth::id(), 'alertas', $total),
        ], 'portrait');

        $pdf = \App\Support\Reports\SenhaPdf::aplicar($pdf, $request);

        // Cookie de download p/ o spinner do <x-download-button> saber que o arquivo chegou.
        return $this->comTokenDownload($pdf->download($arquivo), $request);
    }

    /**
     * Resolve o `cliente_id` opcional e devolve os grupos de alertas ativos do recorte,
     * abortando 404 quando não há nada para exportar. Base comum de CSV/XLSX/PDF.
     *
     * @return array<int,array{key:string,label:string,cor:string,alertas:\Illuminate\Support\Collection}>
     */
    private function alertasGruposParaExport(Request $request): array
    {
        $clienteParam = $request->query('cliente_id');
        $clienteId = ($clienteParam !== null && ctype_digit((string) $clienteParam)) ? (int) $clienteParam : null;

        $grupos = $this->alertaCentralService->alertasAtivosAgrupados(Auth::id(), null, $clienteId);

        $total = array_sum(array_map(fn ($g) => $g['alertas']->count(), $grupos));
        abort_if($total === 0, 404, 'Nenhum alerta ativo para exportar.');

        return $grupos;
    }

    /**
     * Central de Alertas em CSV (padrão canônico CsvExport: BOM + delimitador ";").
     * Uma linha por alerta ativo; escopo por cliente opcional (`cliente_id`).
     */
    public function alertasExportarCsv(Request $request)
    {
        if (! Auth::check()) {
            return redirect('/login');
        }

        $grupos = $this->alertasGruposParaExport($request);

        $sevLabel = ['alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];
        $fmtRs = fn ($v) => number_format((float) $v, 2, ',', '.');

        $linhas = [];
        foreach ($grupos as $g) {
            foreach ($g['alertas'] as $a) {
                $sev = (string) $a->severidade;
                $linhas[] = [
                    $g['label'],
                    $sevLabel[$sev] ?? ucfirst($sev),
                    (string) $a->titulo,
                    (string) $a->descricao,
                    $a->cliente?->razao_social ?? '',
                    $a->participante?->razao_social ?? '',
                    $a->participante?->documento ?? '',
                    (int) $a->total_afetados,
                    $fmtRs($a->valor_risco),
                    $a->vence_em?->format('d/m/Y') ?? '',
                    $a->created_at?->format('d/m/Y') ?? '',
                ];
            }
        }

        $colunas = [
            'Classe', 'Severidade', 'Alerta', 'Descrição', 'Cliente',
            'Participante', 'Documento', 'Afetados', 'Em risco (R$)', 'Vence em', 'Criado em',
        ];

        $arquivo = 'alertas-'.now()->format('Y-m-d').'.csv';

        return $this->comTokenDownload(
            \App\Support\CsvExport::download($arquivo, $colunas, $linhas),
            $request
        );
    }

    /**
     * Central de Alertas em XLSX (Resumo por classe + Alertas). Escopo por cliente
     * opcional (`cliente_id`). Espelha as colunas do PDF, com valor em risco numérico.
     */
    public function alertasExportarXlsx(Request $request)
    {
        if (! Auth::check()) {
            return redirect('/login');
        }

        if (! \App\Support\Reports\XlsxReport::disponivel()) {
            abort(503, 'Exportação XLSX indisponível.');
        }

        $grupos = $this->alertasGruposParaExport($request);

        $arquivo = 'alertas-'.now()->format('Y-m-d').'.xlsx';

        return $this->comTokenDownload(
            (new \App\Services\Alertas\Export\AlertaXlsxBuilder)->download($grupos, $arquivo),
            $request
        );
    }

    /**
     * Anexa o cookie `bi_download=<token>` à resposta de download quando o request traz
     * `download_token` — o spinner do <x-download-button> faz poll da PRESENÇA do cookie
     * pra saber que o arquivo chegou (mesmo mecanismo do BI). httpOnly=false: o JS lê.
     */
    private function comTokenDownload($response, Request $request)
    {
        $token = $request->get('download_token');
        if ($token) {
            $response->headers->setCookie(cookie('bi_download', (string) $token, 1, '/', null, null, false));
        }

        return $response;
    }

    /**
     * Histórico/auditoria de ações sobre alertas (quem, quando, de→para, nota).
     * Escopado ao usuário (via alertas.user_id). Filtros: ação, cliente, período.
     */
    public function alertasHistorico(Request $request)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['success' => false, 'redirect' => '/login']);
            }

            return redirect('/login');
        }

        $userId = Auth::id();

        $acaoValida = ['criado', 'resolvido', 'ignorado', 'visto', 'reaberto', 'auto_resolvido', 'reativado'];
        $acao = in_array($request->query('acao'), $acaoValida, true) ? $request->query('acao') : null;
        $clienteParam = $request->query('cliente_id');
        $clienteId = ($clienteParam !== null && ctype_digit((string) $clienteParam)) ? (int) $clienteParam : null;
        $periodo = in_array($request->query('periodo'), ['30', '90', '365'], true) ? (int) $request->query('periodo') : null;

        $query = \App\Models\AlertaAuditoria::query()
            ->whereHas('alerta', fn ($q) => $q->where('user_id', $userId))
            ->with(['alerta:id,tipo,titulo,categoria,cliente_id', 'alerta.cliente:id,razao_social'])
            ->when($acao, fn ($q) => $q->where('acao', $acao))
            ->when($periodo, fn ($q) => $q->where('created_at', '>=', now()->subDays($periodo)))
            ->when($clienteId, fn ($q) => $q->whereHas('alerta', fn ($a) => $a->where('cliente_id', $clienteId)))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $eventos = $query->paginate(30)->withQueryString();

        $clientes = Cliente::where('user_id', $userId)
            ->select('id', 'razao_social')
            ->orderBy('razao_social')
            ->get();

        $data = [
            'eventos' => $eventos,
            'clientes' => $clientes,
            'filtroAcao' => $acao,
            'filtroCliente' => $clienteId,
            'filtroPeriodo' => $periodo,
        ];
        $viewName = self::AUTH_VIEW_PREFIX.'alertas.historico';

        if ($this->isAjaxRequest($request)) {
            return view($viewName, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $viewName], $data));
    }

    public function alertaDetalhes(Request $request, int $id)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json(['success' => false, 'redirect' => '/login']);
            }

            return redirect('/login');
        }

        $userId = Auth::id();

        $alerta = Alerta::where('id', $id)
            ->where('user_id', $userId)
            ->with(['cliente', 'participante'])
            ->firstOrFail();

        $data = [
            'alerta' => $alerta,
            'guia' => $this->guiaAlertaService->para($alerta),
        ];
        $viewName = self::AUTH_VIEW_PREFIX.'alertas.show';

        if ($this->isAjaxRequest($request)) {
            return view($viewName, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $viewName,
        ], $data));
    }

    // ==================== USUÁRIO ====================

    public function configuracoes(Request $request)
    {
        $configuracoesView = self::AUTH_VIEW_PREFIX.'usuario.configuracoes';

        if (! view()->exists($configuracoesView)) {
            abort(404);
        }

        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Você não está logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $user = Auth::user();

        // Só o que a view consome. (Antes montava 'recursos'/'preferencias'/'resumo' e
        // rodava a query `empresaPropria()` — nada disso é renderizado.)
        $data = [
            'user' => $user,
            'configuracoes' => [
                'notificacoes' => [
                    'email_ativo' => ! empty($user->email),
                    'alertas_operacionais' => (bool) $user->alertas_operacionais,
                    'alertas_monitoramento' => (bool) $user->alertas_monitoramento,
                    // A ENTREGA da consulta por e-mail (kit de documentos anexo), não um alerta de
                    // risco — por isso toggle próprio e não `alertas_operacionais`.
                    'email_consulta_concluida' => (bool) $user->email_consulta_concluida,
                    'whatsapp_avisos' => (bool) $user->whatsapp_avisos,
                    'resumo_periodico' => (bool) $user->resumo_periodico,
                    'alertas_severidade_minima' => $user->alertas_severidade_minima ?? 'media',
                    'resumo_frequencia' => $user->resumo_frequencia ?? 'semanal',
                    // Cadência do monitoramento processual: quando a movimentação chega.
                    // Ver docs/verticais/advocacia/feats/digest-e-alertas.md (F4).
                    'alertas_monitoramento_cadencia' => $user->cadenciaMonitoramento(),
                    // Escada de aviso de vencimento de certidão. Devolve o CSV normalizado pelos
                    // helpers (não a coluna crua), para o `@selected` do blade casar mesmo quando
                    // a coluna tiver lixo ou uma escada que saiu do catálogo.
                    'alertas_certidao_antecedencia' => implode(',', $user->faixasCertidaoAntes()),
                    'alertas_certidao_pos_vencimento' => implode(',', $user->faixasCertidaoPosVencimento()),
                ],
                // Fonte única dos dois selects — o blade não repete a lista de escadas.
                'escadas_certidao' => [
                    'antes' => self::escadasCertidao('antes'),
                    'pos' => self::escadasCertidao('pos'),
                ],
            ],
        ];

        if ($this->isAjaxRequest($request)) {
            return view($configuracoesView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $configuracoesView,
        ], $data));
    }

    /**
     * Escadas de vencimento de certidão oferecidas no perfil — fonte única do select E da
     * validação do PATCH, para os dois nunca discordarem sobre o que é aceitável.
     *
     * Faz duas coisas que o `config()` cru não faz:
     *
     * 1. **Aplica o teto do produto** (`certidoes.alerta_vencida_ate_dias`). O config já dizia que
     *    escada nenhuma pode pedir lembrete além dele, mas nada obrigava: o detector capa com
     *    `min(max($faixasPos), $teto)` em silêncio, então uma escada "Até 60 dias depois" ficaria
     *    na tela entregando 30. Escada fora do teto não é oferecida — o rótulo nunca mente.
     * 2. **Devolve as chaves como STRING.** `'1' => …` no config PHP vira `int 1` (chave numérica
     *    canônica é normalizada pela linguagem), e daí em diante a comparação estrita do
     *    `in_array(…, true)` e o `@selected` do blade precisavam de cast espalhado.
     *
     * @return array<string, string>
     */
    private static function escadasCertidao(string $lado): array
    {
        $teto = (int) config('certidoes.alerta_vencida_ate_dias', 30);
        $escadas = (array) config("certidoes.alerta_escadas_{$lado}", []);
        $saida = [];

        foreach ($escadas as $csv => $rotulo) {
            $faixas = array_map('intval', array_filter(explode(',', (string) $csv), fn ($i) => trim($i) !== ''));

            // Só o lado PÓS tem teto: ele é o alcance do lembrete depois do vencimento. A
            // antecedência é a janela de aviso e não consome nada além de olhar mais longe.
            if ($lado === 'pos' && $faixas !== [] && max($faixas) > $teto) {
                continue;
            }

            $saida[(string) $csv] = (string) $rotulo;
        }

        return $saida;
    }

    public function atualizarNotificacaoConfiguracao(Request $request)
    {
        // Campos booleanos (on/off) e de frequência (enum) num único endpoint. Cada
        // enum valida contra seus valores permitidos; o resto é boolean.
        $enums = [
            'alertas_severidade_minima' => ['media', 'alta'],
            'resumo_frequencia' => ['semanal', 'mensal'],
            'alertas_monitoramento_cadencia' => \App\Models\User::CADENCIAS_MONITORAMENTO,
            // As escadas de certidão gravam as FAIXAS (CSV), não o nome de um preset — as chaves
            // do config são o vocabulário aceito. Trocar o select por chips um dia é relaxar esta
            // regra, sem migration nem traduzir enum em produção.
            'alertas_certidao_antecedencia' => array_map('strval', array_keys(self::escadasCertidao('antes'))),
            'alertas_certidao_pos_vencimento' => array_map('strval', array_keys(self::escadasCertidao('pos'))),
        ];

        // `campo` PRECISA ser string antes de virar chave: um array no payload fazia o
        // cast `(string)` emitir "Array to string conversion" → ErrorException → 500.
        // Input malformado tem que dar 422, não derrubar o endpoint.
        $bruto = $request->input('campo');
        $campo = is_string($bruto) ? $bruto : '';

        if (isset($enums[$campo])) {
            // `present` + `nullable`, não `required`: a escada "Não lembrar depois de vencida" É a
            // string VAZIA, e o middleware `ConvertEmptyStringsToNull` do Laravel a transforma em
            // null antes de chegar aqui. Com `required`/`string` o usuário levava 422 tentando
            // desligar o lembrete; o null volta a ser '' logo abaixo, e o `Rule::in` continua
            // barrando qualquer valor que não esteja no catálogo.
            $payload = $request->validate([
                'campo' => ['required', 'string'],
                'valor' => ['present', 'nullable', 'string', Rule::in($enums[$campo])],
            ]);
            $valor = (string) ($payload['valor'] ?? '');

            // Só campo que oferece a escada vazia aceita ''. Nos outros enums o vazio não está no
            // catálogo e teria passado pelo `nullable` sem ser conferido.
            if ($valor === '' && ! in_array('', $enums[$campo], true)) {
                abort(422, 'Valor inválido para este campo.');
            }
        } else {
            $payload = $request->validate([
                'campo' => ['required', 'string', Rule::in([
                    'alertas_operacionais',
                    'alertas_monitoramento',
                    'email_consulta_concluida',
                    'whatsapp_avisos',
                    'resumo_periodico',
                ])],
                'valor' => ['required', 'boolean'],
            ]);
            $valor = (bool) $payload['valor'];
        }

        $user = Auth::user();
        $user->{$payload['campo']} = $valor;
        $user->save();

        return response()->json([
            'success' => true,
            'campo' => $payload['campo'],
            'valor' => $user->{$payload['campo']},
        ]);
    }

    /**
     * `/app/faixa-comercial` — para onde o saldo foi e qual faixa de desconto ele encontra.
     *
     * 🔴 O dinheiro vem do LEDGER (`credit_transactions` via `ExtratoConsumoService`), não de
     * `consulta_lotes.creditos_cobrados`: aquela coluna é o bruto da abertura do lote, não
     * desconta estorno, conta reconsulta como consulta nova e desconhece clearance,
     * monitoramento e vigilância. A tela chegou a somar 3x o gasto real por ler dali.
     */
    public function meuPlano(Request $request)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Voce nao esta logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $user = Auth::user();
        $periodo = $this->extratoConsumo->resolverPeriodo($request->query('periodo'));

        $resumo = $this->extratoConsumo->resumo($user, $periodo['inicio'], $periodo['fim']);
        $porProduto = $this->extratoConsumo->porProduto($user, $periodo['inicio'], $periodo['fim']);

        // Desconto de tier incide sobre preço POR USO — consultas, monitoramento processual,
        // vigilância e monitoramento de CNPJ (que também precifica pelo catálogo à la carte).
        // Clearance tem preço fechado e add-on é assinatura: nenhum dos dois entra na conta.
        $elegiveis = ['consultas', 'processos', 'vigilancia', 'monitoramento_cnpj'];
        $consumoElegivel = array_sum(array_map(
            fn (array $g) => $g['liquido'],
            array_filter($porProduto, fn (array $g) => in_array($g['chave'], $elegiveis, true)),
        ));

        $planoView = self::AUTH_VIEW_PREFIX.'plano.index';

        $data = [
            'periodo' => $periodo,
            'saldoAtual' => app(\App\Services\SaldoService::class)->getBalance($user),
            'resumo' => $resumo,
            'porProduto' => $porProduto,
            'consumoMensal' => $this->extratoConsumo->mensal($user),
            'extrato' => $this->extratoConsumo->extrato($user, $periodo['inicio'], $periodo['fim']),
            'faixaPlano' => $this->faixaComercial->doPlano($user, (float) $consumoElegivel),
            'faixaMonitoramento' => $this->faixaComercial->doMonitoramento($user),
            'trialResumo' => $this->buildTrialResumo($user),
        ];

        if ($this->isAjaxRequest($request)) {
            return view($planoView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $planoView,
        ], $data));
    }

    public function saldo(Request $request)
    {
        if (! Auth::check()) {
            if ($this->isAjaxRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Voce nao esta logado',
                    'redirect' => '/login',
                ]);
            }

            return redirect('/login');
        }

        $user = Auth::user();
        $pricing = $this->pricingCatalogService->getCommercialSummaryForUser($user);

        $saldoAtual = (float) $user->credits;

        $totalRecebido = (float) SaldoTransacao::where('user_id', $user->id)
            ->where('amount', '>', 0)
            ->sum('amount');

        $totalConsumido = (float) abs(SaldoTransacao::where('user_id', $user->id)
            ->where('amount', '<', 0)
            ->sum('amount'));

        $ultimaEntrada = SaldoTransacao::where('user_id', $user->id)
            ->where('amount', '>', 0)
            ->orderBy('created_at', 'desc')
            ->first();

        $historicoSaldo = SaldoTransacao::where('user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);

        $saldoView = self::AUTH_VIEW_PREFIX.'saldo.index';

        $data = [
            'saldoAtual' => $saldoAtual,
            'totalRecebido' => $totalRecebido,
            'totalConsumido' => $totalConsumido,
            'ultimaEntrada' => $ultimaEntrada,
            'historicoSaldo' => $historicoSaldo,
            'pricing' => $pricing,
            'trialResumo' => $this->buildTrialResumo($user),
            'recargaAtual' => \App\Models\RecargaAutomatica::where('user_id', $user->id)->first(),
            // As três etapas (valor → Pix, cartão ou boleto → comprovante) acontecem nesta tela, no Asaas.
            'pedirDocumento' => ! $user->cpf && ! $user->cnpj,
        ];

        if ($this->isAjaxRequest($request)) {
            return view($saldoView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $saldoView,
        ], $data));
    }

    /**
     * Planos de assinatura. A vitrine e o checkout leem preços, saldo,
     * assentos e capabilities do catálogo `subscription_plans`.
     */
    public function planos(Request $request)
    {
        if (! Auth::check()) {
            return $this->isAjaxRequest($request)
                ? response()->json(['success' => false, 'message' => 'Voce nao esta logado', 'redirect' => '/login'])
                : redirect('/login');
        }

        $user = Auth::user();
        $planos = \App\Models\SubscriptionPlan::allActive();
        $planoAtual = (new \App\Services\Entitlements\EntitlementService)->planFor($user);
        $assinatura = $user->subscription()->with('plan')->first();

        $planosView = self::AUTH_VIEW_PREFIX.'planos.index';
        $data = [
            'planos' => $planos,
            'planoAtualCodigo' => $planoAtual->codigo,
            'planoAtualOrdem' => (int) $planoAtual->ordem,
            'planoAtualCategoria' => $planoAtual->categoria(),
            'assinaturaAtual' => $assinatura,
            // Assinatura pelo Asaas: fatura com boleto, Pix ou cartão, sem teto de valor.
            'pedirDocumento' => ! $user->cpf && ! $user->cnpj,
            // Checkout assistido de assinatura é VENDA, não defeito: canal comercial.
            'whatsappUrl' => (string) config('support.comercial_whatsapp_url'),
        ];

        if ($this->isAjaxRequest($request)) {
            return view($planosView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $planosView], $data));
    }

    public function checkout(Request $request, string $pacote)
    {
        $dados = $this->pricingCatalogService->resolveCheckoutSelection($pacote, $request->query('amount'), $request->user());

        if (! $dados) {
            return redirect()
                ->route('app.saldo')
                ->withErrors([
                    'amount' => 'Informe um valor válido a partir de R$ '.number_format($this->pricingCatalogService->minimoPara($request->user()), 0, ',', '.').'.',
                ]);
        }

        $checkoutView = self::AUTH_VIEW_PREFIX.'plano.checkout';
        $data = [
            'pacote' => $dados,
            'pricing' => $this->pricingCatalogService->getCommercialSummaryForUser(Auth::user()),
            // Asaas: QR Pix na tela + página com boleto e cartão.
            'pedirDocumento' => ! Auth::user()->cpf && ! Auth::user()->cnpj,
        ];

        if ($this->isAjaxRequest($request)) {
            return view($checkoutView, $data);
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $checkoutView], $data));
    }

    private function buildTrialResumo($user): array
    {
        $expiresAt = $user->trial_expires_at;
        $hasTrial = (bool) $user->trial_used;
        $isActive = $hasTrial && $expiresAt && now()->lt($expiresAt);
        $isExpired = $hasTrial && $expiresAt && now()->gte($expiresAt);

        return [
            'has_trial' => $hasTrial,
            'is_active' => $isActive,
            'is_expired' => $isExpired,
            'started_at' => $user->trial_started_at,
            'expires_at' => $expiresAt,
            'days_remaining' => $isActive && $expiresAt ? max(0, now()->diffInDays($expiresAt, false)) : 0,
            'granted' => (float) $user->trial_credits_granted,
            'remaining' => (float) $user->trial_credits_remaining,
            'expired' => (float) $user->trial_credits_expired,
        ];
    }
}
