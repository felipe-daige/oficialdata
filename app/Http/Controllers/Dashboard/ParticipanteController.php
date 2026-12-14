<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Monitoramento\ArquivarProcessosDoAlvo;
use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Concerns\SetsDownloadToken;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoConsulta;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Services\Consultas\PerfilConsultaHistoricoService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Identidades\IdentidadeClienteParticipanteService;
use App\Services\ParecerFiscalService;
use App\Services\Perfis\PerfilExecutivoService;
use App\Services\SaldoService;
use App\Support\BuscaAlvos;
use App\Support\Documento;
use App\Support\HoraBr;
use App\Support\LimiteMemoria;
use App\Support\ParticipanteOrigem;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ParticipanteController extends Controller
{
    use RespondeAjax;
    use SetsDownloadToken;

    private const AUTH_VIEW_PREFIX = 'autenticado.monitoramento.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /** Rótulo curto por fonte p/ os badges compactos da listagem (espelha /app/clientes). */
    private const FONTE_CURTA = [
        'cnd_federal' => 'Federal',
        'cnd_estadual' => 'Estadual',
        'cnd_municipal' => 'Municipal',
        'crf_fgts' => 'FGTS',
        'cndt' => 'CNDT',
        'sintegra' => 'Sintegra',
    ];

    public function __construct(
        protected SaldoService $saldoService,
        protected ResultadoDetalhePresenter $detalhePresenter,
        protected PerfilConsultaHistoricoService $perfilConsultaHistorico,
        protected IdentidadeClienteParticipanteService $identidades,
        protected PerfilExecutivoService $perfilExecutivo,
    ) {}

    /**
     * Formulário de cadastro manual de participante.
     */
    public function create(Request $request)
    {
        $viewName = self::AUTH_VIEW_PREFIX.'novo-participante';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $clientes = Cliente::where('user_id', $userId)
            ->where('ativo', true)
            ->orderByDesc('is_empresa_propria')
            ->orderBy('razao_social')
            ->get();

        $data = [
            'clientes' => $clientes,
            'credits' => $this->saldoService->getBalance($user),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($viewName, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $viewName,
        ], $data));
    }

    /**
     * Salva um novo participante cadastrado manualmente.
     */
    public function store(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $tipDoc = $request->input('tipo_documento', 'PJ');
        $isPF = $tipDoc === 'PF';
        $docLabel = $isPF ? 'CPF' : 'CNPJ';

        $validated = $request->validate([
            'tipo_documento' => 'required|in:PF,PJ',
            'cnpj' => 'required|string|max:18',
            'razao_social' => $isPF ? 'nullable|string|max:255' : 'required|string|max:255',
            'nome_fantasia' => $isPF ? 'required|string|max:255' : 'nullable|string|max:255',
            'inscricao_estadual' => 'nullable|string|max:20',
            'inscricao_municipal' => 'nullable|string|max:30',
            'crt' => 'nullable|'.\App\Support\Crt::regraValidacao(),
            'telefone' => ['nullable', 'string', 'max:20', new \App\Rules\TelefoneBr],
            'cliente_id' => 'required|integer',
            'cep' => ['nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'endereco' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:20',
            'complemento' => 'nullable|string|max:100',
            'bairro' => 'nullable|string|max:100',
            'municipio' => 'nullable|string|max:100',
            'uf' => 'nullable|string|size:2',
            'papel' => 'required|string|'.\App\Support\PapelParticipante::regraValidacao(),
        ], [
            'razao_social.required' => 'Razão social é obrigatória para Pessoa Jurídica.',
            'nome_fantasia.required' => 'Nome completo é obrigatório para Pessoa Física.',
            'cliente_id.required' => 'Escolha onde guardar este documento.',
            'papel.required' => 'Escolha que tipo de parte é esta.',
            'papel.in' => 'Escolha que tipo de parte é esta.',
        ]);

        // Limpar documento (CNPJ ou CPF)
        $doc = preg_replace('/[^0-9]/', '', $validated['cnpj']);
        $expectedLen = $isPF ? 11 : 14;

        if (strlen($doc) !== $expectedLen) {
            return response()->json([
                'success' => false,
                'errors' => ['cnpj' => ["{$docLabel} deve conter {$expectedLen} dígitos."]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $clienteComDocumento = $this->identidades->clienteDoDocumento((int) $user->id, $doc);
        if ($clienteComDocumento) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'cnpj' => [
                        "Este {$docLabel} já está cadastrado como Cliente. Use a ficha do Cliente; ele não pode ser duplicado como Participante.",
                    ],
                ],
                'cliente_id' => $clienteComDocumento->id,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Verificar unicidade (user_id, cnpj)
        $existente = Participante::where('user_id', $user->id)
            ->where('documento', $doc)
            ->first();

        if ($existente) {
            return response()->json([
                'success' => false,
                'errors' => ['cnpj' => ["Este {$docLabel} já está cadastrado na sua base."]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Validar que cliente_id pertence ao usuário
        $clienteId = $validated['cliente_id'] ?? null;
        if ($clienteId) {
            $cliente = Cliente::where('id', $clienteId)
                ->where('user_id', $user->id)
                ->first();
            if (! $cliente) {
                return response()->json([
                    'success' => false,
                    'errors' => ['cliente_id' => ['Cliente não encontrado.']],
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Limpar CEP
        $cep = isset($validated['cep']) ? preg_replace('/[^0-9]/', '', $validated['cep']) : null;

        // Para PF: copiar nome_fantasia para razao_social se vazio (garante listagens)
        $razaoSocial = $validated['razao_social'] ?? null;
        if ($isPF && empty($razaoSocial)) {
            $razaoSocial = $validated['nome_fantasia'];
        }

        try {
            $participante = Participante::create([
                'user_id' => $user->id,
                'documento' => $doc,
                'tipo_documento' => $tipDoc,
                'razao_social' => $razaoSocial,
                'nome_fantasia' => $validated['nome_fantasia'] ?? null,
                'inscricao_estadual' => $isPF ? null : ($validated['inscricao_estadual'] ?? null),
                'inscricao_municipal' => $isPF ? null : ($validated['inscricao_municipal'] ?? null),
                'crt' => $isPF ? null : ($validated['crt'] ?? null),
                'telefone' => $validated['telefone'] ?? null,
                'cliente_id' => $clienteId,
                'cep' => $cep,
                'endereco' => $validated['endereco'] ?? null,
                'numero' => $validated['numero'] ?? null,
                'complemento' => $validated['complemento'] ?? null,
                'bairro' => $validated['bairro'] ?? null,
                'municipio' => $validated['municipio'] ?? null,
                'uf' => $validated['uf'] ?? null,
                'origem_tipo' => 'MANUAL',
                'papel' => $validated['papel'],
            ]);

            Log::info('Participante criado manualmente', [
                'user_id' => $user->id,
                'participante_id' => $participante->id,
                'tipo_documento' => $tipDoc,
                'documento' => $doc,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Participante cadastrado com sucesso!',
                'participante_id' => $participante->id,
                'redirect' => '/app/participantes',
            ]);
        } catch (\Exception $e) {
            Log::error('Erro ao criar participante manualmente', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erro ao cadastrar participante. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Formulário de edição de participante (reutiliza view novo-participante).
     */
    public function edit(Request $request, $id)
    {
        $viewName = self::AUTH_VIEW_PREFIX.'novo-participante';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $participante = Participante::where('user_id', $userId)->findOrFail($id);

        $clientes = Cliente::where('user_id', $userId)
            ->where('ativo', true)
            ->orderByDesc('is_empresa_propria')
            ->orderBy('razao_social')
            ->get();

        $data = [
            'participante' => $participante,
            'clientes' => $clientes,
            'credits' => $this->saldoService->getBalance($user),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($viewName, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $viewName,
        ], $data));
    }

    /**
     * Atualiza um participante existente.
     */
    public function update(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $participante = Participante::where('user_id', $user->id)->findOrFail($id);

        $isPF = $participante->tipo_documento === 'PF';

        $validated = $request->validate([
            'razao_social' => $isPF ? 'nullable|string|max:255' : 'required|string|max:255',
            'nome_fantasia' => $isPF ? 'required|string|max:255' : 'nullable|string|max:255',
            'inscricao_estadual' => 'nullable|string|max:20',
            'inscricao_municipal' => 'nullable|string|max:30',
            'crt' => 'nullable|'.\App\Support\Crt::regraValidacao(),
            'telefone' => ['nullable', 'string', 'max:20', new \App\Rules\TelefoneBr],
            'cliente_id' => 'required|integer',
            'cep' => ['nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'endereco' => 'nullable|string|max:255',
            'numero' => 'nullable|string|max:20',
            'complemento' => 'nullable|string|max:100',
            'bairro' => 'nullable|string|max:100',
            'municipio' => 'nullable|string|max:100',
            'uf' => 'nullable|string|size:2',
            'papel' => 'required|string|'.\App\Support\PapelParticipante::regraValidacao(),
        ], [
            'razao_social.required' => 'Razão social é obrigatória para Pessoa Jurídica.',
            'nome_fantasia.required' => 'Nome completo é obrigatório para Pessoa Física.',
            'cliente_id.required' => 'Escolha onde guardar este documento.',
            'papel.required' => 'Escolha que tipo de parte é esta.',
            'papel.in' => 'Escolha que tipo de parte é esta.',
        ]);

        // Validar que cliente_id pertence ao usuário
        $clienteId = $validated['cliente_id'] ?? null;
        if ($clienteId) {
            $cliente = Cliente::where('id', $clienteId)
                ->where('user_id', $user->id)
                ->first();
            if (! $cliente) {
                return response()->json([
                    'success' => false,
                    'errors' => ['cliente_id' => ['Cliente não encontrado.']],
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Limpar CEP
        $cep = isset($validated['cep']) ? preg_replace('/[^0-9]/', '', $validated['cep']) : null;

        // Para PF: copiar nome_fantasia para razao_social se vazio
        $razaoSocial = $validated['razao_social'] ?? null;
        if ($isPF && empty($razaoSocial)) {
            $razaoSocial = $validated['nome_fantasia'];
        }

        // O dono é campo OBRIGATÓRIO do formulário: todo update é uma declaração explícita de onde
        // guardar o participante. Some o flag que marca o vínculo como provisório — sem isso a
        // reclassificação da importação continuaria autorizada a mover o participante depois
        // (ver DefinirClienteXmlService). Vale mesmo quando o usuário reafirma o mesmo cliente:
        // o que deixa de ser placeholder é o vínculo, não o valor.
        $origemRef = (array) $participante->origem_ref;
        unset($origemRef['dono_provisorio']);
        // Salvar a ficha é o usuário dizer que viu o nome: o aviso de troca pelo oficial sai.
        unset($origemRef['nome_substituido']);

        // A nota de proveniência automática explica como o participante chegou ao dono ANTERIOR.
        // Se o usuário acabou de trocar de dono, ela passa a descrever um vínculo que não existe
        // mais — sai junto. Dono inalterado mantém a nota, que segue explicando o vínculo atual.
        if ((int) $participante->cliente_id !== (int) $clienteId) {
            unset($origemRef['reatribuicao']);
        }

        try {
            $participante->update([
                'origem_ref' => $origemRef ?: null,
                'razao_social' => $razaoSocial,
                'nome_fantasia' => $validated['nome_fantasia'] ?? null,
                'inscricao_estadual' => $isPF ? null : ($validated['inscricao_estadual'] ?? null),
                'inscricao_municipal' => $isPF ? null : ($validated['inscricao_municipal'] ?? null),
                'crt' => $isPF ? null : ($validated['crt'] ?? null),
                'telefone' => $validated['telefone'] ?? null,
                'cliente_id' => $clienteId,
                'cep' => $cep,
                'endereco' => $validated['endereco'] ?? null,
                'numero' => $validated['numero'] ?? null,
                'complemento' => $validated['complemento'] ?? null,
                'bairro' => $validated['bairro'] ?? null,
                'municipio' => $validated['municipio'] ?? null,
                'uf' => $validated['uf'] ?? null,
                'papel' => $validated['papel'],
            ]);

            Log::info('Participante atualizado', [
                'user_id' => $user->id,
                'participante_id' => $participante->id,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Participante atualizado com sucesso!',
                'participante_id' => $participante->id,
                'redirect' => '/app/participante/'.$participante->id,
            ]);
        } catch (\Exception $e) {
            Log::error('Erro ao atualizar participante', [
                'user_id' => $user->id,
                'participante_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erro ao atualizar participante. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Lista participantes importados com filtros.
     */
    public function index(Request $request)
    {
        $participantesView = self::AUTH_VIEW_PREFIX.'participantes-importados';

        if (! view()->exists($participantesView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        // Filtros
        $clienteId = $request->get('cliente');
        // Cliente de OUTRA conta é 404. Cliente da conta sem participantes não é erro: o filtro do
        // topo lista todo cliente ativo, e escolher um vazio precisa cair no estado vazio da lista.
        if ($clienteId) {
            Cliente::where('user_id', $userId)->findOrFail($clienteId);
        }
        // Origem é DERIVADA (importacao_efd_id/origem_tipo) — o n8n não preenche origem_tipo,
        // então filtrar pelo valor cru nunca casava nada. Whitelist de grupos derivados.
        $origemTipo = in_array($request->get('origem'), ['efd', 'xml', 'manual', 'investigacao'], true) ? $request->get('origem') : null;
        $busca = $request->get('busca');
        $regimeTributario = $request->get('regime');
        $situacaoCadastral = $request->get('situacao');
        $uf = $request->get('uf');
        $tipoDocumento = strtoupper((string) $request->get('tipo_documento', ''));

        // Filtros de consulta/risco (whitelist) — alinhados com /app/clientes.
        $stValida = ['nunca', 'desatualizada', 'recente'];
        $statusConsulta = in_array($request->get('status_consulta'), $stValida, true) ? $request->get('status_consulta') : null;
        $regValida = ['regular', 'irregular', 'indeterminada', 'nao_consultado'];
        $regularidade = in_array($request->get('regularidade'), $regValida, true) ? $request->get('regularidade') : null;
        $monitorado = in_array($request->get('monitorado'), ['sim', 'nao'], true) ? $request->get('monitorado') : null;
        $ordem = $request->get('ordem') === 'nome' ? 'nome' : 'recentes';

        // Papel DECLARADO (docs/plataforma/identidade/README.md §F2) — coluna, não derivação. Whitelist:
        // valor fora do conjunto é ignorado, igual aos outros filtros desta tela.
        $papelFiltro = in_array($request->get('papel'), \App\Support\PapelParticipante::valores(), true)
            ? $request->get('papel')
            : null;

        $resumoService = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class);

        // Regularidade por participante (só quando o filtro é usado).
        $regularidadeMap = $regularidade !== null ? $resumoService->regularidadePorParticipante($userId) : [];

        // Query de participantes com filtros
        $participantesQuery = Participante::where('user_id', $userId)
            ->excludingEmpresaPropria()
            ->with([
                'cliente',
                'assinaturas' => fn ($q) => $q
                    ->whereIn('status', ['ativo', 'pausado'])
                    ->orderByRaw("CASE WHEN status = 'ativo' THEN 0 ELSE 1 END")
                    ->orderBy('updated_at', 'desc'),
            ])
            ->when($clienteId, fn ($q) => $q->where('cliente_id', $clienteId))
            ->when($origemTipo, fn ($q) => $this->aplicarFiltroOrigem($q, $origemTipo))
            ->when($regimeTributario, fn ($q) => $q->where('regime_tributario', 'ilike', $regimeTributario))
            ->when($situacaoCadastral, fn ($q) => $q->where('situacao_cadastral', $situacaoCadastral))
            ->when($uf, fn ($q) => $q->where('uf', $uf))
            ->when($tipoDocumento === 'CPF', fn ($q) => $q->somenteCpf())
            ->when($tipoDocumento === 'CNPJ', fn ($q) => $q->somenteCnpj())
            ->when($papelFiltro, fn ($q) => $q->where('papel', $papelFiltro))
            ->when($statusConsulta, function ($q) use ($statusConsulta) {
                $corte = Carbon::now()->subDays(30);
                match ($statusConsulta) {
                    'nunca' => $q->whereNull('ultima_consulta_em'),
                    'recente' => $q->where('ultima_consulta_em', '>=', $corte),
                    'desatualizada' => $q->where('ultima_consulta_em', '<', $corte),
                    default => null,
                };
            })
            ->when($regularidade, function ($q) use ($regularidade, $regularidadeMap) {
                if ($regularidade === 'nao_consultado') {
                    $q->whereNotIn('id', array_keys($regularidadeMap));
                } else {
                    $q->whereIn('id', array_keys(array_filter(
                        $regularidadeMap,
                        fn (string $c) => $c === $regularidade
                    )));
                }
            })
            ->when($monitorado, function ($q) use ($monitorado) {
                $ativa = fn ($sub) => $sub->whereIn('status', ['ativo', 'pausado']);
                $monitorado === 'sim' ? $q->whereHas('assinaturas', $ativa) : $q->whereDoesntHave('assinaturas', $ativa);
            });

        // Busca depois dos filtros e antes da ordem da tela (ver BuscaAlvos::filtrarLista):
        // termos em qualquer ordem, sem acento, nome fantasia, CNPJ com ou sem máscara.
        $participantesQuery = BuscaAlvos::filtrarLista($participantesQuery, $busca, BuscaAlvos::COLUNAS_LISTA_PARTICIPANTE);

        // Mesma ordenação inicial de clientes: últimos cadastros primeiro.
        $ordem === 'nome'
            ? $participantesQuery->orderByRaw('razao_social asc nulls last')
            : $participantesQuery->orderBy('created_at', 'desc')->orderBy('participantes.id', 'desc');

        $participantes = $participantesQuery->paginate(20)->withQueryString();
        $agora = Carbon::now();
        $participanteIds = $participantes->getCollection()->pluck('id')->all();
        $ultimosResultados = ConsultaResultado::query()
            ->whereIn('participante_id', $participanteIds)
            ->whereHas('lote', fn ($query) => $query->where('user_id', $userId))
            ->whereIn('status', [ConsultaResultado::STATUS_SUCESSO, ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT])
            ->orderBy('consultado_em', 'desc')
            ->get()
            ->groupBy('participante_id');

        $certidoesPorDocumento = \App\Models\Certidao::query()
            ->where('user_id', $userId)
            ->whereIn('alvo_documento', $participantes->getCollection()->pluck('documento'))
            ->get()->groupBy('alvo_documento');
        $resumoConsultas = app(\App\Services\Cadastros\ConsultaResumo::class);

        $participantes->getCollection()->transform(function (Participante $participante) use ($agora, $ultimosResultados, $certidoesPorDocumento, $resumoConsultas) {
            // `papel_participante_*` (não `papel_label`/`papel_hex`): ParteOperacaoPresenter já
            // produz um `papel_hex` com outro significado (cliente vs participante, contrato do
            // card DANFE).
            $participante->setAttribute('papel_participante_label', \App\Support\PapelParticipante::rotulo($participante->papel));
            $participante->setAttribute('papel_participante_hex', \App\Support\PapelParticipante::hex($participante->papel));

            $origem = $this->origemBadge($participante);
            $participante->setAttribute('origem_label', $origem['label']);
            $participante->setAttribute('origem_hex', $origem['hex']);
            $participante->setAttribute('origem_url', $origem['url'] ?? null);
            $participante->setAttribute('origem_arquivo', $origem['arquivo'] ?? null);

            $assinatura = $participante->assinaturas->first();
            $resultados = $ultimosResultados->get($participante->id, collect());
            $ultimaConsulta = $resultados->first()?->consultado_em ?? $participante->ultima_consulta_em;

            $consultaStatus = 'nunca_consultado';
            $consultaStatusLabel = 'Não Consultado';
            $consultaStatusHex = '#9ca3af';
            $consultaStatusMeta = 'Sem consulta realizada';

            if ($ultimaConsulta) {
                $diasSemConsulta = $ultimaConsulta->diffInDays($agora);

                if ($diasSemConsulta > 30) {
                    $consultaStatus = 'desatualizada';
                    $consultaStatusLabel = 'Consulta desatualizada';
                    $consultaStatusHex = '#b45309';
                    $consultaStatusMeta = 'Última atualização em '.$ultimaConsulta->format('d/m/Y H:i');
                } else {
                    $consultaStatus = 'consultado_recente';
                    $consultaStatusLabel = 'Consultado recentemente';
                    $consultaStatusHex = '#047857';
                    $consultaStatusMeta = 'Última atualização em '.$ultimaConsulta->format('d/m/Y H:i');
                }
            }

            $assinaturaLabel = null;
            $assinaturaHex = null;

            if ($assinatura) {
                $assinaturaLabel = $assinatura->status === 'ativo' ? 'Monitoramento ativo' : 'Monitoramento pausado';
                $assinaturaHex = $assinatura->status === 'ativo' ? '#1f2937' : '#6b7280';
            }

            $resumo = $resumoConsultas->resumir($resultados, $certidoesPorDocumento->get($participante->documento, collect()));
            $participante->setAttribute('certidoes_badges', $resumo['fontes']);
            $participante->setAttribute('consulta_atencao', $resumo['contagens']);
            if (! $ultimaConsulta && $resumo['fontes'] !== []) {
                $consultaStatusLabel = 'Certidões arquivadas';
                $consultaStatusMeta = 'Consulte a validade nos detalhes';
            }

            $participante->setAttribute('consulta_status', $consultaStatus);
            $participante->setAttribute('consulta_status_label', $consultaStatusLabel);
            $participante->setAttribute('consulta_status_hex', $consultaStatusHex);
            $participante->setAttribute('consulta_status_meta', $consultaStatusMeta);
            $participante->setAttribute('assinatura_label', $assinaturaLabel);
            $participante->setAttribute('assinatura_hex', $assinaturaHex);

            return $participante;
        });

        // Contagens para KPI cards
        $baseQuery = Participante::where('user_id', $userId)->excludingEmpresaPropria();
        $totalParticipantes = (clone $baseQuery)->count();
        $totalAtiva = (clone $baseQuery)->where('situacao_cadastral', 'ATIVA')->count();
        $totalIrregular = (clone $baseQuery)->whereIn('situacao_cadastral', ['BAIXADA', 'SUSPENSA', 'INAPTA'])->count();
        $totalSemConsulta = (clone $baseQuery)->whereNull('ultima_consulta_em')->count();

        // Buscar clientes para o filtro (excluindo empresa própria)
        $clientes = Cliente::where('user_id', $userId)
            ->where('ativo', true)
            ->where('is_empresa_propria', false)
            ->orderBy('razao_social')
            ->get();

        // Grupos de origem derivados (origem_tipo cru não é confiável — n8n não preenche)
        $origens = [
            'efd' => 'Importação EFD',
            'xml' => 'Importação XML',
            'manual' => 'Cadastro manual',
            'investigacao' => 'Investigação',
        ];

        // UFs distintas para o filtro
        $ufs = Participante::where('user_id', $userId)
            ->excludingEmpresaPropria()
            ->whereNotNull('uf')
            ->where('uf', '!=', '')
            ->distinct()
            ->orderBy('uf')
            ->pluck('uf');

        $data = [
            'participantes' => $participantes,
            'clientes' => $clientes,
            'origens' => $origens,
            'ufs' => $ufs,
            'currentListUrl' => $request->getRequestUri(),
            'totalParticipantes' => $totalParticipantes,
            'totalAtiva' => $totalAtiva,
            'totalIrregular' => $totalIrregular,
            'totalSemConsulta' => $totalSemConsulta,
            'filtros' => [
                'cliente' => $clienteId,
                'origem' => $origemTipo,
                'busca' => $busca,
                'regime' => $regimeTributario,
                'situacao' => $situacaoCadastral,
                'uf' => $uf,
                'tipo_documento' => $tipoDocumento,
                'papel' => $papelFiltro,
                'status_consulta' => $statusConsulta,
                'regularidade' => $regularidade,
                'monitorado' => $monitorado,
                'ordem' => $ordem,
            ],
            'credits' => $this->saldoService->getBalance($user),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($participantesView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $participantesView,
        ], $data));
    }

    /**
     * Retorna todos os IDs de participantes matching os filtros atuais (para "Selecionar todos").
     */
    public function todosIds(Request $request): JsonResponse
    {
        $user = Auth::user();
        $userId = (int) $user->id;

        $query = Participante::where('user_id', $userId)
            ->excludingEmpresaPropria()
            ->somenteCnpj()
            ->when($request->cliente, fn ($q, $v) => $q->where('cliente_id', $v))
            ->when(in_array($request->origem, ['efd', 'xml', 'manual'], true), fn ($q) => $this->aplicarFiltroOrigem($q, $request->origem))
            ->when($request->regime, fn ($q, $v) => $q->where('regime_tributario', 'ilike', $v))
            ->when($request->situacao, fn ($q, $v) => $q->where('situacao_cadastral', $v))
            ->when($request->uf, fn ($q, $v) => $q->where('uf', $v))
            ->when(strtoupper((string) $request->tipo_documento) === 'CPF', fn ($q) => $q->somenteCpf())
            ->when(strtoupper((string) $request->tipo_documento) === 'CNPJ', fn ($q) => $q->somenteCnpj())
            ->when(in_array($request->papel, \App\Support\PapelParticipante::valores(), true), fn ($q) => $q->where('papel', $request->papel))
            ->when(in_array($request->status_consulta, ['nunca', 'desatualizada', 'recente'], true), function ($q) use ($request) {
                $corte = Carbon::now()->subDays(30);
                match ($request->status_consulta) {
                    'nunca' => $q->whereNull('ultima_consulta_em'),
                    'recente' => $q->where('ultima_consulta_em', '>=', $corte),
                    'desatualizada' => $q->where('ultima_consulta_em', '<', $corte),
                    default => null,
                };
            })
            ->when(in_array($request->regularidade, ['regular', 'irregular', 'indeterminada', 'nao_consultado'], true), function ($q) use ($request, $userId) {
                $map = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class)
                    ->regularidadePorParticipante($userId);
                if ($request->regularidade === 'nao_consultado') {
                    $q->whereNotIn('id', array_keys($map));
                } else {
                    $q->whereIn('id', array_keys(array_filter($map, fn (string $c) => $c === $request->regularidade)));
                }
            })
            ->when(in_array($request->monitorado, ['sim', 'nao'], true), function ($q) use ($request) {
                $ativa = fn ($sub) => $sub->whereIn('status', ['ativo', 'pausado']);
                $request->monitorado === 'sim' ? $q->whereHas('assinaturas', $ativa) : $q->whereDoesntHave('assinaturas', $ativa);
            });

        // Mesma busca da lista — "selecionar todos" não pode marcar quem a tela não mostra.
        $ids = BuscaAlvos::filtrarLista($query, $request->busca, BuscaAlvos::COLUNAS_LISTA_PARTICIPANTE)->pluck('id');

        return response()->json(['success' => true, 'ids' => $ids, 'total' => $ids->count()]);
    }

    /**
     * Detalhes de um participante específico.
     */
    public function show(Request $request, $id)
    {
        $participanteView = self::AUTH_VIEW_PREFIX.'participante';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $participante = Participante::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        // Carregar consultas do participante
        $consultas = MonitoramentoConsulta::where('participante_id', $participante->id)
            ->where('user_id', $userId)
            ->with('plano')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        // Buscar assinatura ativa ou pausada
        $assinaturaAtiva = MonitoramentoAssinatura::where('participante_id', $participante->id)
            ->where('user_id', $userId)
            ->whereIn('status', ['ativo', 'pausado'])
            ->with('plano')
            ->first();

        // Carregar planos disponíveis
        $planos = MonitoramentoPlano::ativos();

        // Estatísticas do participante - combinar ambos sistemas
        $monitoramentoTotal = MonitoramentoConsulta::where('participante_id', $participante->id)
            ->where('user_id', $userId)->count();
        $monitoramentoSucesso = MonitoramentoConsulta::where('participante_id', $participante->id)
            ->where('user_id', $userId)->where('status', 'sucesso')->count();
        $monitoramentoErro = MonitoramentoConsulta::where('participante_id', $participante->id)
            ->where('user_id', $userId)->where('status', 'erro')->count();
        $monitoramentoSaldoUnidades = MonitoramentoConsulta::where('participante_id', $participante->id)
            ->where('user_id', $userId)->sum('creditos_cobrados');

        // Consultas em lote (sistema novo)
        $consultaLoteTotal = ConsultaResultado::where('participante_id', $participante->id)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))->count();
        $consultaLoteSucesso = ConsultaResultado::where('participante_id', $participante->id)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where('status', 'sucesso')->count();
        $consultaLoteErro = ConsultaResultado::where('participante_id', $participante->id)
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->whereIn('status', ['erro', 'timeout'])->count();

        // Valor gasto no sistema novo (lotes). Cada lote cobra por N participantes, então
        // atribui a fração deste participante conforme o total persistido do lote.
        // Pós-cutover (2026-06-07) toda consulta de CNPJ roda em lote; sem isto o "Valor gasto"
        // ficava preso só no MonitoramentoConsulta legado (vazio) e nunca atualizava.
        $loteSaldoUnidades = ConsultaLote::whereHas('participantes', fn ($q) => $q->where('participantes.id', $participante->id))
            ->where('user_id', $userId)
            ->get(['creditos_cobrados', 'total_participantes'])
            ->sum(fn ($l) => ($l->creditos_cobrados) / max(1, (int) $l->total_participantes));

        $estatisticas = [
            'total_consultas' => $monitoramentoTotal + $consultaLoteTotal,
            'consultas_sucesso' => $monitoramentoSucesso + $consultaLoteSucesso,
            'consultas_erro' => $monitoramentoErro + $consultaLoteErro,
            'valor_utilizado_reais' => ($monitoramentoSaldoUnidades + $loteSaldoUnidades),
        ];

        $snapshot = app(\App\Services\Perfis\PerfilCnpjSnapshotService::class)
            ->resolver($userId, (string) $participante->documento);
        $ultimaConsulta = $snapshot['ultima_consulta'];
        $dadosConsulta = $snapshot['dados'];
        $scorePersistido = $snapshot['score'];

        // Reusa o presenter canônico das Consultas para exibir todas as seis fontes no mesmo
        // padrão visual: cinco certidões + SINTEGRA, incluindo mensagem e comprovante.
        $fontesConsulta = $ultimaConsulta
            ? array_values(array_filter(
                $this->detalhePresenter->blocos($ultimaConsulta),
                fn (array $bloco) => ($bloco['chave'] ?? null) !== 'cadastro'
            ))
            : [];
        $certidoesConsulta = $ultimaConsulta
            ? $this->detalhePresenter->certidoes($ultimaConsulta)
            : [];

        $returnToUrl = $this->resolveReturnToUrl($request, (string) $request->query('return_to', ''));

        $data = [
            'participante' => $participante,
            'consultas' => $consultas,
            'assinaturaAtiva' => $assinaturaAtiva,
            'planos' => $planos,
            'estatisticas' => $estatisticas,
            'returnToUrl' => $returnToUrl,
            'ultimaConsulta' => $ultimaConsulta,
            'fontesConsulta' => $fontesConsulta,
            'certidoesConsulta' => $certidoesConsulta,
            'historicoConsultasPerfil' => $this->perfilConsultaHistorico->paraParticipante($participante),
            'parecerFiscal' => $ultimaConsulta
                ? app(ParecerFiscalService::class)->gerar($ultimaConsulta->getParecerFiscalPayload())
                : [],
            'origemParticipante' => ParticipanteOrigem::dados($participante),
        ];

        $scoreCalc = $ultimaConsulta?->calcularScore();
        // Score de Risco por eixos vale para CNPJ e CPF (13/11/2026).
        $data['score'] = $scoreCalc;
        $data['score_detalhamento'] = $scoreCalc
            ? app(\App\Services\RiskScoreService::class)->detalharParaAtor($scoreCalc['eixos'] ?? null)
            : [];

        $alertasPerfil = \App\Models\Alerta::doUsuario($userId)
            ->ativos()
            ->where('participante_id', $participante->id)
            ->orderByDesc('prioridade')
            ->limit(10)
            ->get()
            ->map(fn (\App\Models\Alerta $alerta) => [
                'severidade' => $alerta->severidade,
                'titulo' => $alerta->titulo,
                'descricao' => $alerta->descricao,
            ])
            ->all();

        if ($alertasPerfil === []) {
            $alertasPerfil = $data['parecerFiscal'];
        }

        $data['perfilCnpj'] = [
            'is_cpf' => $participante->is_cpf,
            'alertas' => $alertasPerfil,
            'cadastro' => app(\App\Services\Perfis\PerfilCnpjViewData::class)
                ->cadastro($participante, $dadosConsulta, $ultimaConsulta?->consultado_em),
            'score_detalhamento' => $data['score_detalhamento'],
            'score_total' => $data['score']['score_total'] ?? null,
            'score_classificacao' => $data['score']['classificacao'] ?? 'nao_avaliado',
            'score_cobertura' => (array) ($data['score']['cobertura'] ?? []),
            'score_atualizado_em' => $scorePersistido?->ultima_consulta_em ?? $ultimaConsulta?->consultado_em,
            'fontes_consulta' => $fontesConsulta,
            'certidoes_consulta' => $certidoesConsulta,
            'ultima_consulta' => $ultimaConsulta,
            'entity_id' => $participante->id,
            'historico' => $data['historicoConsultasPerfil'],
            'documento' => $participante->documento,
        ];
        $data['executivo'] = $this->perfilExecutivo->montar($participante, $data['perfilCnpj'], $request);

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($participanteView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $participanteView,
        ], $data));
    }

    /**
     * Exclui um participante e seus registros associados (cascades do DB).
     */
    public function destroy(Request $request, $id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $participante = Participante::where('id', $id)
            ->where('user_id', $userId)
            ->first();

        if (! $participante) {
            return response()->json([
                'success' => false,
                'error' => 'Participante não encontrado.',
            ], Response::HTTP_NOT_FOUND);
        }

        // Contar registros associados antes de deletar
        $assinaturas = MonitoramentoAssinatura::where('participante_id', $participante->id)->count();
        $consultas = MonitoramentoConsulta::where('participante_id', $participante->id)->count();
        $scores = $participante->score()->exists() ? 1 : 0;
        $consultaLoteResultados = ConsultaResultado::where('participante_id', $participante->id)->count();

        try {
            $razaoSocial = $participante->razao_social;
            $cnpj = $participante->documento;

            // DB cascades handle: assinaturas, consultas, scores, pivot grupos
            // consulta_resultados: SET NULL on participante_id
            //
            // Arquivar e apagar são UM ato: `processos.participante_id` é `nullOnDelete`, então
            // se o delete estourar depois do arquivamento o acervo teria adormecido sozinho, sem
            // vínculo nenhum para desfazer a operação.
            $processosArquivados = DB::transaction(function () use ($participante) {
                // ANTES do delete — depois o vínculo já é NULL e não há como reencontrá-los.
                $arquivados = (new ArquivarProcessosDoAlvo)->execute('participante', $participante->id);

                $participante->delete();

                return $arquivados;
            });

            Log::info('Participante excluído', [
                'user_id' => $userId,
                'participante_id' => $id,
                'cnpj' => $cnpj,
                'deletados' => compact('assinaturas', 'consultas', 'scores'),
                'processos_arquivados' => $processosArquivados,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Participante excluído com sucesso.',
                'deletados' => [
                    'assinaturas' => $assinaturas,
                    'consultas' => $consultas,
                    'scores' => $scores,
                    // Já não são apagados: a consulta foi paga e a linha sobrevive órfã, legível
                    // por `alvo_documento`. Ver a migration de consulta_resultados.
                    'consulta_resultados_desvinculados' => $consultaLoteResultados,
                ],
                'processos_arquivados' => $processosArquivados,
            ]);
        } catch (\Exception $e) {
            Log::error('Erro ao excluir participante', [
                'user_id' => $userId,
                'participante_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erro ao excluir participante. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Bulk delete participantes.
     * DB cascades handle: assinaturas, consultas, scores, pivot grupos, consulta_lote_resultados.
     */
    public function bulkExcluir(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuario nao autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
        ]);

        $cpfSelecionados = Participante::where('user_id', $userId)
            ->whereIn('id', $validated['ids'])
            ->somenteCpf()
            ->count();

        if ($cpfSelecionados > 0) {
            return response()->json([
                'success' => false,
                'error' => 'CPFs não podem ser selecionados para ações em lote.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            [$count, $processosArquivados] = DB::transaction(function () use ($userId, $validated) {
                // Só os IDS DESTE usuário: o delete abaixo já filtra por `user_id`, e arquivar
                // pela lista crua adormeceria processo de outra conta com um id chutado no POST.
                $ids = Participante::where('user_id', $userId)
                    ->whereIn('id', $validated['ids'])
                    ->pluck('id');

                // ANTES do delete — `processos.participante_id` é `nullOnDelete`.
                $arquivados = 0;
                foreach ($ids as $participanteId) {
                    $arquivados += (new ArquivarProcessosDoAlvo)->execute('participante', (int) $participanteId);
                }

                $apagados = Participante::where('user_id', $userId)
                    ->whereIn('id', $ids)
                    ->delete();

                return [$apagados, $arquivados];
            });

            Log::info('Participantes excluidos em lote', [
                'user_id' => $userId,
                'count' => $count,
                'ids' => $validated['ids'],
                'processos_arquivados' => $processosArquivados,
            ]);

            return response()->json([
                'success' => true,
                'message' => $count.' participante(s) excluido(s) com sucesso.',
                'count' => $count,
                'processos_arquivados' => $processosArquivados,
            ]);
        } catch (\Exception $e) {
            Log::error('Erro ao excluir participantes em lote', [
                'user_id' => $userId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Erro ao excluir participantes. Tente novamente.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Retorna participantes por array de IDs (JSON para AJAX).
     * Usado quando n8n envia participante_ids no payload de conclusão.
     */
    public function porIds(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $ids = $request->input('ids', []);

        if (empty($ids) || ! is_array($ids)) {
            return response()->json([
                'success' => false,
                'error' => 'Nenhum ID de participante fornecido.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Converter strings para inteiros (n8n pode enviar ["295", "325"] como strings)
        $ids = array_map('intval', $ids);

        // Buscar participantes pelos IDs, garantindo que pertencem ao usuário
        $perPage = $request->input('per_page', 10);
        $query = Participante::whereIn('id', $ids)
            ->where('user_id', $user->id);

        $query->orderBy('created_at', 'desc');

        $participantes = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'participantes' => $participantes->map(function ($p) {
                return [
                    'id' => $p->id,
                    'cnpj' => $p->documento,
                    'razao_social' => $p->razao_social,
                    'situacao_cadastral' => $p->situacao_cadastral,
                    'regime_tributario' => $p->regime_tributario,
                    'uf' => $p->uf,
                ];
            }),
            'total' => $participantes->total(),
            'per_page' => $participantes->perPage(),
            'current_page' => $participantes->currentPage(),
            'last_page' => $participantes->lastPage(),
            'prev_page_url' => $participantes->previousPageUrl(),
            'next_page_url' => $participantes->nextPageUrl(),
        ]);
    }

    /**
     * Gera e baixa o dossiê completo do participante em PDF.
     */
    public function dossiePdf(\Illuminate\Http\Request $request, $id)
    {
        if (! \Illuminate\Support\Facades\Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $participante = \App\Models\Participante::where('id', $id)
            ->where('user_id', (int) \Illuminate\Support\Facades\Auth::id())
            ->firstOrFail();

        $dados = app(\App\Services\Participantes\DossieParticipanteBuilder::class)->montar($participante);

        $arquivo = 'dossie_'.Documento::normalizar((string) $participante->documento);

        // ?formato=xlsx → planilha no modelo de design aprovado (mesma fonte do PDF)
        if ($request->query('formato') === 'xlsx') {
            return $this->comTokenDownload(
                app(\App\Services\Dossie\DossieXlsxBuilder::class)
                    ->download($dados, $participante, $arquivo.'.xlsx'),
                $request
            );
        }

        return $this->comTokenDownload(
            \App\Support\PdfReport::render('reports.dossie.participante', $dados, 'portrait')
                ->download($arquivo.'.pdf'),
            $request
        );
    }

    /**
     * Aplica o filtro de origem por grupo DERIVADO (efd|xml|manual). origem_tipo cru não é
     * confiável (o n8n não preenche na importação EFD), então EFD é inferido pelo vínculo
     * com a importação; valores legados SPED_* continuam aceitos.
     */
    private function aplicarFiltroOrigem($query, string $origem): void
    {
        match ($origem) {
            'efd' => $query->where(fn ($s) => $s
                ->whereNotNull('importacao_efd_id')
                ->orWhere('origem_tipo', 'ilike', 'SPED%')),
            'xml' => $query->whereNull('importacao_efd_id')
                ->whereIn(DB::raw('upper(origem_tipo)'), ['XML', 'NFE', 'NFSE', 'CTE']),
            'manual' => $query->where('origem_tipo', 'MANUAL'),
            // Guardado do canvas de investigação — o balde que cresce sozinho na advocacia, e o
            // único cujo contexto (qual diligência) vive em origem_ref.
            'investigacao' => $query->where('origem_tipo', 'INVESTIGACAO'),
            default => null,
        };
    }

    /**
     * Badge de origem derivado dos dados reais (importação vinculada > origem_tipo legado).
     *
     * @return array{label: string, hex: string}
     */
    private function origemBadge(Participante $participante): array
    {
        return ParticipanteOrigem::dados($participante);
    }

    /**
     * Gera um PDF único com o dossiê de cada participante selecionado.
     * Espelha ClienteController::dossieLote (mesmo teto, mesmo racional de render síncrono).
     */
    public function dossieLote(Request $request)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect('/login');
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer',
        ]);

        $teto = \App\Services\Clientes\DossieLoteBuilder::TETO_ITENS;

        // Ordem alfabética decide quem entra quando a seleção passa do teto.
        $participantes = Participante::where('user_id', (int) $user->id)
            ->whereIn('id', $validated['ids'])
            ->orderByRaw("COALESCE(razao_social, nome_fantasia, documento, '') asc")
            ->limit($teto + 1)
            ->get();

        if ($participantes->isEmpty()) {
            return redirect()
                ->route('app.participantes')
                ->with('export_erro', 'Nenhum participante válido na seleção para gerar o dossiê.');
        }

        $truncado = $participantes->count() > $teto;
        $builder = app(\App\Services\Participantes\DossieParticipanteBuilder::class);
        $dossies = $participantes->take($teto)
            ->map(fn (Participante $p) => $builder->montar($p))
            ->values()
            ->all();

        // Dossiê multiplica páginas/tabelas no dompdf e o render é síncrono — mesmos
        // limites do dossiê em lote de clientes.
        LimiteMemoria::garantir('1024M');
        set_time_limit(240);

        return \App\Support\PdfReport::render('reports.dossie.participantes-lote', [
            'dossies' => $dossies,
            'truncado' => $truncado,
            'gerado_em' => HoraBr::agora(),
        ], 'portrait')->download('dossies_participantes_'.now()->format('Ymd_Hi').'.pdf');
    }

    /**
     * Payload da listagem dos participantes selecionados (escopo `user_id`). Base comum de
     * PDF/XLSX/CSV. Devolve `null` quando a seleção não tem nenhum participante válido.
     */
    private function listagemSelecionada(Request $request, \App\Services\Participantes\ParticipanteListagemBuilder $builder): ?array
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1|max:1000',
            'ids.*' => 'integer',
        ]);

        return $builder->montar((int) Auth::id(), $validated['ids']);
    }

    private function listagemVaziaRedirect()
    {
        return redirect()
            ->route('app.participantes')
            ->with('export_erro', 'Nenhum participante válido na seleção para exportar.');
    }

    /**
     * PDF de listagem ("de uma folha") dos participantes selecionados. Panorama tabular
     * (cadastral + papel + volume movimentado + regularidade), complementar ao dossiê.
     */
    public function exportarPdf(Request $request, \App\Services\Participantes\ParticipanteListagemBuilder $builder)
    {
        if (! Auth::user()) {
            return redirect('/login');
        }

        $dados = $this->listagemSelecionada($request, $builder);

        if ($dados === null) {
            return $this->listagemVaziaRedirect();
        }

        return $this->comTokenDownload(
            \App\Support\Reports\SenhaPdf::aplicar(
                \App\Support\PdfReport::render('reports.participantes-listagem', $dados),
                $request,
            )->download('participantes_'.now()->format('Ymd_Hi').'.pdf'),
            $request
        );
    }

    /** XLSX da listagem selecionada (mesmas colunas do PDF; movimentado/notas numéricos). */
    public function exportarXlsx(Request $request, \App\Services\Participantes\ParticipanteListagemBuilder $builder)
    {
        if (! Auth::user()) {
            return redirect('/login');
        }

        if (! \App\Support\Reports\XlsxReport::disponivel()) {
            abort(503, 'Exportação XLSX indisponível.');
        }

        $dados = $this->listagemSelecionada($request, $builder);

        if ($dados === null) {
            return $this->listagemVaziaRedirect();
        }

        return $this->comTokenDownload(
            (new \App\Services\Participantes\Export\ParticipanteListagemXlsxBuilder)
                ->download($dados, 'participantes_'.now()->format('Ymd_Hi').'.xlsx'),
            $request
        );
    }

    /** CSV da listagem selecionada (padrão canônico CsvExport: BOM + ";"). */
    public function exportarCsv(Request $request, \App\Services\Participantes\ParticipanteListagemBuilder $builder)
    {
        if (! Auth::user()) {
            return redirect('/login');
        }

        $dados = $this->listagemSelecionada($request, $builder);

        if ($dados === null) {
            return $this->listagemVaziaRedirect();
        }

        $limpa = fn ($v) => ($v === null || $v === '-') ? '' : $v;

        $colunas = ['Participante', 'Documento', 'UF', 'Situação', 'Regime', 'Regularidade', 'Últ. consulta'];
        $linhas = array_map(fn (array $p) => [
            $p['nome'],
            $p['documento'],
            $limpa($p['uf']),
            $limpa($p['situacao']),
            $limpa($p['regime']),
            $p['regularidade'],
            $limpa($p['ultima_consulta']),
        ], $dados['participantes']);

        return $this->comTokenDownload(
            \App\Support\CsvExport::download('participantes_'.now()->format('Ymd_Hi').'.csv', $colunas, $linhas),
            $request
        );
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
    /**
     * Normaliza a URL de retorno para evitar open redirects e manter apenas rotas internas do app.
     */
    private function resolveReturnToUrl(Request $request, string $candidate): string
    {
        $fallback = '/app/dashboard';
        $candidate = trim($candidate);

        if ($candidate === '' || preg_match('/[\r\n]/', $candidate)) {
            return $fallback;
        }

        $parsed = parse_url($candidate);

        if ($parsed === false) {
            return $fallback;
        }

        $scheme = $parsed['scheme'] ?? null;
        $host = $parsed['host'] ?? null;
        $path = $parsed['path'] ?? '';
        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';
        $fragment = isset($parsed['fragment']) ? '#'.$parsed['fragment'] : '';

        if ($scheme !== null || $host !== null) {
            if ($host !== $request->getHost()) {
                return $fallback;
            }

            if ($scheme !== null && $scheme !== $request->getScheme()) {
                return $fallback;
            }
        }

        if (! is_string($path) || ! str_starts_with($path, '/app/')) {
            return $fallback;
        }

        return $path.$query.$fragment;
    }
}
