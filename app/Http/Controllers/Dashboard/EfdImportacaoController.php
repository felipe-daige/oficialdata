<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessarEfdImportacaoJob;
use App\Models\Cliente;
use App\Models\EfdImportacao;
use App\Models\EfdNota;
use App\Models\Participante;
use App\Models\XmlImportacao;
use App\Services\EfdProgressoBuilder;
use App\Services\Entitlements\EntitlementService;
use App\Services\Importacao\HistoricoImportacaoPresenter;
use App\Services\SaldoService;
use App\Services\SpedDetectorService;
use App\Support\Documento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EfdImportacaoController extends Controller
{
    use RespondeAjax;

    private const AUTH_VIEW_PREFIX = 'autenticado.monitoramento.';

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    public function __construct(
        protected SaldoService $saldoService,
        protected SpedDetectorService $spedDetector,
        protected \App\Services\Efd\EfdImportacaoDuplicidadeService $duplicidade,
        protected \App\Services\Efd\ExcluirImportacaoService $excluir,
        protected HistoricoImportacaoPresenter $historicoImportacaoPresenter,
        protected \App\Services\Efd\ConsolidadoFiscalService $consolidadoFiscal = new \App\Services\Efd\ConsolidadoFiscalService,
        protected EntitlementService $entitlements = new EntitlementService,
        protected \App\Services\Efd\EfdPlanilhaExportService $planilhaExport = new \App\Services\Efd\EfdPlanilhaExportService,
    ) {}

    /**
     * Lista relatórios RAF para importação de participantes.
     */
    public function index(Request $request)
    {
        $efdView = self::AUTH_VIEW_PREFIX.'efd';

        if (! view()->exists($efdView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $importacoes = EfdImportacao::where('user_id', $userId)
            ->with('cliente')
            ->orderBy('created_at', 'desc')
            ->paginate(5)
            ->withQueryString();

        $data = [
            'credits' => $this->saldoService->getBalance($user),
            'importacoes' => $importacoes,
            'totalParticipantes' => Participante::where('user_id', $userId)->count(),
            'totalNotas' => EfdNota::where('user_id', $userId)->count(),
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($efdView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $efdView,
        ], $data));
    }

    /**
     * Detalhes de uma importação EFD específica.
     */
    public function show(Request $request, $id)
    {
        $view = 'autenticado.importacao.efd-detalhes';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $importacao = EfdImportacao::where('id', $id)
            ->where('user_id', $userId)
            ->with(['cliente', 'apuracaoContribuicao', 'apuracaoIcms', 'retencoesFonte'])
            ->firstOrFail();

        // Pagination limits
        $allowedPerPages = [10, 25, 50, 100];
        $perPageParticipantes = in_array((int) $request->input('per_page_participantes'), $allowedPerPages) ? (int) $request->input('per_page_participantes') : 10;
        $perPageCatalogo = in_array((int) $request->input('per_page_catalogo'), $allowedPerPages) ? (int) $request->input('per_page_catalogo') : 10;

        // Dual-path: participante_ids (n8n v2) ou importacao_efd_id (legado)
        $notaCountSubquery = EfdNota::selectRaw('count(*)')
            ->whereColumn('participante_id', 'participantes.id')
            ->where('importacao_id', $importacao->id);

        if (! empty($importacao->participante_ids)) {
            $participantes = Participante::whereIn('id', $importacao->participante_ids)
                ->where('user_id', $userId)
                ->orderByDesc($notaCountSubquery)
                ->orderBy('razao_social')
                ->paginate($perPageParticipantes, ['*'], 'page')
                ->withQueryString();
        } else {
            $participantes = Participante::where('importacao_efd_id', $id)
                ->where('user_id', $userId)
                ->orderByDesc($notaCountSubquery)
                ->orderBy('razao_social')
                ->paginate($perPageParticipantes, ['*'], 'page')
                ->withQueryString();
        }

        // Catálogo de itens (0200) — paginação separada para não conflitar com participantes
        $catalogoItens = $importacao->extrair_catalogo
            ? \App\Models\EfdCatalogoItem::where('importacao_id', $importacao->id)
                ->where('user_id', $userId)
                ->orderBy('cod_item')
                ->paginate($perPageCatalogo, ['*'], 'catalogo_page')
                ->withQueryString()
            : collect();

        $data = compact('importacao', 'participantes', 'catalogoItens');
        $data['resumoFinal'] = $importacao->resumo_final;
        $data['apuracaoContribuicao'] = $importacao->apuracaoContribuicao;
        $data['apuracaoIcms'] = $importacao->apuracaoIcms;
        $data['retencoesFonte'] = $importacao->retencoesFonte ?? collect();
        // Consolidado fiscal agregado do mês (C190/D190) — resumo tributário por
        // CFOP/CST/alíquota, útil no varejo (NFC-e) onde não há detalhe por item.
        $data['consolidadoFiscal'] = $this->consolidadoFiscal
            ->porImportacao($importacao->id, $userId);

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Exporta tudo que foi extraído da importação como ZIP de CSVs (planilha).
     */
    public function exportar(Request $request, $id)
    {
        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $userId = (int) Auth::id();

        $importacao = EfdImportacao::where('id', $id)
            ->where('user_id', $userId)
            ->firstOrFail();

        $dataset = (string) $request->query('dataset', '');

        // CSV único de um dataset específico (whitelist server-side — nunca confiar no frontend).
        if ($dataset !== '' && $dataset !== 'tudo') {
            abort_unless(array_key_exists($dataset, \App\Services\Efd\EfdPlanilhaExportService::DATASETS), 404);

            $csv = $this->planilhaExport->csvDataset($importacao, $userId, $dataset);
            $nome = $this->planilhaExport->nomeCsv($importacao, $dataset);

            return \App\Support\CsvExport::stream($nome, $csv);
        }

        // Tudo: ZIP de CSVs.
        $zipPath = $this->planilhaExport->zipPath($importacao, $userId);
        $nome = $this->planilhaExport->nomeZip($importacao);

        return response()->streamDownload(function () use ($zipPath) {
            readfile($zipPath);
            @unlink($zipPath);
        }, $nome, ['Content-Type' => 'application/zip']);
    }

    /**
     * Retorna notas EFD por array de IDs (usado para expansão inline na tabela de participantes).
     *
     * GET /app/efd/notas?ids[]=1&ids[]=2&...
     */
    public function notasPorIds(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'ids' => 'required|array|max:500',
            'ids.*' => 'integer',
        ]);

        $userImportacaoIds = \App\Models\EfdImportacao::where('user_id', Auth::id())
            ->pluck('id');

        $notas = \App\Models\EfdNota::whereIn('id', $validated['ids'])
            ->whereIn('importacao_id', $userImportacaoIds)
            ->select(['id', 'numero', 'serie', 'modelo', 'data_emissao', 'tipo_operacao', 'valor_total', 'chave_acesso', 'participante_id'])
            ->get();

        return response()->json($notas);
    }

    /**
     * Retorna todas as notas EFD de um participante em uma importação específica.
     *
     * GET /app/importacao/efd/notas-participante?participante_id=X&importacao_id=Y
     */
    public function notasPorParticipante(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $validated = $request->validate([
            'participante_id' => 'required|integer',
            'importacao_id' => 'required|integer',
        ]);

        $importacao = \App\Models\EfdImportacao::where('id', $validated['importacao_id'])
            ->where('user_id', Auth::id())
            ->firstOrFail();

        $notas = \App\Models\EfdNota::where('participante_id', $validated['participante_id'])
            ->where('importacao_id', $importacao->id)
            ->select(['id', 'numero', 'serie', 'modelo', 'data_emissao', 'tipo_operacao', 'valor_total', 'chave_acesso', 'participante_id'])
            ->orderBy('data_emissao')
            ->get();

        return response()->json($notas);
    }

    /**
     * Histórico unificado de importações (EFD + XML).
     */
    public function historico(Request $request)
    {
        $view = 'autenticado.importacao.historico';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();
        $userId = (int) $user->id;

        $filtros = $request->validate([
            'busca' => 'nullable|string|max:100',
            'tipo' => 'nullable|in:efd,xml',
            'competencia' => 'nullable|date_format:Y-m',
        ]);
        $filtrar = function ($query, bool $efd) use ($filtros) {
            if ($busca = trim($filtros['busca'] ?? '')) {
                $query->where(function ($q) use ($busca, $efd) {
                    \App\Services\Consultas\BuscaHistorico::campos($q, $efd ? ['filename', 'cnpj'] : ['filename'], $busca);
                    $cliente = fn ($alvo) => \App\Services\Consultas\BuscaHistorico::campos($alvo, ['nome', 'razao_social', 'nome_fantasia', 'documento'], $busca);
                    $q->orWhereHas('cliente', $cliente);
                    if (! $efd) {
                        $q->orWhereHas('notas.cliente', $cliente);
                    }
                });
            }
            if (! empty($filtros['competencia'])) {
                $inicio = \Carbon\Carbon::createFromFormat('!Y-m', $filtros['competencia']);
                $fim = $inicio->copy()->addMonth();
                if ($efd) {
                    $query->where('periodo_inicio', '<', $fim)->where('periodo_fim', '>=', $inicio);
                } else {
                    $query->whereHas('notas', fn ($nota) => $nota->where('data_emissao', '>=', $inicio)->where('data_emissao', '<', $fim));
                }
            }
            if (! empty($filtros['tipo']) && $filtros['tipo'] !== ($efd ? 'efd' : 'xml')) {
                $query->whereRaw('1 = 0');
            }
        };

        $efdImportacoes = EfdImportacao::where('user_id', $userId)
            ->tap(fn ($query) => $filtrar($query, true))
            ->with('cliente')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (EfdImportacao $importacao) {
                return array_merge($importacao->toArray(), [
                    '_tipo' => 'efd',
                    'volume_label' => $importacao->total_processados.' participante(s)',
                ]);
            });

        $xmlRows = XmlImportacao::where('user_id', $userId)
            ->tap(fn ($query) => $filtrar($query, false))
            ->with('cliente')
            ->orderBy('created_at', 'desc')
            ->get();

        $nullClienteIds = $xmlRows->filter(fn ($i) => $i->cliente_id === null)->pluck('id');
        $countMap = \App\Models\XmlNota::whereIn('importacao_xml_id', $nullClienteIds)
            ->whereNotNull('cliente_id')
            ->groupBy('importacao_xml_id')
            ->selectRaw('importacao_xml_id, COUNT(DISTINCT cliente_id) as cnt')
            ->pluck('cnt', 'importacao_xml_id');

        $xmlImportacoes = $xmlRows->map(function (XmlImportacao $importacao) use ($countMap) {
            $totalXmls = (int) ($importacao->total_xmls ?? 0);

            return array_merge($importacao->toArray(), [
                '_tipo' => 'xml',
                'volume_label' => $totalXmls.' XML'.($totalXmls !== 1 ? 's' : ''),
                'clientes_resolvidos' => $importacao->cliente_id ? 1 : (int) ($countMap[$importacao->id] ?? 0),
            ]);
        });

        // Ordem: XML primeiro, depois EFD PIS/COFINS, depois EFD ICMS/IPI.
        // Dentro de cada grupo, do mais recente para o mais antigo.
        $grupo = function (array $imp): int {
            if (($imp['_tipo'] ?? '') === 'xml') {
                return 0;
            }

            return ($imp['tipo_efd'] ?? '') === 'EFD PIS/COFINS' ? 1 : 2;
        };

        $importacoes = $efdImportacoes->concat($xmlImportacoes)
            ->sort(function (array $a, array $b) use ($grupo) {
                $ga = $grupo($a);
                $gb = $grupo($b);

                if ($ga !== $gb) {
                    return $ga <=> $gb;
                }

                return strtotime($b['created_at'] ?? '') <=> strtotime($a['created_at'] ?? '');
            })
            ->values()
            ->map(fn (array $importacao) => array_merge($importacao, [
                '_preview' => $this->historicoImportacaoPresenter->paraImportacao($importacao),
            ]));

        $data = ['importacoes' => $importacoes, 'filtros' => $filtros];

        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
    }

    /**
     * Recebe arquivo .txt e envia para n8n processar.
     * Laravel não valida/extrai CNPJs - apenas repassa o arquivo em base64.
     */
    public function upload(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $request->validate([
            'arquivo' => 'required|file|max:10240', // Máximo 10MB
            'tipo_efd' => 'required|in:EFD ICMS/IPI,EFD PIS/COFINS',
            'cliente_id' => 'nullable|integer',
            'tab_id' => 'nullable|string|max:36',
            'substituir' => 'nullable|boolean',
        ]);

        $user = Auth::user();
        $arquivo = $request->file('arquivo');
        $tipoEfd = $request->tipo_efd;

        $conteudoArquivo = file_get_contents($arquivo->path());
        $arquivoHash = hash('sha256', $conteudoArquivo);
        $cabecalho = $this->spedDetector->extrairCabecalho($conteudoArquivo);

        if (! $cabecalho['valido']) {
            return response()->json([
                'success' => false,
                'error' => 'Arquivo invalido: nao parece ser um SPED. '.implode(' ', $cabecalho['erros']),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($cabecalho['tipo'] !== null && $cabecalho['tipo'] !== $tipoEfd) {
            Log::info('tipo_efd corrigido pelo detector', [
                'user_id' => $user->id,
                'escolhido' => $tipoEfd,
                'detectado' => $cabecalho['tipo'],
                'arquivo' => $arquivo->getClientOriginalName(),
            ]);
            $tipoEfd = $cabecalho['tipo'];
        }

        // Validar que o cliente pertence ao usuário (se fornecido)
        $clienteId = $request->input('cliente_id');
        if ($clienteId) {
            $cliente = Cliente::where('id', $clienteId)
                ->where('user_id', $user->id)
                ->first();
            if (! $cliente) {
                return response()->json([
                    'success' => false,
                    'error' => 'Cliente não encontrado ou não pertence ao usuário.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // CNPJ do arquivo × documento do cliente (só bloqueia com contradição real).
        if (isset($cliente) && $cliente && $cabecalho['cnpj']) {
            $cnpjCliente = Documento::normalizar((string) $cliente->documento);
            if ($cnpjCliente !== '' && $cnpjCliente !== $cabecalho['cnpj']) {
                return response()->json([
                    'success' => false,
                    'error' => "Este arquivo é da empresa {$cabecalho['cnpj']}, mas o cliente selecionado tem documento {$cnpjCliente}.",
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Guard de duplicidade: impede reimportar o mesmo documento por engano.
        $conflito = $this->duplicidade->verificar(
            $user->id,
            $clienteId,
            $tipoEfd,
            $cabecalho['periodo_inicio'],
            $cabecalho['periodo_fim'],
            $arquivoHash,
        );

        $substituir = $request->boolean('substituir');

        if ($conflito['caso'] !== null && ! $substituir) {
            $imp = $conflito['importacao'];

            return response()->json([
                'success' => false,
                'caso' => $conflito['caso'],
                'retificadora' => (bool) $cabecalho['retificadora'],
                'importacao' => [
                    'id' => $imp->id,
                    'tipo_efd' => $imp->tipo_efd,
                    'periodo_inicio' => optional($imp->periodo_inicio)->format('Y-m-d'),
                    'periodo_fim' => optional($imp->periodo_fim)->format('Y-m-d'),
                    'criada_em' => optional($imp->created_at)->format('d/m/Y H:i'),
                ],
                'error' => $conflito['caso'] === 'identico'
                    ? 'Este arquivo já foi importado.'
                    : 'Já existe uma importação deste período.',
            ], Response::HTTP_CONFLICT);
        }

        // Substituir: apaga a importação anterior (resolvida server-side, nunca por ID do front).
        // O FK cascadeOnDelete limpa notas/itens/apuração/retenções da importação removida.
        if ($substituir && $conflito['caso'] !== null) {
            $conflito['importacao']->delete();
        }

        // O SPED bruto fica preservado (arquivo_base64) e conta na quota de
        // armazenamento do plano — quota cheia bloqueia importação nova.
        try {
            app(\App\Services\Arquivos\ArquivoUsuarioService::class)
                ->garantirEspaco($user, strlen($conteudoArquivo));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'error' => collect($e->errors())->flatten()->first(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // EFD sem cliente vinculado: o CNPJ do arquivo É a empresa-sujeito. Resolvido
        // APÓS o dedup (que escopa pelo cliente_id do request) pra não mudar o contrato
        // de duplicidade. Vincula ao cliente existente ou registra um novo (cap-checked)
        // — modelo "acesso = CNPJs distintos": CNPJ novo = +1 cliente. Nunca confia no front.
        if (! $clienteId && $cabecalho['cnpj']) {
            $existente = Cliente::where('user_id', $user->id)
                ->where('documento', $cabecalho['cnpj'])
                ->first();

            // Identificação que o registro 0000 do SPED traz (o front nunca fornece). IE e
            // inscrição municipal só existem no 0000 fiscal; contribuições traz o resto.
            // Endereço/CNAE/regime/situação NÃO vêm do SPED — são de consulta CNPJ (produto
            // à parte), fonte mais forte que não deve ser sobrescrita por este backfill.
            $identidadeSped = array_filter([
                'razao_social' => $cabecalho['razao_social'],
                'uf' => $cabecalho['uf'],
                'inscricao_estadual' => $cabecalho['inscricao_estadual'],
                'codigo_municipal' => $cabecalho['codigo_municipal'],
                'inscricao_municipal' => $cabecalho['inscricao_municipal'],
                'suframa' => $cabecalho['suframa'],
            ], fn ($v) => $v !== null && $v !== '');

            if ($existente) {
                $clienteId = $existente->id;
                // Backfill defensivo: cliente auto-criado por upload anterior pode estar só
                // com o documento. Preenche APENAS as colunas ainda vazias — nunca sobrescreve
                // dado existente (consulta CNPJ vence o NOME digitado no SPED).
                $preencher = [];
                foreach ($identidadeSped as $col => $val) {
                    if (blank($existente->{$col})) {
                        $preencher[$col] = $val;
                    }
                }
                if ($preencher !== []) {
                    Cliente::whereKey($existente->id)->update($preencher);
                }
            } elseif (! $this->entitlements->podeAdicionarCliente($user)) {
                $limite = $this->entitlements->limiteClientes($user);

                return response()->json([
                    'success' => false,
                    'error' => "Seu plano permite até {$limite} cliente(s) além da sua empresa. Este SPED é de um CNPJ ainda não cadastrado — faça upgrade para importá-lo.",
                ], Response::HTTP_FORBIDDEN);
            } else {
                // Empresa-sujeito nova: nasce identificada com tudo que o 0000 do SPED trouxe.
                $clienteId = Cliente::create([
                    'user_id' => $user->id,
                    'tipo_pessoa' => 'PJ',
                    'documento' => $cabecalho['cnpj'],
                    'is_empresa_propria' => false,
                    'ativo' => true,
                    ...$identidadeSped,
                ])->id;
            }
        }

        // Cria a importação; o SPED bruto vai em arquivo_base64 (base64) — o motor lê dali.
        $importacao = EfdImportacao::create([
            'user_id' => $user->id,
            'cliente_id' => $clienteId,
            'tipo_efd' => $tipoEfd,
            'cnpj' => $cabecalho['cnpj'],
            'periodo_inicio' => $cabecalho['periodo_inicio'],
            'periodo_fim' => $cabecalho['periodo_fim'],
            'arquivo_hash' => $arquivoHash,
            'arquivo_base64' => EfdImportacao::encodeConteudoSped($conteudoArquivo),
            'filename' => $arquivo->getClientOriginalName(),
            'status' => 'processando',
            'iniciado_em' => now(),
        ]);

        // Motor de extração 100% Laravel (fila database, worker existente). O pré-voo acima
        // (validação/detector/dedup/quota/cliente/create) fica intacto; o Job lê o
        // arquivo_base64 já persistido, parseia e persiste em processo.
        ProcessarEfdImportacaoJob::dispatch($importacao->id, $request->input('tab_id'));

        return response()->json([
            'success' => true,
            'importacao_id' => $importacao->id,
        ]);
    }

    /**
     * SSE para acompanhar progresso da importação.
     * Lê dados do cache (enviados pelo n8n via API) - não consulta banco.
     */
    public function streamImportacao($id)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return response()->stream(function () use ($id) {
            $cacheKey = "importacao_progresso_{$id}";
            $tentativas = 0;
            $maxTentativas = 300; // 5 minutos (300 segundos)

            while ($tentativas < $maxTentativas) {
                // Lê dados do cache (n8n envia via API)
                $dados = Cache::get($cacheKey);

                if (! $dados) {
                    // Ainda não começou ou não existe
                    echo 'data: '.json_encode(['status' => 'aguardando'])."\n\n";
                } else {
                    echo 'data: '.json_encode($dados)."\n\n";

                    if (in_array($dados['status'] ?? '', ['concluido', 'erro'])) {
                        Cache::forget($cacheKey); // Limpa cache
                        break;
                    }
                }

                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();

                sleep(1);
                $tentativas++;
            }

            // Se chegou no limite, encerra
            if ($tentativas >= $maxTentativas) {
                echo 'data: '.json_encode(['status' => 'timeout', 'error' => 'Tempo limite atingido'])."\n\n";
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
     * SSE para acompanhar progresso de processamento SPED em tempo real.
     * Lê dados do cache (enviados pelo n8n via API) isolados por user_id + tab_id.
     *
     * GET /app/importacao/efd/progresso/stream?tab_id=xxx
     *
     * Este endpoint é usado pelo frontend para acompanhar o progresso da
     * identificação de participantes em arquivos SPED. O n8n envia atualizações
     * de progresso para /api/importacao/efd/importacao-txt/progresso com
     * user_id, tab_id, progresso (0-100), mensagem e status.
     */
    public function streamProgresso(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $userId = (int) auth()->id();
        $importacaoId = (int) $request->query('importacao_id');

        if ($importacaoId <= 0) {
            return response()->json([
                'success' => false,
                'error' => 'importacao_id obrigatório.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $importacao = EfdImportacao::where('id', $importacaoId)
            ->where('user_id', $userId)
            ->first();

        if (! $importacao) {
            return response()->json([
                'success' => false,
                'error' => 'Importação não encontrada.',
            ], Response::HTTP_NOT_FOUND);
        }

        Log::info('SSE streamProgresso iniciado', [
            'user_id' => $userId,
            'importacao_id' => $importacaoId,
        ]);

        return response()->stream(function () use ($importacaoId, $userId) {
            $builder = app(EfdProgressoBuilder::class);
            $tentativas = 0;
            $maxTentativas = 900; // 30 min (900 × 2s)
            $lastDataHash = null;

            echo ": SSE connection established (user:{$userId}, importacao:{$importacaoId})\n";
            echo "retry: 3000\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();

            while ($tentativas < $maxTentativas) {
                try {
                    $imp = EfdImportacao::find($importacaoId);
                    if (! $imp) {
                        echo 'data: '.json_encode([
                            'status' => 'erro',
                            'progresso' => 0,
                            'mensagem' => 'Importação removida.',
                        ])."\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                        break;
                    }

                    $payload = $builder->build($imp);
                    $hash = md5(json_encode(array_diff_key($payload, ['mensagem' => true])));

                    if ($hash !== $lastDataHash) {
                        $lastDataHash = $hash;
                        echo 'data: '.json_encode($payload)."\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }

                    if (in_array($payload['status'], ['concluido', 'erro'], true)) {
                        Log::info('SSE streamProgresso: status final', [
                            'user_id' => $userId,
                            'importacao_id' => $importacaoId,
                            'status' => $payload['status'],
                        ]);
                        break;
                    }

                    if (connection_aborted()) {
                        Log::info('SSE streamProgresso: conexão abortada pelo cliente', [
                            'user_id' => $userId,
                            'importacao_id' => $importacaoId,
                        ]);
                        break;
                    }

                    sleep(2);
                    $tentativas++;

                    if ($tentativas % 4 === 0) {
                        echo ": ping\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }
                } catch (\Exception $e) {
                    Log::error('SSE streamProgresso: erro no loop', [
                        'user_id' => $userId,
                        'importacao_id' => $importacaoId,
                        'error' => $e->getMessage(),
                    ]);
                    sleep(2);
                    $tentativas++;
                    if (connection_aborted()) {
                        break;
                    }
                }
            }

            // Se chegou no limite, encerrar
            if ($tentativas >= $maxTentativas) {
                echo 'data: '.json_encode([
                    'status' => 'timeout',
                    'progresso' => 0,
                    'mensagem' => 'Tempo limite atingido. Tente novamente.',
                ])."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
                Log::warning('SSE streamProgresso: timeout', [
                    'user_id' => $userId,
                    'importacao_id' => $importacaoId,
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * Exibe o detalhe de uma nota EFD.
     *
     * GET /app/importacao/efd/nota/{id}
     */
    public function notaDetalhes(Request $request, int $id)
    {
        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $nota = EfdNota::with(['participante', 'itens'])
            ->whereHas('importacao', fn ($q) => $q->where('user_id', Auth::id()))
            ->findOrFail($id);

        $view = 'autenticado.importacao.efd-nota';

        if ($this->isAjaxRequest($request)) {
            return response(view($view, compact('nota'))->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], compact('nota')));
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
    public function previewExclusao(Request $request, $id): JsonResponse
    {
        $imp = $this->importacaoDoDono($id);

        return response()->json($this->excluir->preview($imp));
    }

    public function destroy(Request $request, $id): JsonResponse
    {
        $imp = $this->importacaoDoDono($id);

        if (in_array($imp->status, ['processando', 'pendente'], true)) {
            return response()->json([
                'success' => false,
                'error' => 'Importação em processamento não pode ser excluída. Aguarde a conclusão.',
            ], 409);
        }

        $excluirParticipantes = $request->boolean('excluir_participantes');
        $resultado = $this->excluir->execute($imp, $excluirParticipantes);

        Log::info('Importação EFD excluída', [
            'user_id' => (int) Auth::id(),
            'importacao_id' => (int) $id,
            'excluir_participantes' => $excluirParticipantes,
            'resultado' => $resultado,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Importação excluída com sucesso.',
            'resultado' => $resultado,
        ]);
    }

    /**
     * Carrega a importação garantindo posse pelo usuário autenticado (404 caso contrário).
     */
    private function importacaoDoDono($id): EfdImportacao
    {
        return EfdImportacao::where('id', $id)
            ->where('user_id', (int) Auth::id())
            ->firstOrFail();
    }
}
