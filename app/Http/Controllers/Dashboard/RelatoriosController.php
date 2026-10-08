<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Models\User;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Support\AccountContext;
use App\Support\Cpf;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * `/app/relatorios` — o R1 (relatório de pessoa ou empresa). Spec: docs/produtos/relatorios/r1-pessoa-empresa.md.
 *
 * 🔴 Gate de PRODUTO: só quem `RelatorioPedidoService::liberadoPara()` pede (hoje, admin). Quem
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
    ) {}

    public function index(Request $request)
    {
        $owner = $this->owner();
        $liberado = RelatorioPedidoService::liberadoPara($this->ator());

        $historico = $liberado
            ? RelatorioPedido::where('user_id', $owner->id)->latest('id')->limit(30)->get()
                ->map(fn (RelatorioPedido $p) => $this->pedidos->paraTela($p))->all()
            : [];

        $cobertura = [];
        foreach (ComposicaoEssencial::UFS as $uf) {
            $cobertura[$uf] = [
                'PJ' => $this->composicao->cobertura($uf, 'PJ'),
                'PF' => $this->composicao->cobertura($uf, 'PF'),
            ];
        }

        $data = [
            'bensLiberado' => (bool) $this->ator()?->is_admin,
            'inquilinoLiberado' => RelatorioPedidoService::inquilinoLiberado($this->ator()),
            'inquilinoPrecos' => (array) config('relatorios.inquilino.precos', []),
            'inquilinoFinalidade' => (string) config('relatorios.inquilino.finalidade_padrao', ''),
            'bensPrecosUf' => app(\App\Services\Relatorios\ComposicaoBens::class)->precosPorUf($owner),
            'liberado' => $liberado,
            'historico' => $historico,
            'cobertura' => $cobertura,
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

    /**
     * Antes de pagar: quem é o documento (CNPJ pela Receita, grátis), a UF sugerida, o preço com o
     * desconto do plano e as UFs sem cobertura online.
     */
    public function orcamento(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);

        $validated = $request->validate([
            'tipo' => 'nullable|in:essencial,bens,inquilino',
            'empresas_extras' => 'nullable|integer|min:0|max:15',
            'documento' => 'required|string|max:20',
            'ufs' => 'nullable|array|max:27',
            'ufs.*' => 'string|size:2',
        ]);

        $tipoRelatorio = $validated['tipo'] ?? 'essencial';
        abort_if($tipoRelatorio === 'bens' && ! $this->ator()?->is_admin, 403);
        abort_if($tipoRelatorio === 'inquilino' && ! RelatorioPedidoService::inquilinoLiberado($this->ator()), 403);

        [$documento, $tipo, $erro] = $this->classificar($validated['documento']);
        if ($erro !== null) {
            return response()->json(['success' => false, 'error' => $erro], 422);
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
                'municipio' => $dados['endereco']['municipio'] ?? null,
                'situacao' => $dados['situacao_cadastral'] ?? null,
            ];
        }

        $ufs = $this->composicao->normalizarUfs((array) ($validated['ufs'] ?? []));
        if ($ufs === [] && $identificacao['uf'] && ($tipoRelatorio !== 'bens' || ! array_key_exists('ufs', $validated))) {
            $ufs = [strtoupper((string) $identificacao['uf'])];
        }

        try {
            $preco = $this->pedidos->precificar($this->owner(), $tipo, $ufs, $identificacao['uf'], $tipoRelatorio, (int) ($validated['empresas_extras'] ?? 0));
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'documento' => Documento::formatar($documento),
            'tipo_pessoa' => $tipo,
            'identificacao' => $identificacao,
            'ufs' => $ufs,
            'tipo' => $tipoRelatorio,
            'base_propria' => $tipoRelatorio === 'bens' ? app(\App\Services\Relatorios\BaseProprioBens::class)->buscar($documento) : [],
            'ufs_sem_cobertura' => match ($tipoRelatorio) {
                'bens' => [],
                'inquilino' => app(\App\Services\Relatorios\ComposicaoInquilino::class)->ufsSemCobertura($ufs, $tipo),
                default => $this->composicao->ufsSemCobertura($ufs, $tipo),
            },
            'preco' => $preco,
            'preco_label' => 'R$ '.number_format($preco['total'], 2, ',', '.'),
            'bruto_label' => 'R$ '.number_format($preco['bruto'], 2, ',', '.'),
        ]);
    }

    public function store(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $validated = $request->validate([
            'tipo' => 'nullable|in:essencial,bens,inquilino',
            'empresas_extras' => 'nullable|integer|min:0|max:15',
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'ufs' => 'required_if:tipo,inquilino|nullable|array|max:27',
            'ufs.*' => 'string|size:2',
            'finalidade' => "required|string|min:{$min}|max:2000",
            // R4 (§3.3 e §3.5): o aluguel transforma renda em capacidade de pagamento; o aceite
            // registra que o pretendente autorizou a análise (LGPD art. 7º, X e V).
            'aluguel' => 'required_if:tipo,inquilino|nullable|numeric|min:1|max:'.(int) config('relatorios.inquilino.aluguel_max', 1000000),
            'aceite' => 'accepted_if:tipo,inquilino',
        ], [
            'aluguel.required_if' => 'Informe o valor do aluguel.',
            'aceite.accepted_if' => 'Confirme que o pretendente autorizou a análise.',
            'ufs.required_if' => 'Marque a UF do imóvel.',
        ]);

        $tipoRelatorio = $validated['tipo'] ?? 'essencial';
        abort_if($tipoRelatorio === 'bens' && ! $this->ator()?->is_admin, 403);
        abort_if($tipoRelatorio === 'inquilino' && ! RelatorioPedidoService::inquilinoLiberado($this->ator()), 403);

        [$documento, $tipo, $erro] = $this->classificar($validated['documento']);
        if ($erro !== null) {
            return response()->json(['success' => false, 'error' => $erro], 422);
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
                'documento' => $documento,
                'tipo_pessoa' => $tipo,
                'nome' => $validated['nome'] ?? null,
                'ufs' => $ufs,
                'finalidade' => $validated['finalidade'],
                'aluguel' => isset($validated['aluguel']) ? (float) $validated['aluguel'] : null,
                'uf_base' => $ufBase,
                'municipio_base' => $municipioBase,
            ]);
        } catch (\RuntimeException $e) {
            $mensagem = $e->getMessage() === 'saldo_insuficiente'
                ? 'Saldo insuficiente para este relatório. Recarregue o saldo e tente de novo.'
                : (in_array($tipoRelatorio, ['bens', 'inquilino'], true) ? $e->getMessage() : 'Não foi possível cobrar o relatório agora. Nada foi debitado; tente de novo.');

            return response()->json(['success' => false, 'error' => $mensagem, 'recarregar_url' => $e->getMessage() === 'saldo_insuficiente' ? '/app/saldo' : null], 422);
        }

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido)]);
    }

    public function show(int $id): JsonResponse
    {
        $pedido = $this->pedidoDaConta($id);

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido)]);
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
        $pedido = $this->pedidoDaConta($id);
        abort_unless($pedido->pronto() && Storage::disk('local')->exists($pedido->arquivo_path), 404);

        $nome = 'relatorio-'.$pedido->documento.'-'.$pedido->id.'.pdf';

        return Storage::disk('local')->download($pedido->arquivo_path, $nome, ['Content-Type' => 'application/pdf']);
    }

    private function pedidoDaConta(int $id): RelatorioPedido
    {
        return RelatorioPedido::where('user_id', $this->owner()->id)->findOrFail($id);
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
