<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\RelatorioPedido;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Consultas\BuscaHistorico;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\FichaCadastralPublica;
use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Monitoramento\Estudio\CarteiraEstudio;
use App\Services\Relatorios\ComposicaoEssencial;
use App\Services\Relatorios\Conhecer\ComposicaoConhecer;
use App\Services\Relatorios\Conhecer\PrecoMudou;
use App\Services\Relatorios\Conhecer\TelaConhecer;
use App\Services\Relatorios\CreditoRelatorio;
use App\Services\Relatorios\DescobrirAlvoRelatorio;
use App\Services\Relatorios\PrecoConhecer;
use App\Services\Relatorios\RelatorioPedidoService;
use App\Services\Relatorios\TrilhaRelatorio;
use App\Support\AccountContext;
use App\Support\BuscaAlvos;
use App\Support\Consultas\AcordoComercial;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\FonteSensivel;
use App\Support\Kyc\ChecagemDoLote;
use App\Support\Kyc\PrecoKyc;
use App\Support\MunicipiosIbge;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    /** Chips de Meus Pedidos: valor do parâmetro => rótulo. */
    private const SITUACOES = ['andamento' => 'Em Andamento', 'prontos' => 'Prontos', 'apontamentos' => 'Com Apontamentos'];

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
            $selecionado = $this->pedidoDaConta((int) $request->query('pedido'));
            $pedidoSelecionado = $this->pedidos->paraTela($selecionado);
            if (($trilha = $this->trilhaOuNada($selecionado)) !== null) {
                $pedidoSelecionado['trilha'] = $trilha;
            }
        }
        $owner = $this->owner();
        $liberado = RelatorioPedidoService::liberadoPara($this->ator());

        $historico = $liberado
            ? RelatorioPedido::where('user_id', $owner->id)->when(! RelatorioPedidoService::completoLiberado($this->ator()), fn ($q) => $q->where('tipo', '!=', 'completo'))->latest('id')->limit(30)->get()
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
        if ($request->boolean('estudio')) {
            return $this->historicoEstudio($request);
        }
        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'tipo' => ['nullable', 'string', Rule::in(array_keys(RelatorioPedido::TIPOS))],
            'status' => ['nullable', Rule::in([...RelatorioPedido::ABERTOS, RelatorioPedido::STATUS_PRONTO, RelatorioPedido::STATUS_FALHOU])],
            'data_inicio' => 'nullable|date_format:Y-m-d',
            'data_fim' => ['nullable', 'date_format:Y-m-d', ...($request->filled('data_inicio') ? ['after_or_equal:data_inicio'] : [])],
        ]);
        $query = $this->pedidosDaConta();
        if ($busca = trim($filtros['busca'] ?? '')) {
            BuscaHistorico::campos($query, ['nome_informado', 'dados_identificacao->nome', 'documento'], $busca);
        }
        foreach (['tipo', 'status'] as $campo) {
            if (! empty($filtros[$campo])) {
                $query->where($campo, $filtros[$campo]);
            }
        }
        // O Conhecer guarda `tipo = essencial`, mas não é o Essencial.
        if (($filtros['tipo'] ?? null) === 'essencial') {
            $query->whereNull('composicao->opcoes->modelo');
        }
        foreach (['data_inicio' => '>=', 'data_fim' => '<='] as $campo => $operador) {
            if (! empty($filtros[$campo])) {
                $query->whereRaw("(created_at AT TIME ZONE 'UTC' AT TIME ZONE 'America/Sao_Paulo')::date {$operador} ?", [$filtros[$campo]]);
            }
        }
        $paginacao = $query->latest('id')->paginate(20)->withQueryString();
        $data = [
            'historico' => $paginacao->getCollection()->map($this->pedidos->paraTela(...))->all(),
            'paginacao' => $paginacao,
            'filtros' => $filtros,
            'tipos' => array_filter(RelatorioPedido::TIPOS, fn ($tipo) => ($tipo !== 'completo' || RelatorioPedidoService::completoLiberado($this->ator())), ARRAY_FILTER_USE_KEY),
        ];
        $view = 'autenticado.relatorios.historico';

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::LAYOUT, array_merge(['initialView' => $view], $data));
    }

    /**
     * Relatórios no Estúdio: o que dá para pedir e Meus Pedidos, uma lista só com os relatórios e as
     * Checagens de Empresa, filtrada pela busca e pela situação.
     */
    private function historicoEstudio(Request $request)
    {
        app(EstudioController::class)->conta();
        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'situacao' => ['nullable', Rule::in(array_keys(self::SITUACOES))],
        ]);
        $busca = trim($filtros['busca'] ?? '');
        $situacao = $filtros['situacao'] ?? null;
        $checagem = $this->owner()->ownedAccount !== null && ConsultaKycEmpresaController::liberada($this->ator());
        // O lote é de quem pediu, como na tela do resultado.
        $atorId = (int) Auth::id();

        $relatorios = $this->pedidosDaConta()
            ->when($busca !== '', fn ($q) => BuscaHistorico::campos($q, ['nome_informado', 'dados_identificacao->nome', 'documento'], $busca))
            ->when($situacao === 'andamento', fn ($q) => $q->whereIn('status', RelatorioPedido::ABERTOS))
            ->when(in_array($situacao, ['prontos', 'apontamentos'], true), fn ($q) => $q->where('status', RelatorioPedido::STATUS_PRONTO))
            ->when($situacao === 'apontamentos', fn ($q) => $q->whereIn('semaforo', [RelatorioPedido::SEMAFORO_AMARELO, RelatorioPedido::SEMAFORO_VERMELHO]))
            ->toBase()->selectRaw("'relatorio' as origem, id, created_at");
        $uniao = $relatorios;
        if ($checagem) {
            $lotes = ChecagemDoLote::daTela($atorId)
                ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->whereExists(fn ($e) => BuscaHistorico::campos($e->from('consulta_resultados')
                        ->whereColumn('consulta_resultados.consulta_lote_id', 'consulta_lotes.id'),
                        ['consulta_resultados.alvo_documento', 'consulta_resultados.resultado_dados->razao_social'], $busca))
                    ->orWhereExists(fn ($e) => BuscaHistorico::campos($e->from('consulta_lote_participantes')
                        ->join('participantes', 'participantes.id', '=', 'consulta_lote_participantes.participante_id')
                        ->whereColumn('consulta_lote_participantes.consulta_lote_id', 'consulta_lotes.id'),
                        ['participantes.documento', 'participantes.razao_social'], $busca))))
                ->when($situacao === 'andamento', fn ($q) => $q->whereIn('status', [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO]))
                ->when($situacao === 'prontos', fn ($q) => $q->whereIn('status', ConsultaLote::successfulStatuses()));
            if ($situacao === 'apontamentos') {
                // O veredito sai do resultado de cada empresa, que não é coluna: conta em PHP, com cache por lote.
                $comApontamentos = collect(ChecagemDoLote::contagens((clone $lotes)->get()))->filter(fn ($c) => $c['com'] > 0)->keys();
                $lotes->whereKey($comApontamentos);
            }
            $uniao = $relatorios->unionAll($lotes->toBase()->selectRaw("'checagem' as origem, id, created_at"));
        }
        $paginacao = DB::query()->fromSub($uniao, 'pedidos')->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(20)->withQueryString()->fragment('pedidos');
        if ($paginacao->currentPage() > $paginacao->lastPage()) {
            return redirect()->to($paginacao->url($paginacao->lastPage()));
        }

        $pagina = collect($paginacao->items());
        $doRelatorio = $this->pedidosDaConta()->whereKey($pagina->where('origem', 'relatorio')->pluck('id'))->paraListagem()
            ->addSelect(['created_at', 'preco_cobrado', 'estornado_em', 'semaforo'])
            ->selectRaw("jsonb_build_object('resposta', achados->'resposta', 'rotulo', achados->'rotulo') as achados")->get()->keyBy('id');
        $doLote = ConsultaLote::whereKey($pagina->where('origem', 'checagem')->pluck('id'))->get()->keyBy('id');
        $contagens = ChecagemDoLote::contagens($doLote);
        $devolvidos = SaldoTransacao::where('source_type', ConsultaLote::class)->whereIn('source_id', $doLote->keys())
            ->where('type', 'consulta_refund')->groupBy('source_id')->selectRaw('source_id, sum(amount) as total')->pluck('total', 'source_id');

        $desconto = $this->descontoRelatorios($this->owner());

        return response()->view('autenticado.investigacao.relatorios', [
            'cartoes' => $this->cartoesEstudio($checagem, $desconto),
            'conhecer' => FonteSensivel::restrita(FonteSensivel::CONHECER) ? null : $this->conhecerEstudio($desconto),
            'pedidos' => $pagina->map(fn ($item) => $item->origem === 'relatorio'
                ? $this->linhaRelatorio($doRelatorio[$item->id])
                : $this->linhaChecagem($doLote[$item->id], $contagens[$item->id], (float) ($devolvidos[$item->id] ?? 0)))->all(),
            'paginacao' => $paginacao,
            'busca' => $busca,
            'situacao' => $situacao,
            'situacoes' => self::SITUACOES,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function pedidosDaConta(): \Illuminate\Database\Eloquent\Builder
    {
        return RelatorioPedido::where('user_id', $this->owner()->id)
            ->when(! RelatorioPedidoService::completoLiberado($this->ator()), fn ($q) => $q->where('tipo', '!=', 'completo'));
    }

    /**
     * Os cartões de Pedir um Relatório. A Checagem abre a gaveta na própria página; os outros, o
     * formulário de sempre. O preço é o mesmo que o pedido cobra.
     *
     * @return list<array<string, mixed>>
     */
    private function cartoesEstudio(bool $checagem, float $desconto): array
    {
        $ator = $this->ator();
        $ofertas = [
            'checagem' => ['Uma Empresa ou Uma Lista', 'KYC e KYB', 'Dívidas, cobranças, trabalhista e processos',
                $checagem ? app(PrecoKyc::class)->cotar($this->owner()->ownedAccount) : null],
            'conhecer_empresa' => FonteSensivel::restrita(FonteSensivel::CONHECER)
                ? ['Empresa', 'Conhecer Empresa', 'Cadastro, certidões, processos e restrições', null] : null,
            'conhecer_pessoa' => FonteSensivel::restrita(FonteSensivel::CONHECER)
                ? ['Pessoa', 'Conhecer Pessoa', 'Cadastro, certidões, processos e restrições', null] : null,
            'essencial' => ['Pessoa ou Empresa', 'Essencial', 'Cadastro, certidões, processos e restrições',
                (float) config('relatorios.precos.essencial')],
            'completo' => RelatorioPedidoService::completoLiberado($ator) ? ['Pessoa ou Empresa', 'Completo',
                'O Essencial com score, negativações e renda', (float) config('relatorios.precos.completo')] : null,
            'bens' => RelatorioPedidoService::bensLiberado($ator) ? ['Pessoa ou Empresa', 'Busca de Bens',
                'Imóveis, veículos e empresas ligadas', (float) config('relatorios.bens.precos.base', 49)] : null,
            'imovel' => \App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara($ator) ? ['Imóvel', 'Compra de Imóvel',
                'Matrícula, vendedor e riscos da compra', (float) config('relatorios.imovel.precos.base', 129)] : null,
            'inquilino' => RelatorioPedidoService::inquilinoLiberado($ator) ? ['Pessoa ou Empresa', 'Inquilino',
                'Crédito, processos de locação e parecer', min((float) config('relatorios.inquilino.precos.PF', 29),
                    (float) config('relatorios.inquilino.precos.PJ', 39))] : null,
        ];
        $cartoes = [];
        foreach (array_filter($ofertas) as $tipo => [$para, $nome, $descricao, $preco]) {
            $kyc = $tipo === 'checagem';
            if ($preco === null) {
                $cartoes[] = FonteSensivel::ofertaRestrita($nome) + [
                    'tipo' => $tipo, 'para' => $para, 'nome' => $nome, 'descricao' => $descricao,
                    'curto' => null,
                ];

                continue;
            }
            $desconto = $kyc ? 0.0 : max(0.0, min(100.0, $desconto));
            $cartoes[] = [
                'tipo' => $tipo, 'para' => $para, 'nome' => $nome, 'descricao' => $descricao,
                // No celular a linha divide espaço com o preço.
                'curto' => $kyc ? 'Empresa ou Lista' : null,
                'rotulo' => $kyc ? 'Por Empresa' : 'A Partir de',
                'preco' => round($preco * (1 - $desconto / 100), 2),
                'original' => $desconto > 0 ? $preco : null,
                'href' => $kyc ? '#checagem' : route('app.relatorios.index', ['tipo' => $tipo, 'estudio' => 1]),
            ];
        }

        return $cartoes;
    }

    /**
     * A página do Conhecer: os quatro produtos, na ordem da tela, e as situações que abrem um deles.
     * Conhecer pelo preço do próprio pedido, com o piso; Bens, Imóvel e Inquilino como em {@see cartoesEstudio()}.
     *
     * @return array{cartoes: array<string, array<string, mixed>>, inquilino: ?array<string, mixed>, checagem: ?array<string, mixed>}
     */
    private function conhecerEstudio(float $desconto): array
    {
        $precos = app(PrecoConhecer::class);
        $cartoes = [];
        $creditoCompleto = ! FonteSensivel::restrita(FonteSensivel::CREDITO_COMPLETO);
        foreach (['PJ', 'PF'] as $pessoa) {
            // Preço que não fecha recusa o pedido, não a página: o cartão mostra o da tabela.
            $tabela = (float) config('relatorios.conhecer.precos.base', 39.00);
            $base = rescue(fn () => $precos->precificar($this->owner(), $pessoa, false), ['total' => $tabela, 'bruto' => $tabela]);
            // Sem a fonte de crédito no ar, o cartão não anuncia o adicional.
            $credito = $this->composicao->scoreDisponivel($pessoa)
                ? rescue(fn () => round($precos->precificar($this->owner(), $pessoa, true)['total'] - $base['total'], 2)) : null;
            if ($creditoCompleto) {
                $credito = rescue(fn () => round(array_sum(CreditoRelatorio::cotar($this->owner(), $pessoa,
                    app(ComposicaoConhecer::class)->principal($pessoa, false))), 2), null, false);
            }
            $cartoes[$pessoa] = ['preco' => (float) $base['total'], 'original' => $base['total'] < $base['bruto'] ? (float) $base['bruto'] : null, 'credito' => $credito] + ($creditoCompleto ? ['credito_completo' => true] : []);
        }
        $prontos = array_column($this->cartoesEstudio($this->owner()->ownedAccount !== null && ConsultaKycEmpresaController::liberada($this->ator()), $desconto), null, 'tipo');

        return [
            'cartoes' => $cartoes + array_intersect_key($prontos, ['bens' => 0, 'imovel' => 0]),
            'inquilino' => $prontos['inquilino'] ?? null,
            'checagem' => $prontos['checagem'] ?? null,
            'credito_restrito' => $creditoCompleto ? null : FonteSensivel::ofertaRestrita('Crédito Completo'),
        ];
    }

    /** @return array<string, mixed> */
    private function linhaRelatorio(RelatorioPedido $pedido): array
    {
        $expirado = data_get($pedido->composicao, 'retencao.excluido_em') !== null;
        // Quem perdeu o acesso ao Conhecer continua abrindo o que pagou.
        $conhecer = $pedido->conhecer();
        $tons = ['parar' => 'rs', 'conferir' => 'at', 'falta' => 'nao', 'nada' => 'ok'];
        $resposta = $conhecer ? data_get($pedido->achados, 'resposta') : null;
        [$selo, $tom] = match (true) {
            $pedido->tipo === 'imovel' && $pedido->aberto() && $pedido->etapa === RelatorioPedido::ETAPA_IDENTIFICACAO => ['Esperando o Cartório', 'vai'],
            $pedido->status === RelatorioPedido::STATUS_FILA => ['Na Fila', 'falta'],
            $pedido->status === RelatorioPedido::STATUS_PROCESSANDO => ['Em Andamento', 'vai'],
            $pedido->status === RelatorioPedido::STATUS_AGUARDANDO_DADOS => ['Aguardando Dados', 'at'],
            $pedido->status === RelatorioPedido::STATUS_VIGIANDO => ['Vigiando', 'achou'],
            $pedido->status !== RelatorioPedido::STATUS_PRONTO => ['Não Concluído', 'nao'],
            $expirado => ['PDF Expirado', 'nao'],
            isset($tons[$resposta]) => [(string) data_get($pedido->achados, 'rotulo'), $tons[$resposta]],
            $pedido->semaforo === RelatorioPedido::SEMAFORO_VERMELHO => ['Alto Risco', 'at'],
            $pedido->semaforo === RelatorioPedido::SEMAFORO_AMARELO => ['Atenção', 'at'],
            default => ['Pronto', 'ok'],
        };
        $tipo = [
            'completo' => 'Completo', 'essencial' => 'Essencial', 'bens' => 'Busca de Bens',
            'inquilino' => 'Inquilino', 'imovel' => 'Compra de Imóvel',
        ][$pedido->tipo] ?? 'Essencial';
        if ($conhecer) {
            $tipo = $pedido->rotuloTipo();
        }
        $nome = (string) (($pedido->dados_identificacao ?? [])['nome'] ?? $pedido->nome_informado ?? '');

        return [
            'icone' => $pedido->tipo,
            'nome' => \App\Support\Pdf\TextoComprovante::nome($nome) ?: $pedido->documentoFormatado(),
            'tipo' => implode(', ', array_filter([
                $tipo,
                data_get($pedido->composicao, 'socio_anexo.pedido_origem_id') !== null ? 'Anexo de Sócio' : null,
                data_get($pedido->composicao, 'cobertura_entregue.parcial') ? 'Entrega Parcial' : null,
            ])),
            'selo' => $selo, 'tom' => $tom,
            'quando' => ChecagemDoLote::quando($pedido->created_at),
            'valor' => 'R$ '.number_format((float) $pedido->preco_cobrado, 2, ',', '.'),
            'devolvido' => $pedido->estornado_em !== null ? 'Valor Devolvido' : null,
            'href' => $conhecer ? $this->resultadoConhecer($pedido) : route('app.relatorios.index', ['pedido' => $pedido->id, 'estudio' => 1]),
        ];
    }

    private function resultadoConhecer(RelatorioPedido $pedido): string
    {
        return route('app.relatorios.resultado', ['id' => $pedido->id, 'estudio' => 1], false);
    }

    /** A espera e o resultado do Conhecer: a página, ou só os dados quando ela pergunta o andamento. */
    public function resultado(Request $request, TelaConhecer $tela, int $id)
    {
        $dados = $tela->dados($this->conhecerDaConta($id), $request->boolean('previa'));

        return ($request->wantsJson() ? response()->json($dados) : response()->view('autenticado.investigacao.conhecer', ['dados' => $dados]))
            ->header('Cache-Control', 'private, no-store');
    }

    public function gavetaProcesso(Request $request, TelaConhecer $tela, ProcessosDaPessoa $leitor, int $id)
    {
        abort_unless(CarteiraEstudio::permitido(), 403);
        $item = $tela->itemProcesso($this->conhecerDaConta($id), $request->string('chave')->toString(), $leitor) ?? abort(404);

        return response()->json(['item' => $item, 'acompanhamento' => null])->header('Cache-Control', 'private, no-store');
    }

    public function comprovante(TelaConhecer $tela, int $id, string $fonte)
    {
        $bytes = $tela->comprovante($this->conhecerDaConta($id), $fonte);
        abort_if($bytes === null, 404);

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="comprovante-'.$fonte.'.pdf"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function conhecerDaConta(int $id): RelatorioPedido
    {
        $pedido = RelatorioPedido::where('user_id', $this->owner()->id)->findOrFail($id);
        abort_unless($pedido->conhecer(), 404);

        return $pedido;
    }

    /** @return array<string, mixed> */
    private function linhaChecagem(ConsultaLote $lote, array $contagem, float $devolvido): array
    {
        $quantidade = max((int) $lote->total_participantes, $contagem['total']);
        $prontas = $contagem['com'] + $contagem['sem'] + $contagem['incompleta'];
        [$selo, $tom] = match (true) {
            ChecagemDoLote::aberto($lote) => [$quantidade === 1 ? 'Checando' : "{$prontas} de {$quantidade} Prontas", 'vai'],
            $contagem['com'] > 0 => ChecagemDoLote::ESTADOS['com'],
            $contagem['incompleta'] > 0 || $contagem['total'] === 0 => ChecagemDoLote::ESTADOS['incompleta'],
            default => ChecagemDoLote::ESTADOS['sem'],
        };

        return [
            'icone' => 'checagem',
            'nome' => $quantidade === 1 && $contagem['nome'] ? $contagem['nome'] : 'KYC e KYB de '.$quantidade.($quantidade === 1 ? ' Empresa' : ' Empresas'),
            'tipo' => 'KYC e KYB',
            'selo' => $selo, 'tom' => $tom,
            'quando' => ChecagemDoLote::quando($lote->created_at),
            'valor' => 'R$ '.number_format((float) $lote->creditos_cobrados, 2, ',', '.'),
            'devolvido' => $devolvido > 0 ? 'R$ '.number_format($devolvido, 2, ',', '.').' Devolvido' : null,
            'href' => route('app.consulta.kyc.resultado', ['lote' => $lote->id]),
        ];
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
            'tipo' => 'nullable|in:essencial,completo,bens,inquilino,conhecer',
            ...$this->regrasConhecer(),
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

        [$tipoRelatorio, $conhecer] = $this->modelo($validated);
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
                fiador: $fiador, emolumentoFiador: $emolumentoFiador, conhecer: $conhecer, creditoCompleto: (bool) ($validated['credito_completo'] ?? false));
        } catch (\RuntimeException $e) {
            $mensagem = $conhecer === null || $this->mensagemDoConhecer($e) ? $e->getMessage() : 'Não foi possível calcular o preço agora. Tente de novo.';

            return response()->json(['success' => false, 'error' => $mensagem], 422);
        }

        if ($conhecer !== null) {
            // Só o que a gaveta mostra: custo, regra e reserva ficam no servidor.
            return response()->json([
                'success' => true,
                'tipo' => 'conhecer',
                'identificacao' => ['nome' => $identificacao['nome']],
                'preco' => ['total' => $preco['total']] + array_intersect_key($preco, ['credito_completo' => true]),
                ...$this->ofertaConhecer($tipo, $conhecer['credito'], (bool) ($conhecer['credito_completo'] ?? false), $preco),
            ])->header('Cache-Control', 'no-store, private');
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
            'tipo' => 'nullable|in:essencial,completo,bens,inquilino,conhecer',
            ...$this->regrasConhecer(),
            'empresas_extras' => 'nullable|integer|min:0|max:15',
            'aprofundar_empresas' => 'nullable|integer|min:0|max:5',
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'dados_tjms' => 'nullable|array',
            'ufs' => 'required_if:tipo,inquilino|nullable|array|max:27',
            'ufs.*' => 'string|size:2',
            'finalidade' => "required|string|min:{$min}|max:2000",
            // O total que a pessoa viu: só o Conhecer confere.
            'preco_confirmado' => ['required_if:tipo,conhecer', 'required_if:credito_completo,true,1', 'nullable', 'numeric', 'min:0'],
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
            'preco_confirmado.required_if' => 'Confira o preço antes de consultar.',
            'aluguel.required_if' => 'Informe o valor do aluguel.',
            'aceite.accepted_if' => 'Confirme que o pretendente autorizou a análise.',
            'ufs.required_if' => 'Marque a UF do imóvel.',
        ]);

        [$tipoRelatorio, $conhecer] = $this->modelo($validated);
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
                'conhecer' => $conhecer,
                'preco_confirmado' => $validated['preco_confirmado'] ?? null,
                'credito_completo' => (bool) ($validated['credito_completo'] ?? false),
            ]);
        } catch (PrecoMudou $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'preco' => ['total' => $e->total] + ($e->creditoCompleto === null ? [] : ['credito_completo' => $e->creditoCompleto])], 422);
        } catch (\RuntimeException $e) {
            $propria = $conhecer !== null ? $this->mensagemDoConhecer($e) : in_array($tipoRelatorio, ['bens', 'inquilino', 'completo'], true);
            $mensagem = $e->getMessage() === 'saldo_insuficiente'
                ? 'Saldo insuficiente para este relatório. Recarregue o saldo e tente de novo.'
                : ($propria ? $e->getMessage() : 'Não foi possível cobrar o relatório agora. Nada foi debitado; tente de novo.');

            return response()->json(['success' => false, 'error' => $mensagem, 'recarregar_url' => $e->getMessage() === 'saldo_insuficiente' ? '/app/saldo' : null], 422);
        }

        return response()->json(['success' => true, 'pedido' => $this->pedidos->paraTela($pedido)] + ($conhecer === null ? [] : [
            'resultado_url' => $this->resultadoConhecer($pedido),
            // O documento já tinha pedido aberto: nada foi cobrado, e a tela diz qual é ele, que pode ter outra
            // relação ou outra escolha de crédito.
            'ja_aberto' => $pedido->wasRecentlyCreated ? null : [
                'pergunta' => $pedido->pergunta(),
                'credito' => (bool) data_get($pedido->composicao, 'opcoes.credito') || isset($pedido->composicao['preco']['credito_por_alvo']),
            ],
        ]));
    }

    /** O Conhecer para várias fichas, antes de pagar: quem é cada uma, quem fica fora da conta e o total. */
    public function orcamentoVarios(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        [$validated, $conhecer] = $this->validarVarios($request, ['documentos' => 'required|array|min:1|max:'.config('relatorios.conhecer.max_alvos'), 'documentos.*' => 'required|string|max:20']);
        $alvos = $this->alvosVarios(array_map(fn ($d) => ['documento' => $d], $validated['documentos']), $fichas);
        $abertos = RelatorioPedidoService::conhecerAbertos($this->owner(), array_column($alvos, 'documento'));

        $itens = array_map(fn (array $a) => [
            'documento' => $a['documento'], 'tipo' => $a['tipo_pessoa'], 'nome' => $a['nome'], 'erro' => $a['erro'],
            'aberto' => $abertos->has($a['documento']) ? ['resultado_url' => $this->resultadoConhecer($abertos[$a['documento']])] : null,
        ], $alvos);
        $pagos = array_count_values(array_column(array_filter($itens, fn (array $i) => $i['erro'] === null && $i['aberto'] === null), 'tipo'));
        $precos = $fontes = $adicionais = [];
        $motivo = null;
        try {
            foreach (array_keys($pagos) as $tipo) {
                $oferta = $this->ofertaConhecer($tipo, $conhecer['credito']);
                $motivo ??= $oferta['credito']['motivo'];
                $fontes[$tipo] = $oferta['fontes'];
                $preco = $this->pedidos->precificar($this->owner(), $tipo, [], conhecer: $conhecer);
                $precos[$tipo] = $preco['total'];
                $adicionais[$tipo] = ($preco['credito_completo'] ?? 0) * $pagos[$tipo];
                $fontes[$tipo] += count($preco['credito_por_alvo'][0] ?? []);
            }
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false,
                'error' => $this->mensagemDoConhecer($e) ? $e->getMessage() : 'Não foi possível calcular o preço agora. Tente de novo.'], 422);
        }

        return response()->json([
            'success' => true,
            'itens' => $itens,
            'precos' => (object) $precos,
            'fontes' => (object) $fontes,
            'quantidade' => array_sum($pagos),
            ...(($conhecer['credito_completo'] ?? false) ? ['credito_completo' => round(array_sum($adicionais), 2)] : []),
            'total' => round(array_sum(array_map(fn (string $tipo) => $precos[$tipo] * $pagos[$tipo], array_keys($pagos))), 2),
            'credito' => ['disponivel' => $motivo === null, 'motivo' => $motivo],
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Pede o Conhecer para várias fichas: cobra a soma de uma vez, ou não cobra nada. */
    public function storeVarios(Request $request, FichaCadastralPublica $fichas): JsonResponse
    {
        [$validated, $conhecer] = $this->validarVarios($request, [
            'alvos' => 'required|array|min:1|max:'.config('relatorios.conhecer.max_alvos'),
            'alvos.*.documento' => 'required|string|max:20',
            'alvos.*.nome' => 'nullable|string|max:200',
            'finalidade' => 'required|string|min:'.(int) config('advocacia.sensivel.finalidade_min', 10).'|max:2000',
            'grupo' => 'required|uuid',
            'total_confirmado' => 'required|numeric|min:0',
        ]);
        $alvos = $this->alvosVarios($validated['alvos'], $fichas);
        foreach ($alvos as $alvo) {
            if ($alvo['erro'] !== null) {
                return response()->json(['success' => false, 'error' => Documento::formatar($alvo['documento']).': '.$alvo['erro']], 422);
            }
        }

        try {
            $feito = $this->pedidos->abrirVarios($this->owner(), $this->ator(), $alvos,
                ['finalidade' => $validated['finalidade'], 'conhecer' => $conhecer], $validated['grupo'], (float) $validated['total_confirmado']);
        } catch (PrecoMudou $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'preco' => ['total' => $e->total] + ($e->creditoCompleto === null ? [] : ['credito_completo' => $e->creditoCompleto])], 422);
        } catch (\RuntimeException $e) {
            $semSaldo = $e->getMessage() === 'saldo_insuficiente';

            return response()->json(['success' => false, 'recarregar_url' => $semSaldo ? '/app/saldo' : null, 'error' => match (true) {
                $semSaldo => 'Saldo insuficiente para estes relatórios. Recarregue o saldo e tente de novo.',
                $this->mensagemDoConhecer($e) => $e->getMessage(),
                default => 'Não foi possível cobrar os relatórios agora. Nada foi debitado; tente de novo.',
            }], 422);
        }
        $linha = fn (RelatorioPedido $p) => ['id' => $p->id, 'documento' => $p->documento, 'resultado_url' => $this->resultadoConhecer($p)];

        return response()->json([
            'success' => true,
            'pedidos' => array_map($linha, $feito['pedidos']),
            'ja_abertos' => array_map($linha, $feito['ja_abertos']),
            'total' => round(array_sum(array_map(fn (RelatorioPedido $p) => (float) $p->preco_cobrado, $feito['pedidos'])), 2),
        ]);
    }

    /** @return array{0: array<string, mixed>, 1: array{relacao: string, credito: bool}} */
    private function validarVarios(Request $request, array $regras): array
    {
        abort_unless(RelatorioPedidoService::liberadoPara($this->ator()), 403);
        $request->merge(['tipo' => 'conhecer']);
        $max = config('relatorios.conhecer.max_alvos');
        $validated = $request->validate(['tipo' => 'required', ...$this->regrasConhecer(), ...$regras],
            ['documentos.max' => "Escolha até {$max} fichas por pedido.", 'alvos.max' => "Escolha até {$max} fichas por pedido."]);

        return [$validated, $this->modelo($validated)[1]];
    }

    /**
     * Um alvo por documento, com o que a Receita diz de cada CNPJ. Sem resposta dela, segue sem erro.
     *
     * @return list<array{documento: string, tipo_pessoa: string, nome: ?string, uf_base: ?string, municipio_base: ?string, erro: ?string}>
     */
    private function alvosVarios(array $entrada, FichaCadastralPublica $fichas): array
    {
        $alvos = [];
        foreach ($entrada as $item) {
            [$documento, $tipo, $erro] = $this->classificar($item['documento']);
            $alvos[$documento] ??= ['documento' => $documento, 'tipo_pessoa' => $tipo, 'nome' => $item['nome'] ?? null, 'uf_base' => null, 'municipio_base' => null, 'erro' => $erro];
        }
        $cnpjs = array_column(array_filter($alvos, fn (array $a) => $a['tipo_pessoa'] === 'PJ' && $a['erro'] === null), 'documento');
        $limite = 20;
        foreach ($cnpjs === [] ? [] : $fichas->respostasDeMuitas($cnpjs, $limite) as $cnpj => $ficha) {
            $dados = (array) ($ficha['dados'] ?? []);
            $alvos[$cnpj]['erro'] = ($ficha['status'] ?? null) === 'nao_encontrado' ? 'A Receita Federal não conhece este CNPJ.' : null;
            $alvos[$cnpj]['nome'] = $dados['razao_social'] ?? $alvos[$cnpj]['nome'];
            $alvos[$cnpj]['uf_base'] = $dados['endereco']['uf'] ?? null;
            $alvos[$cnpj]['municipio_base'] = $dados['endereco']['municipio'] ?? null;
        }

        return array_values($alvos);
    }

    /**
     * O que a gaveta mostra antes de pedir: quantas fontes o relatório consulta e se dá para incluir o crédito.
     *
     * @return array{fontes: int, credito: array{disponivel: bool, motivo: ?string}}
     */
    private function ofertaConhecer(string $pessoa, bool $credito, bool $completo = false, array $preco = []): array
    {
        $motivo = null;
        if (! $this->composicao->scoreDisponivel($pessoa)) {
            $motivo = RelatorioPedidoService::CREDITO_INDISPONIVEL;
        }

        return [
            'fontes' => count(array_unique(app(ComposicaoConhecer::class)->todas($pessoa, $credito, (int) $this->owner()->id))) + count($preco['credito_por_alvo'][0] ?? []),
            'credito' => ['disponivel' => $completo || $motivo === null, 'motivo' => $completo ? null : $motivo],
        ];
    }

    /** No Conhecer só vai para a tela o que nós escrevemos; erro de banco ou de dentro fica no log. */
    private function mensagemDoConhecer(\RuntimeException $e): bool
    {
        $propria = in_array($e->getMessage(), [\App\Support\Consultas\ProtestosNoAcordo::MOTIVO, RelatorioPedidoService::CREDITO_INDISPONIVEL, CreditoRelatorio::INDISPONIVEL], true);
        if (! $propria && $e->getMessage() !== 'saldo_insuficiente') {
            Log::error('relatorio: Conhecer falhou no orçamento ou no pedido', ['user_id' => $this->owner()->id, 'erro' => $e->getMessage()]);
        }

        return $propria;
    }

    /** @return array<string, mixed> campos do modelo Conhecer */
    private function regrasConhecer(): array
    {
        return [
            'relacao' => ['required_if:tipo,conhecer', 'nullable', Rule::in(array_keys(RelatorioPedido::RELACOES))],
            'credito' => 'nullable|boolean',
            'credito_completo' => 'nullable|boolean',
        ];
    }

    /**
     * O Conhecer é um modelo do R1: o pedido é `essencial`, marcado na composição. Portão próprio.
     *
     * @return array{0: string, 1: array{relacao: string, credito: bool}|null} tipo do pedido e o modelo
     */
    private function modelo(array $validated): array
    {
        if ($validated['credito_completo'] ?? false) {
            CreditoRelatorio::autorizar($this->ator());
        }
        if (($validated['tipo'] ?? null) !== 'conhecer') {
            return [$validated['tipo'] ?? 'essencial', null];
        }
        abort_unless(RelatorioPedidoService::conhecerLiberado($this->ator()), 403);

        return ['essencial', ['relacao' => $validated['relacao'], 'credito' => (bool) ($validated['credito'] ?? false)]
            + (! empty($validated['credito_completo']) ? ['credito_completo' => true] : [])];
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
        GerarRelatorioJob::despachar($pedido);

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
        // O Conhecer pago continua aberto para quem perdeu o acesso; pedir outro depende do portão.
        abort_unless($pedido->conhecer() || RelatorioPedidoService::liberadoPara($this->ator()), 403);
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
