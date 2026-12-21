<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\Cliente;
use App\Models\Participante;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\Relatorios\TrilhaRelatorio;
use App\Support\AccountContext;
use App\Support\BuscaAlvos;
use App\Support\Consultas\AcordoComercial;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\MunicipiosIbge;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * `/app/relatorios` — o R1 (relatório de pessoa ou empresa). Spec: docs/produtos/relatorios/r1-pessoa-empresa.md.
 *
 * 🔴 Gate de PRODUTO: só quem `RelatorioPedidoService::liberadoPara()` pede. Quem
 * não pode vê os cards "Em breve" e nenhum formulário; o POST responde 403 — a tela não é a trava.
 */
class RelatoriosController extends Controller
{
    use RespondeAjax;

    private const VIEW = 'autenticado.relatorios.index';

    private const LAYOUT = 'autenticado.layouts.app';

    public function __construct(
        private RelatorioPedidoService $pedidos,
        private ComposicaoEssencial $composicao,
        private TrilhaRelatorio $trilha,
    ) {}

    public function index(Request $request, DescobrirAlvoRelatorio $descoberta)
    {
        $request->validate([
            'pedido' => 'nullable|integer|min:1',
            'tipo' => ['nullable', 'string', Rule::in(array_keys(RelatorioPedido::TIPOS))],
        ]);
        // Só o pedido aberto na tela leva a trilha; o histórico abaixo usa o payload de sempre.
        $pedidoSelecionado = null;
        if ($request->filled('pedido')) {
            $judicial = RelatorioPedido::where('user_id', $this->owner()->id)->find((int) $request->input('pedido'));
            if ($judicial && \App\Services\Relatorios\DossieJudicial::ehJudicial($judicial)) {
                abort_unless($this->ator()?->is_admin, 403);

                return redirect()->route('app.relatorios.judicial', ['pedido' => $judicial->id]);
            }
            $selecionado = $this->pedidoDaConta((int) $request->query('pedido'));
            $pedidoSelecionado = $this->pedidos->paraTela($selecionado);
            if (($trilha = $this->trilhaOuNada($selecionado)) !== null) {
                $pedidoSelecionado['trilha'] = $trilha;
            }
        }
        $owner = $this->owner();
        $liberado = RelatorioPedidoService::liberadoPara($this->ator());

        $historico = $liberado
            ? RelatorioPedido::where('user_id', $owner->id)->when(! $this->ator()?->is_admin, fn ($q) => $q->where('tipo', 'not like', 'judicial_%'))->when(! RelatorioPedidoService::completoLiberado($this->ator()), fn ($q) => $q->where('tipo', '!=', 'completo'))->latest('id')->limit(30)->get()
                ->map(fn (RelatorioPedido $p) => $this->pedidos->paraTela($p))->all()
            : [];

        $cobertura = $this->mapaCobertura();

        $data = [
            'tipoInicial' => $request->query('tipo'),
            'descontoRelatoriosPct' => $this->descontoRelatorios($owner),
            'completoLiberado' => RelatorioPedidoService::completoLiberado($this->ator()),
            'precoCompleto' => (float) config('relatorios.precos.completo'),
            'bensLiberado' => RelatorioPedidoService::bensLiberado($this->ator()),
            'inquilinoLiberado' => RelatorioPedidoService::inquilinoLiberado($this->ator()),
            'inquilinoPrecos' => (array) config('relatorios.inquilino.precos', []),
            'inquilinoFinalidade' => (string) config('relatorios.inquilino.finalidade_padrao', ''),
            'fiadorLiberado' => \App\Services\Relatorios\FiadorLocacao::liberadoPara($this->ator()),
            'bensPrecosUf' => app(\App\Services\Relatorios\ComposicaoBens::class)->precosPorUf($owner),
            'liberado' => $liberado,
            'descoberta' => $liberado ? $descoberta->opcoes($owner) : [],
            'historico' => $historico,
            'pedidoSelecionado' => $pedidoSelecionado,
            'cobertura' => $cobertura,
            'observacoesCobertura' => (array) config('relatorios.observacoes_tj', []),
            'ufs' => ComposicaoEssencial::UFS,
            'precoBase' => (float) config('relatorios.precos.essencial'),
            'precoUfExtra' => (float) config('relatorios.precos.uf_extra'),
            'finalidadeMin' => (int) config('advocacia.sensivel.finalidade_min', 10),
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view(self::VIEW, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::LAYOUT, array_merge(['initialView' => self::VIEW], $data));
    }

    public function historico(Request $request)
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        $estudio = $request->boolean('estudio');
        if ($estudio) {
            app(EstudioController::class)->conta();
        }
        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'tipo' => ['nullable', 'string', Rule::in(array_keys(RelatorioPedido::TIPOS))],
            'status' => ['nullable', Rule::in([...RelatorioPedido::ABERTOS, RelatorioPedido::STATUS_PRONTO, RelatorioPedido::STATUS_FALHOU])],
            'data_inicio' => 'nullable|date_format:Y-m-d',
            'data_fim' => ['nullable', 'date_format:Y-m-d', ...($request->filled('data_inicio') ? ['after_or_equal:data_inicio'] : [])],
        ]);
        $query = RelatorioPedido::where('user_id', $this->owner()->id)
            ->when(! $this->ator()?->is_admin, fn ($q) => $q->where('tipo', 'not like', 'judicial_%'))
            ->when(! RelatorioPedidoService::completoLiberado($this->ator()), fn ($q) => $q->where('tipo', '!=', 'completo'));
        if ($busca = trim($filtros['busca'] ?? '')) {
            \App\Services\Consultas\BuscaHistorico::campos($query, ['nome_informado', 'dados_identificacao->nome', 'documento'], $busca);
        }
        foreach (['tipo', 'status'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }
        foreach (['data_inicio' => '>=', 'data_fim' => '<='] as $campo => $operador) {
            if (! empty($filtros[$campo])) {
                $query->whereRaw("(created_at AT TIME ZONE 'UTC' AT TIME ZONE 'America/Sao_Paulo')::date {$operador} ?", [$filtros[$campo]]);
            }
        }
        if ($estudio) {
            $query->paraListagem()->addSelect(['created_at', 'preco_cobrado', 'estornado_em']);
        }
        $paginacao = $query->latest('id')->paginate(20)->withQueryString();
        $data = [
            'historico' => $paginacao->getCollection()->map($estudio
                ? $this->pedidos->resumoParaTela(...)
                : $this->pedidos->paraTela(...))->all(),
            'paginacao' => $paginacao,
            'filtros' => $filtros,
            'tipos' => array_filter(RelatorioPedido::TIPOS, fn ($tipo) => (! str_starts_with($tipo, 'judicial_') || $this->ator()?->is_admin) && ($tipo !== 'completo' || RelatorioPedidoService::completoLiberado($this->ator())), ARRAY_FILTER_USE_KEY),
        ];
        if ($estudio) {
            if ($paginacao->currentPage() > $paginacao->lastPage()) {
                return redirect()->to($paginacao->url($paginacao->lastPage()));
            }

            $data['descontoRelatoriosPct'] = $this->descontoRelatorios($this->owner());
            $paginacao->fragment('pedidos');
            $data['precoJudicial'] = $this->ator()?->is_admin
                ? min(array_column(\App\Services\Relatorios\DossieJudicial::CLASSES, 'servico')) : null;
            $data['ofertas'] = array_filter([
                'essencial' => (float) config('relatorios.precos.essencial'),
                'completo' => RelatorioPedidoService::completoLiberado($this->ator())
                    ? (float) config('relatorios.precos.completo') : null,
                'bens' => RelatorioPedidoService::bensLiberado($this->ator())
                    ? (float) config('relatorios.bens.precos.base', 49) : null,
                'inquilino' => RelatorioPedidoService::inquilinoLiberado($this->ator())
                    ? min((float) config('relatorios.inquilino.precos.PF', 29), (float) config('relatorios.inquilino.precos.PJ', 39)) : null,
                'imovel' => \App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara($this->ator())
                    ? (float) config('relatorios.imovel.precos.base', 129) : null,
            ], fn ($preco) => $preco !== null);

            return response()->view('autenticado.investigacao.relatorios', $data)->header('Cache-Control', 'private, no-store');
        }
        $view = 'autenticado.relatorios.historico';

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::LAYOUT, array_merge(['initialView' => $view], $data));
    }

    /** Só lê o catálogo e a saúde local: não consulta fontes externas. */
    public function cobertura(Request $request): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        $dados = $request->validate(['tipo' => 'nullable|in:essencial,completo,inquilino,bens']);

        return response()->json([
            'cobertura' => $this->mapaCobertura($dados['tipo'] ?? 'essencial'),
            'observacoes' => (array) config('relatorios.observacoes_tj', []),
            'precos_bens' => app(\App\Services\Relatorios\ComposicaoBens::class)->precosPorUf($this->owner()),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function mapaCobertura(string $tipo = 'essencial'): array
    {
        $composicao = $tipo === 'inquilino'
            ? app(\App\Services\Relatorios\ComposicaoInquilino::class)
            : $this->composicao;
        $mapa = [];
        foreach (ComposicaoEssencial::UFS as $uf) {
            $mapa[$uf] = [
                'PJ' => $composicao->cobertura($uf, 'PJ'),
                'PF' => $composicao->cobertura($uf, 'PF'),
            ];
        }

        return $mapa;
    }

    public function descobrirAlvo(Request $request, DescobrirAlvoRelatorio $descoberta): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $dados = $request->validate([
            'nome' => 'required|string|max:200',
            'tipo_pessoa' => 'required|in:PF,PJ',
            'finalidade' => "required_if:tipo_pessoa,PF|nullable|string|min:{$min}|max:2000",
            'preco_confirmado' => 'required|numeric|min:0',
            'idempotencia' => 'required|string|min:16|max:80|regex:/^[a-zA-Z0-9-]+$/',
        ]);

        $resultado = $descoberta->executar($this->owner(), $this->ator(), $dados);

        return response()->json($resultado, $resultado['success'] ? 200 : 422);
    }

    /** Sugestões do acervo da conta: mesma busca de Consultas, sem fonte externa ou cobrança. */
    public function alvos(Request $request): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);

        $validated = $request->validate(['busca' => 'required|string|max:100']);
        $busca = trim($validated['busca']);
        $letras = preg_replace('/[^\p{L}]/u', '', $busca);
        if (mb_strlen($letras) < 2 && strlen(BuscaAlvos::digitos($busca)) < 4) {
            return response()->json(['success' => true, 'data' => [], 'aproximada' => false]);
        }

        $ownerId = $this->owner()->id;
        $consultar = function (bool $aproximada) use ($busca, $ownerId) {
            $alvos = collect();
            foreach ([
                ['model' => Cliente::class, 'origem' => 'Cliente', 'colunas' => ['razao_social', 'nome', 'nome_fantasia']],
                ['model' => Participante::class, 'origem' => 'Participante', 'colunas' => ['razao_social', 'nome_fantasia']],
            ] as $fonte) {
                $query = $fonte['model']::query()->where('user_id', $ownerId)->whereNotNull('documento');
                if ($fonte['model'] === Cliente::class) {
                    $query->where('ativo', true);
                }
                if ($aproximada) {
                    BuscaAlvos::aplicarAproximada($query, $busca, $fonte['colunas']);
                    BuscaAlvos::ordenarPorAproximacao($query, $busca, $fonte['colunas']);
                } else {
                    BuscaAlvos::aplicar($query, $busca, $fonte['colunas']);
                    BuscaAlvos::ordenarPorRelevancia($query, $busca, $fonte['colunas']);
                }

                foreach ($query->orderBy('id')->limit(8)->get(array_merge(['id', 'documento', 'uf', 'municipio'], $fonte['colunas'])) as $alvo) {
                    $documento = Documento::normalizar($alvo->documento);
                    if (! in_array(strlen($documento), [11, 14], true)) {
                        continue;
                    }
                    $alvos->push([
                        'documento' => $documento,
                        'documento_formatado' => Documento::formatar($documento),
                        'nome' => $alvo->razao_social ?: ($alvo->nome ?? null) ?: $alvo->nome_fantasia ?: Documento::formatar($documento),
                        'tipo_pessoa' => strlen($documento) === 11 ? 'PF' : 'PJ',
                        'origem' => $fonte['origem'],
                        'uf' => $alvo->uf,
                        'municipio' => $alvo->municipio,
                    ]);
                }
            }

            return $alvos->unique('documento')->take(8)->values();
        };

        $alvos = $consultar(false);
        $aproximada = $alvos->isEmpty() && BuscaAlvos::podeAproximar($busca);
        if ($aproximada) {
            $alvos = $consultar(true);
        }

        return response()->json(['success' => true, 'data' => $alvos, 'aproximada' => $aproximada]);
    }

    /**
     * Antes de pagar: quem é o documento (CNPJ pela Receita, grátis), a UF sugerida, o preço com o
     * desconto do plano e as UFs sem cobertura online.
     */
    public function orcamento(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);

        $validated = $request->validate([
            'tipo' => 'nullable|in:essencial,completo,bens,inquilino',
            'empresas_extras' => 'nullable|integer|min:0|max:15',
            'aprofundar_empresas' => 'nullable|integer|min:0|max:5',
            'documento' => 'required|string|max:20',
            'ufs' => 'nullable|array|max:27',
            'ufs.*' => 'string|size:2',
            // Fiador opcional do R4: o imóvel dele entra pela matrícula (r4-inquilino.md, "Fiador").
            'fiador' => 'nullable|array',
            'fiador.documento' => 'nullable|string|max:20',
            'fiador.nome' => 'required_with:fiador.documento|nullable|string|max:200',
            'fiador.nascimento' => 'nullable|date',
            'fiador.imovel.matricula' => 'required_with:fiador.documento|nullable|string|max:40',
            'fiador.imovel.cartorio' => 'required_with:fiador.documento|nullable|string|max:10',
            'fiador.imovel.municipio' => 'required_with:fiador.documento|nullable|string|max:120',
            'fiador.imovel.uf' => 'required_with:fiador.documento|nullable|string|size:2',
        ], [
            'fiador.nome.required_with' => 'Informe o nome do fiador.',
            'fiador.imovel.matricula.required_with' => 'Informe o número da matrícula do imóvel do fiador.',
            'fiador.imovel.cartorio.required_with' => 'Informe o número do cartório do imóvel do fiador.',
            'fiador.imovel.municipio.required_with' => 'Informe o município do imóvel do fiador.',
            'fiador.imovel.uf.required_with' => 'Informe a UF do imóvel do fiador.',
        ]);

        $tipoRelatorio = $validated['tipo'] ?? 'essencial';
        abort_if($tipoRelatorio === 'completo' && ! RelatorioPedidoService::completoLiberado($this->ator()), 403);
        abort_if($tipoRelatorio === 'bens' && ! RelatorioPedidoService::bensLiberado($this->ator()), 403);
        abort_if($tipoRelatorio === 'inquilino' && ! RelatorioPedidoService::inquilinoLiberado($this->ator()), 403);

        [$documento, $tipo, $erro] = $this->classificar($validated['documento']);
        if ($erro !== null) {
            return response()->json(['success' => false, 'error' => $erro], 422);
        }

        if ($tipoRelatorio === 'completo') {
            try {
                $this->pedidos->validarCompleto($this->owner(), $tipo);
            } catch (\RuntimeException $e) {
                return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
            }
        }
        $identificacao = ['nome' => null, 'uf' => null, 'municipio' => null, 'situacao' => null];
        if ($tipo === 'PJ') {
            $ficha = $fichas->consultar($documento);
            $dados = (array) ($ficha['dados'] ?? []);
            if (($ficha['status'] ?? null) === 'nao_encontrado') {
                return response()->json(['success' => false, 'error' => 'A Receita Federal não conhece este CNPJ.'], 422);
            }
            $identificacao = [
                'nome' => $dados['razao_social'] ?? null,
                'uf' => $dados['endereco']['uf'] ?? null,
                'municipio' => MunicipiosIbge::canonico($dados['endereco']['uf'] ?? null, $dados['endereco']['municipio'] ?? null)
                    ?? ($dados['endereco']['municipio'] ?? null),
                'situacao' => $dados['situacao_cadastral'] ?? null,
            ];
        }

        $ufs = $this->composicao->normalizarUfs((array) ($validated['ufs'] ?? []));
        if ($ufs === [] && $identificacao['uf'] && ($tipoRelatorio !== 'bens' || ! array_key_exists('ufs', $validated))) {
            $ufs = [strtoupper((string) $identificacao['uf'])];
        }

        try {
            // R4 com fiador: mesma normalização e cotação do pedido, antes de mostrar o preço.
            $fiador = $tipoRelatorio === 'inquilino' ? app(\App\Services\Relatorios\FiadorLocacao::class)->normalizar((array) ($validated['fiador'] ?? []), $documento, $this->ator()) : null;
            $emolumentoFiador = $fiador !== null ? app(\App\Services\Relatorios\FiadorLocacao::class)->emolumento($fiador) : 0.0;
            $preco = $this->pedidos->precificar($this->owner(), $tipo, $ufs, $identificacao['uf'], $tipoRelatorio, (int) ($validated['empresas_extras'] ?? 0), (int) ($validated['aprofundar_empresas'] ?? 0),
                fiador: $fiador, emolumentoFiador: $emolumentoFiador);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'documento' => Documento::formatar($documento),
            'tipo_pessoa' => $tipo,
            'campos_tjms' => app(\App\Services\Relatorios\DadosCertidoesTjms::class)->campos($tipoRelatorio, $tipo, $ufs),
            'identificacao' => $identificacao,
            'ufs' => $ufs,
            'tipo' => $tipoRelatorio,
            'cobertura' => $this->mapaCobertura($tipoRelatorio),
            'base_propria' => $tipoRelatorio === 'bens' ? app(\App\Services\Relatorios\BaseProprioBens::class)->buscar($documento) : [],
            'ufs_sem_cobertura' => match ($tipoRelatorio) {
                'bens' => [],
                'inquilino' => app(\App\Services\Relatorios\ComposicaoInquilino::class)->ufsSemCobertura($ufs, $tipo),
                default => $this->composicao->ufsSemCobertura($ufs, $tipo),
            },
            'cobertura_prometida' => app(\App\Services\Relatorios\CoberturaRelatorio::class)->planejar($tipoRelatorio, $tipo, $ufs, $identificacao['uf'], $documento),
            'preco' => $preco,
            'preco_label' => 'R$ '.number_format($preco['total'], 2, ',', '.'),
            'bruto_label' => 'R$ '.number_format($preco['bruto'], 2, ',', '.'),
            'emolumento_label' => $tipoRelatorio === 'inquilino' && ($preco['emolumentos'] ?? 0) > 0 ? 'R$ '.number_format((float) $preco['emolumentos'], 2, ',', '.') : null,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $validated = $request->validate([
            'tipo' => 'nullable|in:essencial,completo,bens,inquilino',
            'empresas_extras' => 'nullable|integer|min:0|max:15',
            'aprofundar_empresas' => 'nullable|integer|min:0|max:5',
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'dados_tjms' => 'nullable|array',
            'ufs' => 'required_if:tipo,inquilino|nullable|array|max:27',
            'ufs.*' => 'string|size:2',
            'finalidade' => "required|string|min:{$min}|max:2000",
            // R4 (§3.3 e §3.5): o aluguel transforma renda em capacidade de pagamento; o aceite
            // registra que o pretendente autorizou a análise (LGPD art. 7º, X e V).
            'aluguel' => 'required_if:tipo,inquilino|nullable|numeric|min:1|max:'.(int) config('relatorios.inquilino.aluguel_max', 1000000),
            'aceite' => 'accepted_if:tipo,inquilino',
            // Fiador opcional do R4: o imóvel dele entra pela matrícula (r4-inquilino.md, "Fiador").
            'fiador' => 'nullable|array',
            'fiador.documento' => 'nullable|string|max:20',
            'fiador.nome' => 'required_with:fiador.documento|nullable|string|max:200',
            'fiador.nascimento' => 'nullable|date',
            'fiador.imovel.matricula' => 'required_with:fiador.documento|nullable|string|max:40',
            'fiador.imovel.cartorio' => 'required_with:fiador.documento|nullable|string|max:10',
            'fiador.imovel.municipio' => 'required_with:fiador.documento|nullable|string|max:120',
            'fiador.imovel.uf' => 'required_with:fiador.documento|nullable|string|size:2',
        ], [
            'fiador.nome.required_with' => 'Informe o nome do fiador.',
            'fiador.imovel.matricula.required_with' => 'Informe o número da matrícula do imóvel do fiador.',
            'fiador.imovel.cartorio.required_with' => 'Informe o número do cartório do imóvel do fiador.',
            'fiador.imovel.municipio.required_with' => 'Informe o município do imóvel do fiador.',
            'fiador.imovel.uf.required_with' => 'Informe a UF do imóvel do fiador.',
            'aluguel.required_if' => 'Informe o valor do aluguel.',
            'aceite.accepted_if' => 'Confirme que o pretendente autorizou a análise.',
            'ufs.required_if' => 'Marque a UF do imóvel.',
        ]);

        $tipoRelatorio = $validated['tipo'] ?? 'essencial';
        abort_if($tipoRelatorio === 'completo' && ! RelatorioPedidoService::completoLiberado($this->ator()), 403);
        abort_if($tipoRelatorio === 'bens' && ! RelatorioPedidoService::bensLiberado($this->ator()), 403);
        abort_if($tipoRelatorio === 'inquilino' && ! RelatorioPedidoService::inquilinoLiberado($this->ator()), 403);

        [$documento, $tipo, $erro] = $this->classificar($validated['documento']);
        if ($erro !== null) {
            return response()->json(['success' => false, 'error' => $erro], 422);
        }

        if ($tipoRelatorio === 'completo') {
            try {
                $this->pedidos->validarCompleto($this->owner(), $tipo);
            } catch (\RuntimeException $e) {
                return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
            }
        }
        $ufBase = null;
        $municipioBase = null;
        if ($tipo === 'PJ') {
            $ficha = $fichas->consultar($documento);
            if (($ficha['status'] ?? null) === 'nao_encontrado') {
                return response()->json(['success' => false, 'error' => 'A Receita Federal não conhece este CNPJ.'], 422);
            }
            $ufBase = $ficha['dados']['endereco']['uf'] ?? null;
            $municipioBase = $ficha['dados']['endereco']['municipio'] ?? null;
        }

        $ufs = $this->composicao->normalizarUfs((array) ($validated['ufs'] ?? []));
        if ($ufs === [] && $ufBase && ($tipoRelatorio !== 'bens' || ! array_key_exists('ufs', $validated))) {
            $ufs = [strtoupper((string) $ufBase)];
        }

        try {
            $pedido = $this->pedidos->abrir($this->owner(), $this->ator(), [
                'tipo' => $tipoRelatorio,
                'empresas_extras' => (int) ($validated['empresas_extras'] ?? 0),
                'aprofundar_empresas' => (int) ($validated['aprofundar_empresas'] ?? 0),
                'documento' => $documento,
                'tipo_pessoa' => $tipo,
                'nome' => $validated['nome'] ?? null,
                'dados_tjms' => $validated['dados_tjms'] ?? [],
                'ufs' => $ufs,
                'finalidade' => $validated['finalidade'],
                'aluguel' => isset($validated['aluguel']) ? (float) $validated['aluguel'] : null,
                'fiador' => $tipoRelatorio === 'inquilino' ? ($validated['fiador'] ?? null) : null,
                'uf_base' => $ufBase,
                'municipio_base' => $municipioBase,
            ]);
        } catch (\RuntimeException $e) {
            $mensagem = $e->getMessage() === 'saldo_insuficiente'
                ? 'Saldo insuficiente para este relatório. Recarregue o saldo e tente de novo.'
                : (in_array($tipoRelatorio, ['bens', 'inquilino', 'completo'], true) ? $e->getMessage() : 'Não foi possível cobrar o relatório agora. Nada foi debitado; tente de novo.');

            return response()->json(['success' => false, 'error' => $mensagem, 'recarregar_url' => $e->getMessage() === 'saldo_insuficiente' ? '/app/saldo' : null], 422);
        }

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido)]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $pedido = $this->pedidoDaConta($id);
        $dados = $this->pedidos->paraTela($pedido);
        // O mesmo GET acompanha os outros pedidos abertos do histórico; a trilha só vai para o
        // pedido que está na tela (spec trilha-processamento §4.1).
        if ($request->boolean('trilha') && ($trilha = $this->trilhaOuNada($pedido)) !== null) {
            $dados['trilha'] = $trilha;
        }

        return response()->json(['success' => true, 'pedido' => $dados]);
    }

    /** Trilha que falha some da resposta; a tela volta às quatro barras (spec trilha-processamento §3.4). */
    private function trilhaOuNada(RelatorioPedido $pedido): ?array
    {
        try {
            return $this->trilha->montar($pedido);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('relatorio: trilha indisponível', ['pedido' => $pedido->id, 'erro' => $e->getMessage()]);

            return null;
        }
    }

    /** §5.3: a Receita recusou a data da base privada — o cliente informa a correta, sem nova cobrança. */
    public function dados(Request $request, int $id): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        $pedido = $this->pedidoDaConta($id);

        $validated = $request->validate(['nascimento' => 'required|date_format:Y-m-d|before:today|after:1900-01-01']);

        if ($pedido->status !== RelatorioPedido::STATUS_AGUARDANDO_DADOS) {
            return response()->json(['success' => false, 'error' => 'Este relatório não está aguardando dados.'], 422);
        }

        $ident = (array) ($pedido->dados_identificacao ?? []);
        $ident['nascimento_iso'] = $validated['nascimento'];
        $ident['nascimento_informado'] = true;
        $ident['confirmacoes_permitidas'] = (int) ($ident['confirmacoes'] ?? 0) + 1;

        $pedido->update([
            'dados_identificacao' => $ident,
            'status' => RelatorioPedido::STATUS_PROCESSANDO,
            'etapa_iniciada_em' => now(),
            'erro' => null,
        ]);
        GerarRelatorioJob::dispatch($pedido->id);

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido->fresh())]);
    }

    public function baixar(int $id)
    {
        return $this->responderPdf($id, 'attachment');
    }

    public function visualizar(int $id)
    {
        return $this->responderPdf($id, 'inline');
    }

    private function responderPdf(int $id, string $disposicao)
    {
        $pedido = $this->pedidoDaConta($id);
        abort_unless($pedido->pronto() && $pedido->arquivo_path && Storage::disk('local')->exists($pedido->arquivo_path), 404);

        $nome = 'relatorio-'.$pedido->documento.'-'.$pedido->id.'.pdf';

        return Storage::disk('local')->response($pedido->arquivo_path, $nome, ['Content-Type' => 'application/pdf'], $disposicao);
    }

    public function matricula(int $id)
    {
        $pedido = $this->pedidoDaConta($id);
        $doc = app(\App\Services\Relatorios\ReconciliacaoRelatorioImovel::class)->documento($pedido);
        abort_unless($doc !== null, 404);

        return Storage::disk('local')->download($doc['path'], 'matricula-relatorio-'.$pedido->id.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    private function pedidoDaConta(int $id): RelatorioPedido
    {
        $pedido = RelatorioPedido::where('user_id', $this->owner()->id)->findOrFail($id);
        abort_if(\App\Services\Relatorios\DossieJudicial::ehJudicial($pedido) && ! $this->ator()?->is_admin, 403);
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        abort_if($pedido->tipo === 'completo' && ! RelatorioPedidoService::completoLiberado($this->ator()), 403);

        return $pedido;
    }

    /** @return array{0: string, 1: string, 2: ?string} documento, tipo, erro */
    private function classificar(string $bruto): array
    {
        $documento = Documento::normalizar($bruto);

        if (strlen($documento) === 11) {
            return Cpf::valido($documento)
                ? [$documento, 'PF', null]
                : [$documento, 'PF', 'CPF inválido. Confira os dígitos.'];
        }

        if (strlen($documento) === 14) {
            return Documento::valido($documento)
                ? [$documento, 'PJ', null]
                : [$documento, 'PJ', 'CNPJ inválido. Confira os dígitos.'];
        }

        return [$documento, '', 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).'];
    }

    private function descontoRelatorios(User $owner): float
    {
        $caps = EscadaPlanos::caps($owner);
        $margem = app(EntitlementService::class)->margemRelatorios($owner);

        return ($caps['escada_ordinarias'] ?? false)
            ? (float) ($caps['desconto_relatorios_pct'] ?? 0)
            : (! AcordoComercial::corporativoAssinado((int) $owner->id) && ($margem['tipo'] ?? null) === 'desconto' ? (float) $margem['valor'] : 0);
    }

    private function owner(): User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->owner()
            : Auth::user()->accountOwner();
    }

    private function ator(): ?User
    {
        return app()->bound(AccountContext::class)
            ? app(AccountContext::class)->actor()
            : Auth::user();
    }
}
