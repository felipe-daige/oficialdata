<?php

namespace App\Http\Controllers\Dashboard;

use App\Actions\Consultas\AtualizarNomeAlvoPf;
use App\Actions\Consultas\CorrigirDocumentoAlvoPf;
use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\EfdNota;
use App\Models\Investigacao;
use App\Models\MonitoramentoAssinatura;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\ParticipanteGrupo;
use App\Models\ParticipanteScore;
use App\Models\SaldoTransacao;
use App\Models\XmlNota;
use App\Services\Clientes\MovimentoClienteUnificadoQuery;
use App\Services\ConsultaReportService;
use App\Services\Consultas\DesfechoLoteResolver;
use App\Services\Consultas\DocumentosNomeados;
use App\Services\Consultas\HistoricoConsultaPresenter;
use App\Services\ParecerFiscalService;
use App\Services\PricingCatalogService;
use App\Services\RiskScoreService;
use App\Services\SaldoService;
use App\Support\BuscaAlvos;
use App\Support\CertidaoBadge;
use App\Support\CndFederal;
use App\Support\Cnpj;
use App\Support\Cpf;
use App\Support\DataBr;
use App\Support\Dinheiro;
use App\Support\Documento;
use App\Support\PapelParticipante;
use App\Support\Reports\RelatorioPresetRegistry;
use App\Support\Reports\SenhaPdf;
use App\Support\VinculoParticipante;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ConsultaController extends Controller
{
    use RespondeAjax;

    private const AUTH_LAYOUT_VIEW = 'autenticado.layouts.app';

    /**
     * Teto de fontes numa consulta (e num plano salvo). Só barra payload absurdo; o catálogo
     * filtra o resto. Era 40 até 14/11/2026, quando o kit da varredura judicial passou de 40
     * fontes no CNPJ (AP, MA e RO pelo PJe). A tela lê o mesmo número (`data-max-fontes`) para
     * avisar antes de enviar.
     */
    public const MAX_FONTES_POR_CONSULTA = 80;

    /**
     * Colunas varridas pela busca do seletor de alvos. Município entra de propósito: quem
     * procura "posto campinas" está descrevendo o alvo, não citando a razão social inteira.
     *
     * @var array<int,string>
     */
    private const COLUNAS_BUSCA_PARTICIPANTE = ['razao_social', 'nome_fantasia', 'municipio'];

    /** @var array<int,string> */
    private const COLUNAS_BUSCA_CLIENTE = ['razao_social', 'nome', 'nome_fantasia', 'municipio'];

    /**
     * Identificador de imóvel (CAR, CIB, NIRF, SNCR, matrícula): alfanumérico com os separadores que
     * fazem parte da grafia oficial. A máscara da tela já entrega assim — mas o POST é chamável sem
     * passar pela tela, e caractere fora disso chega ao provedor e volta `606`/`607` **FATURADO**.
     * Validar aqui é o que impede o cliente de pagar por um erro de digitação.
     */
    private const REGEX_CODIGO_IMOVEL = 'regex:/^[A-Za-z0-9.\-\/]+$/';

    /**
     * Nome de município: letras (com acento), espaço, hífen e apóstrofo — "Santa Bárbara d'Oeste"
     * e "Mogi-Guaçu" são grafias reais. Dígito num nome de cidade é sempre erro de digitação, e
     * chega à origem como município inexistente.
     */
    private const REGEX_MUNICIPIO = 'regex:/^[\p{L}\s\'\-]+$/u';

    /**
     * Identificador da parcela SIGEF. NÃO é só UUID: o `identificador` do dossiê de bens cai no
     * `PatrimonioService::hashItem()` quando a origem não devolve código, e ele rende
     * `ref:<16 hex>` — 20 caracteres, com dois-pontos. Exigir 36 hex exatos fazia esse valor,
     * que o próprio produto gera e o deep-link de `/app/bens` carrega, derrubar o POST INTEIRO
     * num 422 sobre um campo que o usuário não digita e não sabe corrigir.
     *
     * A grafia de `codigo_imovel`/`numero_parcela` também não foi confirmada em smoke, então o
     * corte é por CHARSET seguro (nada de espaço, barra ou aspas chegando à origem), não por
     * comprimento fixo. Quem recusa de fato é a fonte, com `aplicavelPara()`.
     */
    private const REGEX_PARCELA_CODIGO = 'regex:/^[A-Za-z0-9:_-]+$/';

    /**
     * Placa antiga (`AAA9999`) ou Mercosul (`AAA9A99`), com ou sem hífen — quem canoniza é
     * `ComandoSkynet::Placa->normalizar()`, na fonte. Aqui só barra o que não é placa: argumento
     * malformado não devolve erro no bot, devolve "não encontrado" DEPOIS de gastar a consulta.
     */
    private const REGEX_PLACA = 'regex:/^[A-Za-z]{3}-?[0-9][0-9A-Za-z][0-9]{2}$/';

    /**
     * Nome PESQUISADO na busca inversa (`busca_cpf_por_nome`), não o nome do titular do alvo.
     *
     * 🔴 Letras Unicode, espaço, apóstrofo, hífen e ponto — e nada além. Dígito num nome é erro de
     * digitação (ou CPF colado no campo errado), e o bot não devolve erro para argumento
     * malformado: devolve "não encontrado" DEPOIS de consumir a consulta do plano. Quem exige o
     * nome COMPLETO (duas palavras) é `ComandoSkynet::Nome->normalizar()`, na fonte — aqui só se
     * barra o que nem nome é.
     */
    private const REGEX_NOME_BUSCA = 'regex:/^[\p{L}\s\'\-\.]+$/u';

    /**
     * Telefone PESQUISADO na busca reversa (`titular_telefone`).
     *
     * 10 ou 11 dígitos (fixo ou celular), aceitando o `55` do país colado na frente — 12 com fixo,
     * 13 com celular. Quem tira o prefixo e entrega DDD + número tudo junto, que é o formato que o
     * bot aceita, é `ComandoSkynet::Telefone->normalizar()`. Aqui só se barra o que nem telefone é.
     */
    private const REGEX_TELEFONE_BUSCA = 'regex:/^(?:55)?\d{10,11}$/';

    public function __construct(
        protected SaldoService $saldoService,
        protected ConsultaReportService $reportService,
        protected PricingCatalogService $pricingCatalogService,
        protected \App\Services\Entitlements\EntitlementService $entitlements,
        protected RiskScoreService $riskScore,
        protected HistoricoConsultaPresenter $historicoConsultaPresenter,
        protected DesfechoLoteResolver $desfechoLote,
        protected AtualizarNomeAlvoPf $atualizarNomeAlvoPf,
        protected CorrigirDocumentoAlvoPf $corrigirDocumentoAlvoPf,
    ) {}

    private function getViewPrefix(): string
    {
        return 'autenticado.consulta.';
    }

    /**
     * Retorna lista de participantes com filtros (AJAX).
     */
    public function getParticipantes(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'grupo_id' => 'nullable|integer|exists:participantes_grupos,id',
            'cliente_id' => 'nullable|integer|exists:clientes,id',
            'origem_tipo' => 'nullable|string|in:NFE,NFSE,CTE,SPED_EFD_FISCAL,SPED_EFD_CONTRIB,MANUAL,INVESTIGACAO',
            'tipo_documento' => 'nullable|string|in:PF,PJ',
            'permitir_cpf' => 'nullable|boolean',
            'situacao_cadastral' => 'nullable|string|max:50',
            // Filtro de listagem: UF real evita busca silenciosamente vazia por sigla digitada errada.
            'uf' => ['nullable', 'string', \App\Support\Uf::regra()],
            'busca' => 'nullable|string|max:100',
            'relacao' => 'nullable|string|in:fornecedor,cliente,ambos,sem_movimentacao',
            'papel' => 'nullable|string|'.PapelParticipante::regraValidacao(),
            'valor_op' => 'nullable|string|in:min,max',
            'valor' => 'nullable|numeric|min:0',
            'qtd_op' => 'nullable|string|in:min,max',
            'qtd' => 'nullable|integer|min:0',
            'status_consulta' => 'nullable|string|in:nunca,desatualizada,recente',
            'regularidade' => 'nullable|string|in:regular,irregular,indeterminada,nao_consultado',
            'monitorado' => 'nullable|string|in:sim,nao',
            'ordenar' => 'nullable|string|in:razao,ultima_consulta,valor,qtd',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:10|max:100',
        ]);

        $perPage = $validated['per_page'] ?? 50;

        $query = Participante::where('user_id', $user->id)
            ->excludingEmpresaPropria()
            ->with([
                'grupos:id,nome,cor',
                // `nome` junto: a empresa própria de conta PF nasce sem `razao_social`
                // (EnsureEmpresaPropriaExists), e sem ele o vínculo aparecia vazio na lista.
                'cliente:id,razao_social,nome,is_empresa_propria',
                'assinaturas' => fn ($q) => $q
                    ->whereIn('status', ['ativo', 'pausado'])
                    ->orderByRaw("CASE WHEN status = 'ativo' THEN 0 ELSE 1 END")
                    ->orderBy('updated_at', 'desc'),
            ]);

        // Filtro por grupo
        if (! empty($validated['grupo_id'])) {
            $query->whereHas('grupos', function ($q) use ($validated) {
                $q->where('participantes_grupos.id', $validated['grupo_id']);
            });
        }

        // Filtro por cliente
        if (! empty($validated['cliente_id'])) {
            $query->where('cliente_id', $validated['cliente_id']);
        }

        // Filtro por origem
        if (! empty($validated['origem_tipo'])) {
            $query->where('origem_tipo', $validated['origem_tipo']);
        }

        if (! empty($validated['tipo_documento'])) {
            $query->where('tipo_documento', strtoupper($validated['tipo_documento']));
        }

        if (! empty($validated['situacao_cadastral'])) {
            $query->where('situacao_cadastral', 'ILIKE', $validated['situacao_cadastral']);
        }

        if (! empty($validated['uf'])) {
            $query->where('uf', strtoupper($validated['uf']));
        }

        // Filtro por status da consulta — baseado em participantes.ultima_consulta_em.
        if (! empty($validated['status_consulta'])) {
            $corte = Carbon::now()->subDays(30);
            match ($validated['status_consulta']) {
                'nunca' => $query->whereNull('ultima_consulta_em'),
                'recente' => $query->where('ultima_consulta_em', '>=', $corte),
                'desatualizada' => $query->where('ultima_consulta_em', '<', $corte),
                default => null,
            };
        }

        // Filtro por monitoramento — assinatura ativa/pausada.
        if (! empty($validated['monitorado'])) {
            $temAssinatura = fn ($q) => $q->whereIn('status', ['ativo', 'pausado']);
            if ($validated['monitorado'] === 'sim') {
                $query->whereHas('assinaturas', $temAssinatura);
            } else {
                $query->whereDoesntHave('assinaturas', $temAssinatura);
            }
        }

        // Filtro por regularidade — última consulta classificada por CertidaoBadge.
        if (! empty($validated['regularidade'])) {
            $classes = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class)
                ->regularidadePorParticipante($user->id);

            if ($validated['regularidade'] === 'nao_consultado') {
                // whereNotIn [] vira "1=1" (todos) — correto: ninguém consultado.
                $query->whereNotIn('id', array_keys($classes));
            } else {
                // whereIn [] vira "0=1" (nenhum) — correto quando não há match.
                $query->whereIn('id', array_keys(array_filter(
                    $classes,
                    fn (string $c) => $c === $validated['regularidade']
                )));
            }
        }

        // Resumo de movimentação (papel/valor/qtd) — 1 query, serve relação, valor,
        // qtd e ordenação por valor/qtd. Só busca quando algum deles é usado.
        // Default 'valor': quem mais movimenta é quem mais importa consultar.
        $ordenar = $validated['ordenar'] ?? 'valor';
        $precisaResumo = ! empty($validated['relacao'])
            || (! empty($validated['valor_op']) && ($validated['valor'] ?? null) !== null)
            || (! empty($validated['qtd_op']) && ($validated['qtd'] ?? null) !== null)
            || in_array($ordenar, ['valor', 'qtd'], true);

        $resumo = $precisaResumo
            ? app(\App\Services\Consultas\ParticipanteFiscalResumoService::class)->resumoMovimentacao($user->id)
            : [];

        // Filtro por relação fiscal. Semântica inclusiva: "fornecedor" abrange quem
        // também é cliente ('ambos'); idem "cliente".
        if (! empty($validated['relacao'])) {
            if ($validated['relacao'] === 'sem_movimentacao') {
                $query->whereNotIn('id', array_keys($resumo));
            } else {
                $alvo = match ($validated['relacao']) {
                    'fornecedor' => ['fornecedor', 'ambos'],
                    'cliente' => ['cliente', 'ambos'],
                    default => ['ambos'],
                };
                $query->whereIn('id', array_keys(array_filter(
                    $resumo,
                    fn (array $r) => in_array($r['papel'], $alvo, true)
                )));
            }
        }

        // Papel declarado — coluna, O(1). Não confundir com `relacao`, que é derivada das notas.
        if (! empty($validated['papel'])) {
            $query->where('papel', $validated['papel']);
        }

        // Filtro por valor movimentado (R$). Só participantes COM movimentação.
        if (! empty($validated['valor_op']) && ($validated['valor'] ?? null) !== null) {
            $valor = (float) $validated['valor'];
            $op = $validated['valor_op'];
            $query->whereIn('id', array_keys(array_filter(
                $resumo,
                fn (array $r) => $op === 'min' ? $r['valor'] >= $valor : $r['valor'] <= $valor
            )));
        }

        // Filtro por quantidade de notas — mesma semântica do valor.
        if (! empty($validated['qtd_op']) && ($validated['qtd'] ?? null) !== null) {
            $qtd = (int) $validated['qtd'];
            $op = $validated['qtd_op'];
            $query->whereIn('id', array_keys(array_filter(
                $resumo,
                fn (array $r) => $op === 'min' ? $r['qtd'] >= $qtd : $r['qtd'] <= $qtd
            )));
        }

        // Filtro por busca (documento, razão social, nome fantasia, município). Fica DEPOIS dos
        // demais filtros porque, se a busca exata não achar ninguém dentro deles, refazemos a
        // consulta na versão aproximada — e para isso precisamos da query sem a busca em mãos.
        $busca = $validated['busca'] ?? null;
        $buscaAproximada = false;

        if (! empty($busca)) {
            $semBusca = clone $query;
            BuscaAlvos::aplicar($query, $busca, self::COLUNAS_BUSCA_PARTICIPANTE);

            if (BuscaAlvos::podeAproximar($busca) && ! (clone $query)->exists()) {
                $query = $semBusca;
                BuscaAlvos::aplicarAproximada($query, $busca, self::COLUNAS_BUSCA_PARTICIPANTE);
                $buscaAproximada = true;
            }
        }

        // Contagem CNPJ × CPF do filtro atual — mesma régua de is_cnpj/is_cpf
        // (dígitos do documento), que decide o pode_consultar da seleção.
        $documentos = (clone $query)->toBase()->selectRaw(
            'count(*) filter (where '.Documento::sqlEhCnpj('documento').') as cnpjs,
             count(*) filter (where '.Documento::sqlEhCpf('documento').') as cpfs'
        )->first();

        // Ordenação. Com busca digitada, a relevância do casamento vem PRIMEIRO: o padrão é
        // ordenar por valor movimentado, e assim quem digitava o nome exato de um fornecedor
        // pequeno via ele fora da primeira página — na prática, "não achou".
        if (! empty($busca) && $buscaAproximada) {
            BuscaAlvos::ordenarPorAproximacao($query, $busca, self::COLUNAS_BUSCA_PARTICIPANTE);
        } elseif (! empty($busca)) {
            BuscaAlvos::ordenarPorRelevancia($query, $busca, self::COLUNAS_BUSCA_PARTICIPANTE);
        }

        if ($ordenar === 'ultima_consulta') {
            $query->orderByRaw('ultima_consulta_em ASC NULLS FIRST')->orderBy('razao_social');
        } elseif (in_array($ordenar, ['valor', 'qtd'], true)) {
            // Ordena pela ordem dos ids do resumo (desc). Ids vêm só do banco
            // (chaves do resumo), sem input do usuário — sem risco de injeção.
            $ordenados = collect($resumo)
                ->sortByDesc(fn (array $r) => $r[$ordenar])
                ->keys()
                ->values();
            if ($ordenados->isNotEmpty()) {
                $idsCsv = $ordenados->implode(',');
                $query->orderByRaw("CASE WHEN id IN ({$idsCsv}) THEN 0 ELSE 1 END")
                    ->orderByRaw("array_position(ARRAY[{$idsCsv}]::bigint[], id)")
                    ->orderBy('razao_social');
            } else {
                $query->orderBy('razao_social');
            }
        } else {
            $query->orderBy('razao_social');
        }

        $participantes = $query->paginate($perPage);
        $agora = Carbon::now();
        $participanteIds = $participantes->getCollection()->pluck('id')->all();
        $ultimosResultados = ConsultaResultado::query()
            ->whereIn('participante_id', $participanteIds)
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->orderBy('consultado_em', 'desc')
            ->get()
            ->unique('participante_id')
            ->keyBy('participante_id');

        $fiscalResumos = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class)
            ->paraParticipantes($user->id, $participanteIds);

        // Score canônico (participante_scores) — mesma fonte do filtro "regularidade",
        // da ficha e dos alertas. dados_consultados é o MERGE das consultas (parcial
        // não apaga certidão anterior), diferente do último ConsultaResultado.
        $scoresPorParticipante = ParticipanteScore::query()
            ->whereIn('participante_id', $participanteIds)
            ->get()
            ->keyBy('participante_id');

        $permitirCpf = (bool) ($validated['permitir_cpf'] ?? false);

        return response()->json([
            'success' => true,
            'data' => $participantes->getCollection()->map(function ($participante) use ($ultimosResultados, $agora, $fiscalResumos, $scoresPorParticipante, $permitirCpf, $user) {
                $ultimoResultado = $ultimosResultados->get($participante->id);
                $score = $scoresPorParticipante->get($participante->id);
                $alerta = $this->buildParticipanteAlertData($score, $ultimoResultado, $agora);
                $cndFederal = $alerta['dados']['cnd_federal'] ?? [];
                $assinatura = $participante->assinaturas->first();
                $ultimaConsultaEm = $participante->ultima_consulta_em;

                $consultaStatusLabel = 'Nunca foi consultado';
                $consultaStatusHex = '#9ca3af';
                $consultaStatusMeta = 'Situação cadastral: não consultada';

                if ($ultimaConsultaEm) {
                    $diasSemConsulta = $ultimaConsultaEm->diffInDays($agora);

                    if ($diasSemConsulta > 30) {
                        $consultaStatusLabel = 'Consulta desatualizada';
                        $consultaStatusHex = '#b45309';
                    } else {
                        $consultaStatusLabel = 'Consultado recentemente';
                        $consultaStatusHex = '#047857';
                    }

                    $consultaStatusMeta = 'Última atualização em '.$ultimaConsultaEm->format('d/m/Y H:i');
                }

                $cndStatus = strtoupper((string) ($cndFederal['status'] ?? ''));
                $cndValidade = $cndFederal['data_validade'] ?? null;
                $cndStatusLabel = 'Não consultada';
                $cndStatusHex = '#9ca3af';
                $cndMeta = 'CND: não consultada';

                $cndAnalise = CndFederal::analisar($cndFederal);

                if ($cndAnalise['indeterminado']) {
                    $cndStatusLabel = $cndAnalise['label'];
                    $cndStatusHex = $cndAnalise['hex'];
                    $cndMeta = $cndAnalise['motivo'] ?? 'Certidão não emitida pela fonte oficial.';
                } elseif ($cndStatus !== '') {
                    if (in_array($cndStatus, ['NEGATIVA', 'REGULAR', 'REGULARIDADE'])) {
                        $cndStatusLabel = 'Negativa';
                        $cndStatusHex = '#047857';
                    } elseif (str_contains($cndStatus, 'POSITIVA COM EFEITO') || str_contains($cndStatus, 'EFEITO DE NEGATIVA')) {
                        $cndStatusLabel = 'Positiva c/ efeito';
                        $cndStatusHex = '#b45309';
                    } elseif (in_array($cndStatus, ['POSITIVA', 'IRREGULAR', 'IRREGULARIDADE'])) {
                        $cndStatusLabel = 'Positiva';
                        $cndStatusHex = '#dc2626';
                    } else {
                        $cndStatusLabel = $cndStatus;
                        $cndStatusHex = '#374151';
                    }

                    $cndMeta = 'Validade não informada';

                    if ($cndValidade) {
                        $dataValidade = DataBr::parse((string) $cndValidade);

                        if ($dataValidade === null) {
                            $cndMeta = 'Validade: '.(string) $cndValidade;
                        } else {
                            $diasRestantes = $agora->copy()->startOfDay()
                                ->diffInDays($dataValidade->copy()->startOfDay(), false);

                            if ($agora->greaterThan($dataValidade->copy()->endOfDay())) {
                                $cndMeta = 'Vencida em '.$dataValidade->format('d/m/Y');
                            } elseif ((int) $diasRestantes === 0) {
                                $cndMeta = 'Vence hoje';
                            } elseif ($diasRestantes <= 7) {
                                $cndMeta = 'Vence em '.(int) $diasRestantes.' dias';
                            } else {
                                $cndMeta = 'Validade: '.$dataValidade->format('d/m/Y');
                            }
                        }
                    }
                }

                $assinaturaLabel = null;
                $assinaturaHex = null;
                if ($assinatura instanceof MonitoramentoAssinatura) {
                    $assinaturaLabel = $assinatura->status === 'ativo' ? 'Monitoramento ativo' : 'Monitoramento pausado';
                    $assinaturaHex = $assinatura->status === 'ativo' ? '#1f2937' : '#6b7280';
                }

                return [
                    'id' => $participante->id,
                    'documento' => $participante->documento,
                    'documento_formatado' => $participante->cnpj_formatado,
                    'razao_social' => $participante->razao_social,
                    'nome_fantasia' => $participante->nome_fantasia,
                    'tipo_documento' => $participante->tipo_documento,
                    'is_cpf' => $participante->is_cpf,
                    'is_cnpj' => $participante->is_cnpj,
                    'pode_consultar' => $participante->is_cnpj || ($permitirCpf && $participante->is_cpf),
                    'situacao_cadastral' => $participante->situacao_cadastral,
                    // Escopo territorial do CADASTRO: é o valor com que a tela pré-preenche
                    // "onde consultar". Sem ele o seletor de UF nascia em branco e o usuário
                    // reescrevia o estado que o sistema já sabia — ou pior, executava sem nenhum
                    // e perdia a CND Estadual que antes saía sozinha.
                    'uf' => $participante->uf,
                    'municipio' => $participante->municipio,
                    'ultima_consulta_em' => $ultimaConsultaEm?->toIso8601String(),
                    'consulta_status_label' => $consultaStatusLabel,
                    'consulta_status_hex' => $consultaStatusHex,
                    'consulta_status_meta' => $consultaStatusMeta,
                    'consultas_realizadas' => $alerta['consultas_realizadas'],
                    'cnd_federal_status_label' => $cndStatusLabel,
                    'cnd_federal_status_hex' => $cndStatusHex,
                    'cnd_federal_meta' => $cndMeta,
                    'alerta_nivel' => $alerta['nivel'],
                    'alerta_label' => $alerta['label'],
                    'alerta_hex' => $alerta['hex'],
                    'alerta_icone' => $alerta['icone'],
                    'alerta_detalhe' => $alerta['detalhe'],
                    'alerta_motivo_curto' => $alerta['motivo_curto'],
                    'alerta_score_total' => $alerta['score_total'],
                    'assinatura_label' => $assinaturaLabel,
                    'assinatura_hex' => $assinaturaHex,
                    'origem_tipo' => $participante->origem_tipo,
                    // Alvo DESCOBERTO numa diligência: quem o trouxe para a base foi o canvas de
                    // investigação, não uma nota fiscal. Na lista de alvos ele vinha idêntico a um
                    // fornecedor qualquer — e é justamente o contrário: é o alvo que o usuário foi
                    // atrás. Só o par (id, nome) viaja, direto do `origem_ref` já carregado; o
                    // badge completo (`ParticipanteOrigem::dados`) faria uma query por linha.
                    'investigacao' => $participante->origem_tipo === 'INVESTIGACAO'
                        ? array_filter([
                            'id' => (int) data_get($participante->origem_ref, 'investigacao_id') ?: null,
                            'nome' => trim((string) data_get($participante->origem_ref, 'investigacao_nome')) ?: null,
                        ])
                        : null,
                    'created_at_formatado' => $participante->created_at?->format('d/m/Y') ?? '-',
                    'cliente' => $this->vinculoClienteAlvo($participante->cliente, $user),
                    'grupos' => $participante->grupos,
                    'fiscal_resumo' => $this->formatarFiscalResumoLista(
                        $fiscalResumos[$participante->id] ?? null,
                        trim((string) ($user->empresa ?? '')) ?: trim((string) ($user->name ?? '')) ?: null,
                    ),
                ];
            })->values(),
            'pagination' => [
                'current_page' => $participantes->currentPage(),
                'last_page' => $participantes->lastPage(),
                'per_page' => $participantes->perPage(),
                'total' => $participantes->total(),
            ],
            'documentos' => [
                'cnpjs' => (int) ($documentos->cnpjs ?? 0),
                'cpfs' => (int) ($documentos->cpfs ?? 0),
            ],
            // A tela precisa dizer que o resultado é "parecido com", não "igual a": sem isso o
            // usuário seleciona o vizinho de nome parecido achando que é o que ele digitou.
            'busca' => [
                'termo' => $busca,
                'aproximada' => $buscaAproximada,
            ],
        ]);
    }

    /**
     * Deriva o alerta de risco exibido na lista — lê o SCORE CANÔNICO (participante_scores),
     * mesma fonte da ficha do participante, do filtro "regularidade" desta tela e dos alertas.
     *
     * `dados_consultados` é o merge das consultas (parcial não apaga certidão anterior); a
     * classificação é recomputada na leitura para valer sempre a regra atual do RiskScoreService
     * (ex.: piso por certidão positiva). Sem linha de score (legado pré-cutover), computa
     * on-the-fly do último resultado. `nivel` = classificação canônica: critico | alto | medio |
     * baixo | inconclusivo | nao_avaliado | nunca_consultado.
     *
     * @return array{
     *     nivel: string,
     *     label: string,
     *     detalhe: string,
     *     hex: string,
     *     icone: string,
     *     motivo_curto: ?string,
     *     score_total: ?int,
     *     consultas_realizadas: array<int, string>,
     *     dados: array
     * }
     */
    private function buildParticipanteAlertData(?ParticipanteScore $score, ?ConsultaResultado $resultado, Carbon $agora): array
    {
        if ($score === null && $resultado === null) {
            return [
                'nivel' => 'nunca_consultado',
                'label' => 'Nunca consultado',
                'detalhe' => 'Participante sem histórico de consulta.',
                'hex' => '#ea580c',
                'icone' => 'help-circle',
                'motivo_curto' => null,
                'score_total' => null,
                'consultas_realizadas' => [],
                'dados' => [],
            ];
        }

        $dados = $score?->dados_consultados;
        if (! is_array($dados) || $dados === []) {
            $dados = $resultado?->resultado_dados ?? [];
        }

        // Score de Risco por eixos (13/11/2026): o pior eixo define o selo.
        $avaliacao = $this->riskScore->avaliar($dados);
        $classificacao = $avaliacao['classificacao'];
        $total = $avaliacao['score_total'];
        $falta = (string) ($avaliacao['cobertura']['falta'] ?? '');
        $motivos = $this->riskScore->motivosOrdenados($avaliacao['eixos']);
        $motivosTexto = $motivos !== [] ? implode(' · ', array_slice($motivos, 0, 4)).'.' : '';

        $detalhe = match ($classificacao) {
            'critico', 'alto', 'medio' => trim($motivosTexto.($total !== null ? ' Score '.$total.'/100.' : '')),
            'baixo' => 'Sem apontamentos em '.count($avaliacao['cobertura']['eixos_cobertos'] ?? []).' eixos consultados.',
            'inconclusivo' => $falta,
            default => 'Consulta sem dados avaliáveis para o score de risco.',
        };

        if (($aviso = $this->avisoCndFederalVencida($dados, $agora)) !== null) {
            $detalhe .= ' '.$aviso;
        }

        return [
            'nivel' => $classificacao,
            'label' => $this->riskScore->getLabelClassificacao($classificacao),
            'detalhe' => $detalhe,
            'hex' => $this->riskScore->getCorClassificacao($classificacao),
            'icone' => match ($classificacao) {
                'critico' => 'x-circle',
                'alto', 'medio' => 'alert-triangle',
                'baixo' => 'check-circle',
                default => 'info-circle',
            },
            // Sem apontamento e sem cobertura não há irregularidade para citar: o motivo curto é o que falta
            // consultar — senão o selo cinza chegava sozinho, sem dizer o que fazer.
            'motivo_curto' => $motivos !== []
                ? implode(' · ', array_slice($motivos, 0, 2))
                : ($classificacao === 'inconclusivo' ? $falta : null),
            'score_total' => $total,
            'consultas_realizadas' => $this->normalizeConsultasRealizadas($dados, $resultado),
            'dados' => $dados,
        ];
    }

    /**
     * Aviso de frescor: CND Federal com validade vencida (não muda a classificação — o score
     * avalia o status da certidão; validade vencida significa snapshot velho, não débito novo).
     */
    private function avisoCndFederalVencida(array $dados, Carbon $agora): ?string
    {
        $cnd = $dados['cnd_federal'] ?? null;
        $raw = is_array($cnd) ? ($cnd['data_validade'] ?? $cnd['validade'] ?? null) : null;
        $validade = is_string($raw) ? DataBr::parse($raw) : null;

        if ($validade !== null && $agora->greaterThan($validade->endOfDay())) {
            return 'CND Federal vencida em '.$validade->format('d/m/Y').', reconsulte.';
        }

        return null;
    }

    /**
     * Normaliza consultas realizadas (merge do score primeiro, último resultado como fallback)
     * e aplica fallback final com base nas chaves presentes nos dados retornados.
     *
     * @return array<int, string>
     */
    private function normalizeConsultasRealizadas(array $dados, ?ConsultaResultado $resultado): array
    {
        $brutas = (array) ($dados['consultas_realizadas'] ?? []);
        if ($brutas === [] && $resultado !== null) {
            $brutas = $resultado->getConsultasRealizadas();
        }

        $consultas = collect($brutas)
            ->map(function ($item) {
                if (! is_string($item)) {
                    return null;
                }

                return strtolower(trim($item));
            })
            ->filter()
            ->values()
            ->all();

        if (! empty($consultas)) {
            return array_values(array_unique($consultas));
        }

        $mapaFallback = [
            'situacao_cadastral',
            'dados_cadastrais',
            'endereco',
            'cnaes',
            'qsa',
            'simples_nacional',
            'mei',
            'sintegra',
            'cnd_federal',
            'crf_fgts',
            'cnd_estadual',
            'cnd_municipal',
            'cndt',
        ];

        return collect($mapaFallback)
            ->filter(fn ($chave) => array_key_exists($chave, $dados) && ! empty($dados[$chave]))
            ->values()
            ->all();
    }

    /**
     * Retorna IDs de participantes de um grupo específico.
     */
    public function getParticipantesGrupo(Request $request, int $grupoId): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $grupo = ParticipanteGrupo::where('id', $grupoId)
            ->where('user_id', $user->id)
            ->first();

        if (! $grupo) {
            return response()->json([
                'success' => false,
                'error' => 'Grupo não encontrado.',
            ], Response::HTTP_NOT_FOUND);
        }

        $participanteIds = $grupo->participantes()
            ->somenteCnpj()
            ->pluck('participantes.id')
            ->toArray();

        return response()->json([
            'success' => true,
            'grupo_id' => $grupoId,
            'grupo_nome' => $grupo->nome,
            'participante_ids' => $participanteIds,
            'total' => count($participanteIds),
        ]);
    }

    /**
     * Calcula custo da consulta antes de executar.
     */
    public function calcularCusto(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'participante_ids' => 'required|array|min:1',
            'participante_ids.*' => 'integer|exists:participantes,id',
            'plano_id' => 'required|integer|exists:monitoramento_planos,id',
        ]);

        // Verificar que os participantes pertencem ao usuário
        $participantesValidos = Participante::where('user_id', $user->id)
            ->somenteCnpj()
            ->whereIn('id', $validated['participante_ids'])
            ->count();

        if ($participantesValidos !== count($validated['participante_ids'])) {
            return response()->json([
                'success' => false,
                'error' => 'Alguns participantes selecionados são inválidos para consulta.',
            ], Response::HTTP_FORBIDDEN);
        }

        $plano = MonitoramentoPlano::find($validated['plano_id']);

        if (! $plano || ! $plano->is_active) {
            return response()->json([
                'success' => false,
                'error' => 'Produto de consulta não disponível.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $totalParticipantes = count($validated['participante_ids']);

        if ($plano->codigo === 'gratuito') {
            $cap = $this->pricingCatalogService->gratuitoCapStatus($user, $totalParticipantes);
            if ($cap['bloqueado']) {
                return response()->json([
                    'success' => false,
                    'error' => "Limite de {$cap['limite']} consultas gratuitas atingido. Adicione saldo para continuar.",
                    'trial_cap_atingido' => true,
                    'trial_cap' => $cap,
                    'produto_codigo' => $plano->codigo,
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $custoUnitario = $this->pricingCatalogService->getProductPriceByPlan($plano, Auth::user());
        $custoTotal = $totalParticipantes * $custoUnitario;
        $saldoAtual = $this->saldoService->getBalance($user);
        $saldoApos = $saldoAtual - $custoTotal;

        return response()->json([
            'success' => true,
            'calculo' => [
                'total_participantes' => $totalParticipantes,
                'produto_codigo' => $plano->codigo,
                'produto_nome' => $plano->nome,
                'plano_codigo' => $plano->codigo,
                'plano_nome' => $plano->nome,
                'valor_unitario_reais' => ($custoUnitario),
                'valor_total_reais' => ($custoTotal),
                'is_gratuito' => $plano->is_gratuito,
                'saldo_atual_reais' => ($saldoAtual),
                'saldo_apos_reais' => ($saldoApos),
                'saldo_suficiente' => $saldoApos >= 0,
            ],
        ]);
    }

    /**
     * Executa a consulta de lote.
     */
    public function executar(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            // Consulta serve dois escopos: participantes (contrapartes) e/ou clientes (empresas
            // geridas, incl. empresa própria). Pelo menos um dos dois precisa vir preenchido.
            'participante_ids' => 'nullable|array|max:1000',
            'participante_ids.*' => 'integer|exists:participantes,id',
            'cliente_ids' => 'nullable|array|max:1000',
            'cliente_ids.*' => 'integer|exists:clientes,id',
            'plano_id' => 'required|integer|exists:monitoramento_planos,id',
            'cliente_id' => 'nullable|integer|exists:clientes,id',
            'tab_id' => 'required|string|max:36',
        ]);

        $participanteIds = $validated['participante_ids'] ?? [];
        $clienteIds = $validated['cliente_ids'] ?? [];

        if (empty($participanteIds) && empty($clienteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Selecione ao menos um participante ou cliente para consultar.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Verificar que os participantes pertencem ao usuário
        $participantes = Participante::where('user_id', $user->id)
            ->somenteCnpj()
            ->whereIn('id', $participanteIds)
            ->get(['id', 'documento', 'razao_social', 'uf', 'crt']);

        if ($participantes->count() !== count($participanteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Alguns participantes selecionados são inválidos para consulta.',
            ], Response::HTTP_FORBIDDEN);
        }

        // Clientes (CNPJ próprio): exige documento com 14 dígitos (CNPJ).
        $clientes = \App\Models\Cliente::where('user_id', $user->id)
            ->whereIn('id', $clienteIds)
            ->whereRaw(Documento::sqlEhCnpj('documento'))
            ->get(['id', 'documento', 'razao_social', 'uf']);

        if ($clientes->count() !== count($clienteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Alguns clientes selecionados são inválidos (CNPJ ausente) para consulta.',
            ], Response::HTTP_FORBIDDEN);
        }

        $plano = MonitoramentoPlano::find($validated['plano_id']);

        if (! $plano || ! $plano->is_active) {
            return response()->json([
                'success' => false,
                'error' => 'Produto de consulta não disponível.',
            ], Response::HTTP_BAD_REQUEST);
        }

        // Lista unificada de alvos {tipo, id, cnpj, uf, crt}
        $alvos = $participantes->map(fn ($p) => [
            'tipo' => 'participante', 'id' => $p->id,
            'cnpj' => preg_replace('/[^0-9]/', '', (string) $p->documento), 'uf' => $p->uf, 'crt' => $p->crt,
            'razao_social' => $p->razao_social,
        ])->concat($clientes->map(fn ($c) => [
            'tipo' => 'cliente', 'id' => $c->id,
            'cnpj' => preg_replace('/[^0-9]/', '', (string) $c->documento), 'uf' => $c->uf ?? null, 'crt' => null,
            'razao_social' => $c->razao_social,
        ]))->values();

        // Calcular custo
        $totalParticipantes = $alvos->count();

        if ($plano->codigo === 'gratuito') {
            $cap = $this->pricingCatalogService->gratuitoCapStatus($user, $totalParticipantes);
            if ($cap['bloqueado']) {
                return response()->json([
                    'success' => false,
                    'error' => "Limite de {$cap['limite']} consultas gratuitas atingido. Adicione saldo para continuar.",
                    'trial_cap_atingido' => true,
                    'trial_cap' => $cap,
                    'produto_codigo' => $plano->codigo,
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $custoUnitario = $this->pricingCatalogService->getProductPriceByPlan($plano, Auth::user());
        $custoTotal = $totalParticipantes * $custoUnitario;

        // Verificar saldo (se não for gratuito)
        if (! $plano->is_gratuito && ! $this->saldoService->hasEnough($user, $custoTotal)) {
            return response()->json([
                'success' => false,
                'error' => 'Saldo insuficiente.',
                'valor_necessario_reais' => ($custoTotal),
                'saldo_disponivel_reais' => ($this->saldoService->getBalance($user)),
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        // Consulta de CNPJ roda 100% na camada de consultas do Laravel (cutover concluído
        // em 2026-06-07 — não há mais fallback n8n). Se a camada não cobre todas as fontes
        // do plano (hoje só 'enterprise', inativo, com fontes não implementadas), recusa.
        $consultasIncluidas = $plano->resolvedConsultasIncluidas();
        $registry = app(\App\Services\Consultas\FonteRegistry::class);

        if (! $registry->cobre($consultasIncluidas)) {
            Log::error('Consultas: plano sem cobertura na camada Laravel', [
                'plano' => $plano->codigo,
                'consultas_incluidas' => $consultasIncluidas,
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Este plano ainda não está disponível para consulta.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $debitado = false;

        try {
            // Debitar saldo (se não for gratuito)
            if (! $plano->is_gratuito) {
                // Descrição no débito: o lote ainda não existe (o débito vem antes da criação
                // para não abrir lote sem pagamento), então o extrato precisa do rótulo aqui —
                // sem ele a linha do ledger chegava em branco em /app/faixa-comercial.
                $debitado = $this->saldoService->debitar(
                    $user,
                    $custoTotal,
                    'consulta_lote',
                    "Consulta {$plano->nome} · {$totalParticipantes} alvo(s)",
                );
                if ($debitado === false) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Falha ao debitar o saldo. Tente novamente.',
                    ], Response::HTTP_INTERNAL_SERVER_ERROR);
                }
            }

            // Criar lote
            $lote = ConsultaLote::create([
                'user_id' => $user->id,
                'cliente_id' => $validated['cliente_id'] ?? null,
                'plano_id' => $plano->id,
                'status' => ConsultaLote::STATUS_PROCESSANDO,
                'total_participantes' => $totalParticipantes,
                'creditos_cobrados' => $custoTotal,
                'tab_id' => $validated['tab_id'],
                'origem' => \App\Support\TelaOrigemConsulta::daRequisicao($request),
            ]);

            // Débito órfão: o lote é o comprovante e nasce depois do dinheiro sair. Amarrar aqui
            // é o que deixa a trilha do admin dizer QUAL membro pediu, e o que faz o estorno
            // herdar o ator e devolver cota a quem gastou.
            $this->saldoService->vincularOrigem($debitado, $lote);

            // Associar participantes (pivot é participante-específico; clientes ficam no
            // consulta_resultados.cliente_id, sem pivot).
            if (! empty($participanteIds)) {
                $lote->participantes()->attach($participanteIds);
            }

            Log::info('Consulta: lote criado', [
                'consulta_lote_id' => $lote->id,
                'user_id' => $user->id,
                'produto' => $plano->codigo,
                'total_alvos' => $totalParticipantes,
                'participantes' => count($participanteIds),
                'clientes' => count($clienteIds),
                'creditos_cobrados' => $custoTotal,
            ]);

            $etapas = $plano->resolvedEtapas();

            // values() reindexa 0..N-1 para o índice 1-based do alvo no lote (progresso global).
            $jobs = $alvos->values()->map(fn ($alvo, $i) => new \App\Jobs\ProcessarConsultaJob(
                loteId: $lote->id,
                alvoTipo: $alvo['tipo'],
                alvoId: $alvo['id'],
                userId: $user->id,
                tabId: $validated['tab_id'],
                consultasIncluidas: $consultasIncluidas,
                alvo: [
                    'cnpj' => $alvo['cnpj'],
                    'uf' => $alvo['uf'],
                    'crt' => $alvo['crt'],
                    // Fallback pras fontes de busca nominal (CEAT exige `nome`); o cadastro
                    // sobrescreve com a razão oficial da RFB quando roda.
                    'razao_social' => $alvo['razao_social'] ?? null,
                ],
                etapas: $etapas,
                alvoIndice: $i + 1,
                totalAlvos: $totalParticipantes,
            ))->all();

            \Illuminate\Support\Facades\Bus::batch($jobs)
                ->name("consulta-lote-{$lote->id}")
                ->then(function () use ($lote) {
                    app(\App\Services\Consultas\FecharLoteService::class)
                        ->fechar($lote->id, resumo: ['engine' => 'laravel']);
                })
                ->dispatch();

            return response()->json([
                'success' => true,
                'consulta_lote_id' => $lote->id,
                'redirect_url' => route('app.consulta.lote.show', ['id' => $lote->id]),
                'message' => 'Consulta iniciada com sucesso.',
                'valor_cobrado_reais' => ($custoTotal),
                'novo_saldo_reais' => ($this->saldoService->getBalance($user)),
                'etapas' => $etapas,
            ]);

        } catch (\Exception $e) {
            Log::error('Consulta: exceção ao executar', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Se lote foi criado, marcar como erro
            if (isset($lote)) {
                $lote->update([
                    'status' => ConsultaLote::STATUS_ERRO,
                    'error_code' => 'INTERNAL_ERROR',
                    'error_message' => $e->getMessage(),
                ]);

                // Estornar saldo. Tipado como estorno de propósito: o tipo padrão (`manual_add`)
                // entrava no extrato como ajuste do admin e, pior, não devolvia o saldo de teste
                // que o débito tinha consumido.
                if (! $plano->is_gratuito && $custoTotal > 0) {
                    $this->saldoService->add(
                        $user,
                        $custoTotal,
                        type: 'consulta_refund',
                        description: 'Estorno de R$ '.number_format($custoTotal, 2, ',', '.').", falha ao iniciar o lote #{$lote->id}",
                        source: $lote,
                    );
                }
            }

            return response()->json([
                'success' => false,
                'error' => 'Erro interno ao processar consulta.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }
    }

    /**
     * Para onde vai uma entrada da tela antiga no fluxo por alvo.
     *
     * Alvos conhecidos (`?alvo=`, `?clientes=`, `?participantes=` e `?documento=` que está na
     * carteira) vão direto para a etapa de fontes (`?fluxo=alvos&alvo=…`); sem alvo, para a etapa
     * de alvos, com o documento solto no campo de busca. O resto da query (fonte, kit, campos do
     * imóvel…) segue junto nos dois casos, porque é o `data-prefill` da etapa de fontes que o lê.
     *
     * 🔴 Ref de outra conta é DESCARTADA aqui (ids conferidos contra o dono): a tradução não pode
     * virar porta para montar consulta sobre carteira alheia. `?clientes=`/`?participantes=` não
     * eram lidos por ninguém desde a tela à la carte — os atalhos que os usavam abriam o catálogo
     * vazio; com a tradução voltam a levar o alvo.
     */
    private function destinoNoFluxoPorAlvo(Request $request, \App\Models\User $user, array $extra = []): string
    {
        $lista = function (string $chave) use ($request): array {
            $bruto = $request->query($chave, '');

            return collect(explode(',', is_string($bruto) ? $bruto : ''))
                ->map(fn ($v) => trim((string) $v))->filter()->values()->all();
        };
        $ids = fn (array $valores) => collect($valores)->filter(fn ($v) => ctype_digit($v))->map(fn ($v) => (int) $v)->all();

        $clientes = $ids($lista('clientes'));
        $participantes = $ids($lista('participantes'));
        foreach ($lista('alvo') as $ref) {
            if (preg_match('/^(cliente|participante):(\d+)$/', $ref, $m)) {
                $m[1] === 'cliente' ? $clientes[] = (int) $m[2] : $participantes[] = (int) $m[2];
            }
        }

        $documentoSolto = null;
        $docRaw = $request->query('documento', '');
        $documento = Documento::normalizar(is_string($docRaw) ? $docRaw : '');
        if (in_array(strlen($documento), [11, 14], true)) {
            if ($p = Participante::where('user_id', $user->id)->where('documento', $documento)->value('id')) {
                $participantes[] = (int) $p;
            } elseif ($c = Cliente::where('user_id', $user->id)->whereRaw(Documento::sqlChave('documento').' = ?', [$documento])->value('id')) {
                $clientes[] = (int) $c;
            } else {
                $documentoSolto = $documento;
            }
        }

        $refs = collect()
            ->merge(Cliente::where('user_id', $user->id)->whereIn('id', array_unique($clientes))->orderBy('id')->pluck('id')->map(fn ($id) => "cliente:{$id}"))
            ->merge(Participante::where('user_id', $user->id)->whereIn('id', array_unique($participantes))->orderBy('id')->pluck('id')->map(fn ($id) => "participante:{$id}"))
            ->take(\App\Support\ConsultaPorAlvo::LIMITE_RELACAO)
            ->all();

        $resto = collect($request->query())
            ->except(['clientes', 'participantes', 'alvo', 'fluxo', 'documento'])
            ->filter(fn ($v) => is_string($v) && $v !== '')
            ->all();
        $resto = $extra + $resto;

        if ($refs !== []) {
            return '/app/consultas?'.http_build_query(['fluxo' => 'alvos', 'alvo' => implode(',', $refs)] + $resto);
        }

        $query = ($documentoSolto !== null ? ['documento' => $documentoSolto] : []) + $resto;

        return '/app/consultas'.($query !== [] ? '?'.http_build_query($query) : '');
    }

    /** O destino da tradução é a própria requisição (mesmo caminho, mesma query)? */
    private function ehEstaUrl(string $destino, Request $request): bool
    {
        if (parse_url($destino, PHP_URL_PATH) !== '/'.ltrim($request->path(), '/')) {
            return false;
        }

        parse_str((string) parse_url($destino, PHP_URL_QUERY), $query);
        $atual = $request->query();
        ksort($query);
        ksort($atual);

        return $query == $atual;
    }

    /**
     * Tela da consulta avulsa por fontes (à la carte, vertical advocacia): checkboxes por
     * fonte com preço unitário, picker de alvos e preço live. Acessível a qualquer persona
     * (empacotamento na sidebar, nunca gate duro).
     */
    public function fontesIndex(Request $request)
    {
        $modoMonitoramento = $request->routeIs('app.monitoramento.nova');
        $fluxoPorAlvo = ! $modoMonitoramento && $request->query('fluxo') === 'alvos'
            && \App\Support\ConsultaPorAlvo::liberada();
        // Contratar monitoramento PELO ALVO (fase B1, 2026-09-30): a mesma etapa de fontes do
        // fluxo novo, com a frequência de volta e o envio como `fluxo=monitoramento`.
        if ($fluxoPorAlvo && $request->query('modo') === 'monitoramento') {
            $modoMonitoramento = true;
        }

        $fontesView = $this->getViewPrefix().'fontes';

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        // Virada da consulta pelo alvo (2026-09-30): a tela antiga NÃO abre mais — toda entrada
        // nela (menu, URL, os atalhos com `?clientes=`/`?documento=`/`?fonte=`…) é traduzida para
        // o fluxo novo. Só o Contratar monitoramento continua neste layout. A flag desfaz.
        // docs/produtos/consulta-cnpj/virada-tela-antiga.md
        if (! $fluxoPorAlvo && \App\Support\ConsultaPorAlvo::liberada()) {
            // `/app/monitoramento/contratar` (inclusive o "Monitorar esta seleção" do lote) entra
            // pela mesma tradução, marcado `modo=monitoramento` até a etapa de fontes.
            $destino = $this->destinoNoFluxoPorAlvo($request, Auth::user(), $modoMonitoramento ? ['modo' => 'monitoramento'] : []);

            // A etapa de alvos mora AQUI desde 26/11/2026. Tradução que já é esta mesma URL desenha a
            // tela; qualquer outra (alvo na carteira, query a limpar) redireciona uma vez e cai aqui.
            if ($request->routeIs('app.consulta.nova') && $this->ehEstaUrl($destino, $request)) {
                return app()->call([app(ConsultaAlvosController::class), 'index']);
            }

            return redirect($destino);
        }

        $user = Auth::user();
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

        // Prefill de re-emissão (alerta de vencimento → 1 clique): ?fonte=chave&documento=CPF|CNPJ
        // pré-marca a fonte e o alvo correspondente do próprio usuário.
        $prefill = null;
        // Guard escalar: um param em array (?documento[]=) não pode ser coagido pra string
        // ((string)$array = warning + 'Array'); nesse caso trata como vazio.
        $fonteRaw = $request->query('fonte', '');
        $docRaw = $request->query('documento', '');
        $fontePrefill = is_string($fonteRaw) ? trim($fonteRaw) : '';
        $docPrefill = Documento::normalizar(is_string($docRaw) ? $docRaw : '');

        // `?kit=slug` — a Busca de Bens (e qualquer feature dedicada que nasça depois) manda o
        // usuário para cá com o kit já marcado, em vez de repetir a UI de seleção e cobrança.
        // O kit é a fonte da composição: copiar a lista de fontes na querystring faria a feature
        // divergir do que o admin editou. Resolvido pelo escopo `paraUsuario` de propósito — kit
        // segmentado não pode vazar por link.
        $kitRaw = $request->query('kit', '');
        $kitPrefill = is_string($kitRaw) ? trim($kitRaw) : '';
        if ($kitPrefill !== '' && $fontePrefill === '') {
            $kit = \App\Models\ConsultaKit::paraUsuario($user->id)
                ->where('slug', $kitPrefill)
                ->where('ativo', true)
                ->first();
            $fontePrefill = implode(',', array_filter((array) ($kit->fontes ?? []), 'is_string'));
        }

        // `?alvo=participante:12,cliente:3` — VÁRIOS alvos por referência, o formato que a tela do
        // lote usa no "Monitorar esta seleção" (ela conhece os ids, não os documentos). Herdado da
        // vitrine do monitoramento, que morreu na F2: sem aceitar isto aqui, o botão levaria as
        // fontes e perderia a carteira inteira, que é o trabalho que o atalho existe para poupar.
        $alvoRaw = $request->query('alvo', '');
        $alvoPrefillRefs = collect(explode(',', is_string($alvoRaw) ? $alvoRaw : ''))
            ->map(fn ($a) => trim((string) $a))
            ->filter()
            ->unique()
            ->take(50)
            ->values();

        if ($fontePrefill !== '' || $docPrefill !== '' || $alvoPrefillRefs->isNotEmpty()) {
            $alvoPrefill = null;
            if (in_array(strlen($docPrefill), [11, 14], true)) {
                $tipoPessoa = strlen($docPrefill) === 11 ? 'PF' : 'PJ';
                $formatar = fn (string $documento) => $tipoPessoa === 'PF'
                    ? \App\Support\Cpf::formatar($documento)
                    : \App\Support\Cnpj::formatar($documento);
                if ($p = Participante::where('user_id', $user->id)->where('documento', $docPrefill)->first(['id', 'razao_social', 'documento'])) {
                    $alvoPrefill = [
                        'tipo' => 'participante',
                        'id' => $p->id,
                        'label' => ($p->razao_social ?: $p->documento).' · '.$formatar($p->documento),
                        'tipoPessoa' => $tipoPessoa,
                        'documento' => $docPrefill,
                        'nome' => $p->razao_social ?: '',
                    ];
                } elseif ($c = \App\Models\Cliente::where('user_id', $user->id)->whereRaw(Documento::sqlChave('documento').' = ?', [$docPrefill])->first(['id', 'nome', 'razao_social', 'documento'])) {
                    $alvoPrefill = [
                        'tipo' => 'cliente',
                        'id' => $c->id,
                        'label' => ($c->razao_social ?: $c->nome ?: $c->documento).' · '.$formatar($c->documento),
                        'tipoPessoa' => $tipoPessoa,
                        'documento' => $docPrefill,
                        'nome' => $c->razao_social ?: $c->nome ?: '',
                    ];
                }
            }
            // Campos do IMÓVEL vindos da Busca de Bens. Sem eles o usuário reencontrava na tela a
            // matrícula e o cartório que o dossiê acabara de imprimir, e redigitava — inclusive o
            // ordinal do RI. Errar ali protocola no cartório errado e queima emolumento que não
            // estorna (o "Taquatiringa" do lote 302 é da mesma família).
            //
            // 🔴 Só entra o que chegou preenchido: campo ausente fica em branco para o usuário
            // escolher. Nunca completar com default — o cartório errado é pago.
            $imovelPrefill = [];
            foreach ([
                'imovel_matricula' => 40,
                'imovel_uf' => 2,
                'imovel_municipio' => 80,
                'imovel_cartorio' => 3,
                // Identificador da parcela SIGEF: é ele que torna `sigef_detalhes_parcela`
                // aplicável. 60, não 36 — nem todo identificador é UUID (ver REGEX_PARCELA_CODIGO);
                // cortar em 36 aqui descartaria em silêncio o valor que o POST agora aceita.
                'parcela_codigo' => 60,
                // JUCESP: NIRE endereça a empresa na Junta (a origem recusa o CNPJ e cobra
                // `606`) e `registro` escolhe o ato a baixar. Tetos iguais aos do POST —
                // divergir truncaria em silêncio um valor que o executar aceitaria.
                'nire' => 20,
                'registro' => 30,
                // Código do imóvel no SNCR: prefill do CCIR, que só existe depois do
                // `sigef_detalhes_parcela` — é ele que publica o código, e ninguém o digita de
                // cabeça. Teto igual ao do POST (`dados_pf.*.codigo_imovel`): divergir truncaria em
                // silêncio um valor que o executar aceitaria.
                'codigo_imovel' => 30,
                // UF da SEDE DO IMÓVEL (`sncr_ccir`), não a do cartório nem a da consulta.
                //
                // 🔴 `municipio_sede` fica FORA de propósito: o município que o canvas/dossiê tem é
                // o do cartório, e o CCIR quer o da sede do imóvel. Prefill errado aqui vira `606`,
                // que é faturado — o campo abre em branco e quem escolhe é o usuário.
                'uf_sede' => 2,
                // Placa do veículo: chega SEMPRE por prefill do canvas/dossiê (é o identificador do
                // bem que a descoberta gravou). 8 cabe `AAA-9999`; a fonte tira o hífen.
                'placa' => 8,
                // Nome pesquisado da busca inversa. Chega por prefill do nó do canvas que nasceu
                // só com nome (sócio mascarado, parte sem documento) e também é digitável na
                // vitrine. 120 é o mesmo teto do POST — divergir aqui truncaria em silêncio um
                // nome que o executar aceitaria, e nome truncado não devolve erro no bot: devolve
                // "não encontrado" DEPOIS de gastar a consulta.
                'nome_busca' => 120,
                // Contato pesquisado. Chega por prefill do clique num telefone/e-mail já projetado
                // na ficha de `/cpf3`, e é digitável na vitrine. Tetos IDÊNTICOS aos do POST —
                // divergir truncaria em silêncio um valor que o executar aceitaria, e argumento
                // truncado não devolve erro no bot: devolve "não encontrado" depois de gastar.
                'telefone' => 13,
                'email' => 120,
                // UF da CONSULTA (`EscopoConsulta`), não a do imóvel nem a do cadastro do alvo. É
                // o que a Pesquisa Prévia do ONR usa: ela roda por estado, com emolumento próprio.
                // Sem este campo, o dossiê da Busca de Bens conseguia recomendar "pesquisar em SP"
                // e mandava o usuário reescolher o estado no checkout — reescolher errado protocola
                // a pesquisa na UF errada, e emolumento pago no ONR não volta.
                //
                // 🔴 Continua sendo o LINK que responde, nunca o cadastro: a tela só recebe a UF
                // quando alguém a escolheu de propósito (ver `RecomendacoesBusca`).
                'uf' => 2,
            ] as $campo => $max) {
                $bruto = $request->query($campo, '');
                $valor = is_string($bruto) ? trim($bruto) : '';
                if ($valor === '' || mb_strlen($valor) > $max) {
                    continue;
                }
                $imovelPrefill[$campo] = in_array($campo, ['imovel_uf', 'uf', 'uf_sede'], true) ? strtoupper($valor) : $valor;
            }

            // Resolve os `tipo:id` do `?alvo=`. Ownership obrigatório (o `where user_id` é o
            // gate): id alheio simplesmente não vira alvo — a tela abre sem ele, e o executar já
            // responderia 403 de qualquer forma.
            $alvosPorRef = [];
            if ($alvoPrefillRefs->isNotEmpty()) {
                $ids = ['participante' => [], 'cliente' => []];
                foreach ($alvoPrefillRefs as $ref) {
                    [$tipoRef, $idRef] = array_pad(explode(':', $ref, 2), 2, null);
                    if (isset($ids[$tipoRef]) && ctype_digit((string) $idRef)) {
                        $ids[$tipoRef][] = (int) $idRef;
                    }
                }

                $montar = function (string $tipo, $registro, ?string $nome, bool $propria = false) {
                    $doc = Documento::normalizar((string) $registro->documento);
                    $tipoPessoa = strlen($doc) === 11 ? 'PF' : 'PJ';
                    $formatado = $tipoPessoa === 'PF' ? \App\Support\Cpf::formatar($doc) : \App\Support\Cnpj::formatar($doc);

                    return [
                        'tipo' => $tipo,
                        'id' => (int) $registro->id,
                        'label' => trim(($nome ?: $doc).' · '.$formatado, ' ·'),
                        'tipoPessoa' => $tipoPessoa,
                        'documento' => $doc,
                        'nome' => (string) ($nome ?: ''),
                        // Empresa própria = o próprio usuário. A tela a sela como "Sua empresa":
                        // cadastrada com o nome do escritório e o CPF da dona, ela não se
                        // reconhecia na lista de alvos (2026-10-02).
                        'propria' => $propria,
                        // Lugar do CADASTRO: é a sugestão inicial de "Onde consultar", como na
                        // seleção pela lista. Sem ele o campo abria em branco para quem chegava
                        // por link (Consultar novamente, Monitorar esta seleção).
                        'uf' => strtoupper(trim((string) ($registro->uf ?? ''))),
                        'municipio' => (string) ($registro->municipio ?? ''),
                    ];
                };

                if ($ids['participante'] !== []) {
                    foreach (Participante::where('user_id', $user->id)->whereIn('id', $ids['participante'])->get(['id', 'razao_social', 'documento', 'uf', 'municipio']) as $p) {
                        $alvosPorRef[] = $montar('participante', $p, $p->razao_social);
                    }
                }
                if ($ids['cliente'] !== []) {
                    foreach (\App\Models\Cliente::where('user_id', $user->id)->whereIn('id', $ids['cliente'])->get(['id', 'nome', 'razao_social', 'documento', 'is_empresa_propria', 'uf', 'municipio']) as $c) {
                        $alvosPorRef[] = $montar('cliente', $c, $c->razao_social ?: $c->nome, (bool) $c->is_empresa_propria);
                    }
                }
            }

            // Alvos vindos da etapa 1 já trazem a identidade durável: não exigir novamente
            // nascimento/filiação nem depender de o usuário remover e selecionar o CPF.
            $perfisPrefill = app(\App\Services\PrivCpfDataService::class)->identidadesConhecidas(
                array_column(array_filter(
                    array_merge($alvoPrefill ? [$alvoPrefill] : [], $alvosPorRef),
                    fn (array $alvo) => $alvo['tipoPessoa'] === 'PF',
                ), 'documento'),
            );
            // "Consultar novamente" do lote (`?reconsulta=`): os dados com que ele saiu voltam como
            // sugestão editável, por baixo da identidade durável (a mais recente vence).
            $reconsulta = app(\App\Services\Consultas\ReconsultaPelaTela::class)
                ->contexto($request->query('reconsulta'), (int) $user->id);
            $comIdentidade = fn (array $alvo): array => $alvo + [
                'dadosPf' => (array) ($perfisPrefill[$alvo['documento']]['dados_pf'] ?? [])
                    + ($reconsulta['por_alvo'][$alvo['tipo'].':'.$alvo['id']] ?? []),
            ];
            $alvoPrefill = $alvoPrefill ? $comIdentidade($alvoPrefill) : null;
            $alvosPorRef = array_map($comIdentidade, $alvosPorRef);

            if ($fluxoPorAlvo && ! $alvoPrefill && $alvosPorRef === []) {
                return redirect('/app/consultas'.($modoMonitoramento ? '?modo=monitoramento' : ''));
            }

            $tipoPrefill = $alvoPrefill['tipoPessoa'] ?? ($alvosPorRef[0]['tipoPessoa'] ?? null);
            $prefill = [
                // Validado abaixo com o catálogo já montado para a tela. Reconstruí-lo aqui
                // duplicava preço, saúde e permissões de todas as fontes no handoff.
                'fontes' => explode(',', $fontePrefill),
                'alvo' => $alvoPrefill,
                // Lista do `?alvo=`, somada ao `alvo` singular do `?documento=`. Os dois convivem:
                // um vem de documento, o outro de id, e nada impede um link trazer os dois.
                'alvos' => $alvosPorRef,
                'imovel' => $imovelPrefill,
                // `?frequencia=mensal` — quem chega pelo "Monitorar esta seleção" da tela do lote
                // já decidiu que quer repetir; abrir com "Apenas uma vez" marcado obrigaria a
                // refazer a escolha que o link acabou de carregar. Chave desconhecida cai no
                // default (não repete) — nunca contratar recorrência por querystring inválida.
                'frequencia' => (function () use ($request, $fluxoPorAlvo, $modoMonitoramento): ?string {
                    if ($fluxoPorAlvo && ! $modoMonitoramento) {
                        return null;
                    }
                    $bruto = $request->query('frequencia', '');
                    $chave = is_string($bruto) ? trim($bruto) : '';

                    return \App\Support\FrequenciaMonitoramento::repete($chave) ? $chave : null;
                })(),
                // De qual lote veio o "Consultar novamente": a tela diz que está refazendo e deixa
                // o rascunho da sessão de lado, para não trocar as fontes do lote pelas de outra.
                'reconsulta' => $reconsulta === null ? null : [
                    'lote_id' => $reconsulta['lote_id'],
                    'criado_em' => $reconsulta['criado_em'],
                ],
            ];
        }

        if ($fluxoPorAlvo && ! $prefill) {
            return redirect('/app/consultas'.($modoMonitoramento ? '?modo=monitoramento' : ''));
        }

        // Opções dos filtros do painel "Ver todos" (UF/situação dos participantes PJ). Queries
        // distintas baratas — mesmo recorte usado no picker da consulta por plano.
        $participantesUfs = Participante::where('user_id', $user->id)
            ->excludingEmpresaPropria()
            ->whereNotNull('uf')->where('uf', '!=', '')
            ->selectRaw('upper(uf) as uf')->distinct()->orderBy('uf')->pluck('uf');

        $participantesSituacoes = Participante::where('user_id', $user->id)
            ->excludingEmpresaPropria()
            ->whereNotNull('situacao_cadastral')->where('situacao_cadastral', '!=', '')
            ->selectRaw('upper(situacao_cadastral) as situacao_cadastral')->distinct()
            ->orderBy('situacao_cadastral')->pluck('situacao_cadastral');

        // Vitrine mostra por padrão o que EXISTE como produto — vendável hoje ou em manutenção —,
        // e esconde o que é só promessa de catálogo (fonte sem classe, que ninguém consegue
        // comprar nem hoje nem amanhã). O corte é "tem integração escrita", não "está vendável":
        //
        // - `protestos`/`falencias` estão pausadas NA ORIGEM e já foram vendidas; some-las faria o
        //   usuário achar que saíram do produto — e os kits Contencioso/Due Diligence as anunciam;
        // - fonte em manutenção com classe volta a vender em dias, não em trimestres.
        //
        // `?roadmap=1` revela o catálogo inteiro. Nada disso altera execução: a autoridade continua
        // em FonteRegistry + Fonte::pronta().
        $registry = app(\App\Services\Consultas\FonteRegistry::class);
        $mostrarRoadmap = $request->boolean('roadmap');
        $gruposFontes = $catalogo->grupos(null, (int) $user->id);
        $totalRoadmap = 0;
        foreach ($gruposFontes as $grupo) {
            foreach ($grupo['fontes'] as $fonte) {
                // Pelo ESTADO do card: certidão por tipo com portão fechado tem classe e ainda é "em breve".
                if (($fonte['estado'] ?? null) === 'em_breve') {
                    $totalRoadmap++;
                }
            }
        }
        if ($prefill !== null) {
            $disponiveis = [];
            foreach ($gruposFontes as $grupo) {
                foreach ($grupo['fontes'] as $fonte) {
                    if ($fonte['selecionavel'] && ($tipoPrefill === null || (
                        in_array($tipoPrefill, $fonte['tipos_pessoa_planejados'], true)
                        && in_array($tipoPrefill, $fonte['tipos_pessoa'], true)
                    ))) {
                        $disponiveis[] = $fonte['chave'];
                    }
                }
            }
            $prefill['fontes'] = array_values(array_intersect($prefill['fontes'], $disponiveis));
        }
        if (! $mostrarRoadmap) {
            $gruposFontes = array_filter(array_map(function (array $grupo) {
                $grupo['fontes'] = array_values(array_filter(
                    $grupo['fontes'],
                    fn (array $fonte) => ($fonte['estado'] ?? null) !== 'em_breve',
                ));

                return $grupo;
            }, $gruposFontes), fn (array $grupo) => $grupo['fontes'] !== []);
        }

        $assinaturasVivas = MonitoramentoAssinatura::where('user_id', $user->id)
            ->whereIn('status', ['ativo', 'pausado'])
            ->get(['participante_id', 'cliente_id', 'grupo_id', 'plano_id']);

        // `?assunto=` da tela inicial: pré-marca o chip do assunto, se ele existe neste catálogo.
        $chipInicial = \App\Support\Landing\AssuntosCatalogo::chipNoCatalogo(is_string($request->query('assunto')) ? $request->query('assunto') : null);

        $data = [
            'gruposFontes' => $gruposFontes,
            'grupoInicial' => $chipInicial !== null && isset($gruposFontes[$chipInicial]) ? $chipInicial : '',
            'mostrarRoadmap' => $mostrarRoadmap,
            'totalRoadmap' => $totalRoadmap,
            'kits' => $catalogo->kits((int) $user->id),
            'meusPlanos' => $catalogo->presets((int) $user->id),
            'prefill' => $prefill,
            'fluxoPorAlvo' => $fluxoPorAlvo,
            'modoMonitoramento' => $modoMonitoramento,
            // Preço da Pesquisa Prévia por estado, no tier de quem compra. A UF é obrigatória na
            // prévia e o emolumento varia 16x entre estados: quem escolhe o estado vê o preço ao
            // lado de cada um, em vez de descobrir no total. Uma passada só (`precosPorUf`).
            'precosPreviaPorUf' => ($previa = $registry->get('pesquisa_previa_bens')) instanceof \App\Services\Consultas\Fontes\Advocacia\PesquisaPreviaBensFonte
                ? $previa->precosPorUf(['user_id' => (int) $user->id])
                : [],
            'saldoReais' => $this->saldoService->getBalance($user),
            // Aviso de armazenamento na etapa 3 — AVISO, nunca gate. Toda consulta arquiva o
            // comprovante, e documento de cartório pesa dezenas de MB; o lugar de descobrir que o
            // espaço acabou é ANTES de gastar, não depois que o dinheiro saiu. Recusar a gravação
            // por cota empurraria o cliente para a URL da origem, que morre em 7 dias — cota é
            // limite de PLANO, documento é COMPRA. Cacheado por 5 min (`usoAproximado`) porque
            // varrer o disco não pertence ao caminho crítico de quem só quer executar a consulta.
            'armazenamento' => app(\App\Services\Arquivos\ArquivoUsuarioService::class)->usoAproximado($user),
            'totalParticipantes' => Participante::where('user_id', $user->id)->count(),
            'participantesUfs' => $participantesUfs,
            'participantesSituacoes' => $participantesSituacoes,
            // Teto de cadência do plano: o radio abaixo dele nasce desabilitado. Só o produto
            // cadastral gratuito trava em 30 dias; pago usa qualquer frequência com saldo.
            'freqMinDias' => $this->entitlements->frequenciaMinimaMonitoramento($user),
            // Alvos com assinatura viva (`participante:12`, `cliente:3`). A etapa 3 usa para
            // dizer que a contratação vai SOMAR à assinatura existente em vez de criar outra —
            // é o mesmo merge que `ContratarRecorrencia` executa no servidor. A separação por
            // MODO existe porque a frase muda: a legada (por plano) NÃO é mesclada, e prometer
            // soma ali seria mentir sobre o que o POST vai fazer.
            'jaMonitorados' => $assinaturasVivas
                ->map(fn (MonitoramentoAssinatura $a) => $a->alvoTipo().':'.($a->grupo_id ?? $a->cliente_id ?? $a->participante_id))
                ->unique()->values()->all(),
            'jaMonitoradosPorPlano' => $assinaturasVivas
                ->filter(fn (MonitoramentoAssinatura $a) => $a->plano_id !== null)
                ->map(fn (MonitoramentoAssinatura $a) => $a->alvoTipo().':'.($a->grupo_id ?? $a->cliente_id ?? $a->participante_id))
                ->unique()->values()->all(),
            // Busca Processual Nacional (produto próprio) no catálogo — só admin/user 1. Item à
            // parte do `fontes[]` (orquestração multi-tribunal, preço único); `null` esconde.
            'buscaNacional' => $user->podeBuscaNacional()
                ? app(\App\Services\Investigacao\FontesInvestigacaoCompleta::class)->itemBuscaNacional($user->accountOwner())
                : null,
        ];

        if ($this->isAjaxRequest($request)) {
            return response(view($fontesView, $data)->render())->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $fontesView], $data));
    }

    /**
     * Busca Processual Nacional avulsa a partir do catálogo de Consultas — gated admin/user 1 no
     * ATOR. Desacoplada do `fontes[]`: reusa o motor único via {@see DispararBuscaNacionalWeb} com
     * origem avulsa ('consulta'); o lote cai no histórico de sempre.
     */
    public function buscaNacionalAvulsa(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $user->podeBuscaNacional()) {
            return response()->json(['success' => false, 'error' => 'Busca processual nacional indisponível para esta conta.'], 403);
        }

        $validated = $request->validate([
            'cpf_cnpj' => ['required', 'string', 'max:20'],
            'cliente_id' => ['nullable', 'integer'],
            'finalidade' => ['nullable', 'string', 'max:500'],
        ]);

        ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'motivo' => $motivoInvalido]
            = $this->classificarDocumentoAlvo($validated['cpf_cnpj']);

        if ($motivoInvalido !== null) {
            return response()->json(['success' => false, 'error' => 'Informe um CPF ou CNPJ válido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $lote = app(\App\Services\Investigacao\DispararBuscaNacionalWeb::class)->disparar(
            $user, $request, $documento, $tipoPessoa, $validated['cliente_id'] ?? null,
            $validated['finalidade'] ?? null, 'consultas',
        );

        return response()->json(['success' => true, 'lote_id' => $lote->id]);
    }

    /**
     * Municípios com cartório de registro de imóveis cadastrado no ONR, por UF.
     *
     * Alimenta o autocomplete do campo "Município do cartório". Existe porque o município digitado
     * errado só era descoberto no fim da cascata de cotação — e, até o gate de preço entrar, isso
     * acontecia DEPOIS de o cliente ter pagado (lote 297). Lista pública e cacheada; devolver
     * vazio é aceitável, o campo continua funcionando como texto livre.
     */
    public function municipiosCartorio(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uf' => ['required', 'string', \App\Support\Uf::regra()],
            // 🔴 A cobertura do ONR MUDA por serviço: a certidão de inteiro teor alcança 257
            // municípios (17 UFs) que não oferecem visualização de matrícula — no Amapá são 14 dos
            // 15, Macapá inclusive. Servindo sempre a lista da visualização, o autocomplete
            // escondia esses municípios e o campo os marcava em vermelho como se não existissem.
            // Allowlist pelo mesmo motivo do endpoint de preço: a query string não escolhe fonte.
            'fonte' => ['sometimes', 'string', 'in:registradores_matricula,registradores_certidao'],
        ]);

        $servico = ($validated['fonte'] ?? null) === 'registradores_certidao'
            ? \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_CERTIDAO
            : \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_VISUALIZACAO;

        return response()->json([
            'success' => true,
            'municipios' => app(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
                ->municipios(strtoupper($validated['uf']), $servico),
        ]);
    }

    /**
     * Os cartórios de registro de imóveis do município escolhido, com o ORDINAL que o pedido usa.
     *
     * 🔴 Fecha o último campo do imóvel que era adivinhação. UF é select e município é
     * autocomplete; `imovel_cartorio` continuava sendo um inteiro de 1 a 999 digitado no escuro, e
     * cartório errado NÃO devolve erro — devolve a matrícula de outro cartório, cobrada com um
     * emolumento que não estorna. É o mesmo defeito que o autocomplete de município matou no lote
     * 302, no campo vizinho.
     *
     * Sai do dropdown público do ONR, sem login e sem custo — nunca da `cnj/serventias-extrajud-lista`,
     * que cobra R$ 0,20 e devolve texto em vez do ordinal (veredito em
     * `docs/provedores/infosimples/README.md` §4.9).
     *
     * O serviço entra na conta pela MESMA razão do endpoint de municípios: a cobertura da certidão
     * de inteiro teor não é a da visualização, e servir uma lista pela outra esconde cartório que
     * atende.
     */
    public function cartoriosCartorio(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uf' => ['required', 'string', \App\Support\Uf::regra()],
            // Mesma regra do endpoint de preço: o município é texto livre, então o charset é o
            // guard. Nome com dígito ou pontuação não existe no dropdown e só serviria para
            // martelar a origem.
            'municipio' => ['required', 'string', 'max:80', 'regex:/^[\pL\s\'\-]+$/u'],
            // Allowlist pelo mesmo motivo dos vizinhos: a query string não escolhe fonte.
            'fonte' => ['sometimes', 'string', 'in:registradores_matricula,registradores_certidao'],
        ]);

        $servico = ($validated['fonte'] ?? null) === 'registradores_certidao'
            ? \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_CERTIDAO
            : \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_VISUALIZACAO;

        return response()->json([
            'success' => true,
            // Lista vazia é resposta legítima: município fora da cobertura daquele serviço, ou
            // portal mudo. A tela devolve o campo ao texto livre em vez de travar a venda — quem
            // impede a compra sem cotação é o gate do servidor, não este autocomplete.
            'cartorios' => app(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
                ->cartorios(strtoupper($validated['uf']), $validated['municipio'], $servico),
        ]);
    }

    /**
     * Preço real do documento neste cartório, para a tela mostrar ANTES de o usuário mandar
     * executar.
     *
     * Existe por dois motivos, e o segundo é o que dói: (1) o preço varia por município — R$ 31 em
     * BH contra R$ 73 no Rio — então "a partir de" não é resposta; (2) a cotação é uma cascata de
     * 5 postbacks no WebForms do ONR e leva ~9 s na primeira vez por cartório. Cobrada no clique do
     * Executar, essa espera acontece com o usuário olhando um botão parado. Chamada aqui, enquanto
     * ele ainda preenche os campos, ela aquece o cache de 7 dias e o clique fica instantâneo.
     *
     * Não cobra nada e não protocola: a página de taxas é pública e sem login.
     */
    public function precoCartorio(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'uf' => ['required', 'string', \App\Support\Uf::regra()],
            'municipio' => ['required', 'string', 'max:80', 'regex:/^[\pL\s\'\-]+$/u'],
            'cartorio' => ['required', 'integer', 'min:1', 'max:999'],
            // 🔴 Sem isto a prévia cotava SEMPRE a visualização. Com a certidão de inteiro teor
            // selecionada (emolumento 3,3× maior), a tela anunciaria ~R$ 45 e o executar debitaria
            // ~R$ 97 — a mesma classe de bug "preço mostrado ≠ preço cobrado" que já apareceu no
            // lote #297. A allowlist evita que a query string escolha qualquer fonte do registro.
            'fonte' => ['sometimes', 'string', 'in:registradores_matricula,registradores_certidao'],
        ]);

        $chaveFonte = $validated['fonte'] ?? 'registradores_matricula';
        $ehCertidao = $chaveFonte === 'registradores_certidao';

        // A margem é do TIER de quem está logado — sem isso a tela mostraria o piso "demais" (25%)
        // pra um usuário de plano caro, e o executar cobraria menos: outra variação do defeito
        // "preço mostrado ≠ preço cobrado" que este endpoint existe pra evitar.
        $detalhe = app(\App\Services\Consultas\Cartorio\PrecoDocumentoCartorio::class)->detalharPreco(
            strtoupper($validated['uf']),
            $validated['municipio'],
            (int) $validated['cartorio'],
            $ehCertidao
                ? \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_CERTIDAO
                : \App\Services\Consultas\Cartorio\CotacaoRiDigital::SERVICO_VISUALIZACAO,
            $ehCertidao
                ? \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte::TIPO_INTEIRO_TEOR
                : null,
            alvo: ['user_id' => $request->user()->accountOwner()->id],
        );

        if ($detalhe === null) {
            $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chaveFonte);
            $alvo = [
                'imovel_matricula' => 'previa',
                'imovel_cartorio' => (string) $validated['cartorio'],
                'imovel_municipio' => $validated['municipio'],
                'imovel_uf' => strtoupper($validated['uf']),
            ];

            return response()->json([
                'success' => false,
                // A mesma explicação que o executar daria — inclusive a sugestão de município.
                'error' => $fonte !== null
                    ? $fonte->motivoIndisponivel($alvo)
                    : 'Não foi possível cotar este cartório agora.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Caixa do ONR abaixo do emolumento: a tela recusa ANTES do clique, com a mesma frase do
        // gate do servidor (`CaixaOnr`). `bloqueado` é o que faz o JS travar o botão — sem ele o
        // aviso seria só mais uma linha âmbar ao lado de um botão que continua clicável.
        // Produto que espera o crédito (10/12/2026, EsperaCaixaOnr) não trava o botão.
        $semCaixa = \App\Services\Consultas\Cartorio\EsperaCaixaOnr::cobre($chaveFonte) ? null
            : \App\Services\Consultas\Cartorio\CaixaOnr::recusar(isset($detalhe['emolumento']) ? (float) $detalhe['emolumento'] : null, $ehCertidao ? 'certidão de inteiro teor' : 'visualização de matrícula');

        if ($semCaixa !== null) {
            return response()->json([
                'success' => false,
                'bloqueado' => true,
                'error' => $semCaixa,
                'aviso' => \App\Services\Consultas\Cartorio\CaixaOnr::aviso(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // O orçamento da tela também respeita preço fixo e cortesia explícitos no acordo.
        $alvoPreco = [
            'imovel_uf' => strtoupper($validated['uf']),
            'imovel_municipio' => $validated['municipio'],
            'imovel_cartorio' => (string) $validated['cartorio'],
        ];
        $total = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->precoDe(
            $chaveFonte, $alvoPreco, $request->user()->accountOwner()->id,
        );

        // Só o total. `detalharPreco()` devolve emolumento, custo de API e margem — despejar isso
        // num JSON de tela é publicar a nossa margem para quem abrir o devtools.
        return response()->json(array_filter([
            'success' => true,
            'preco' => ['total' => $total],
            // Prazo PUBLICADO por este cartório para este tipo, da mesma linha da tabela que deu o
            // preço (sem requisição extra — a cascata acima já a trouxe). A vitrine promete "4h
            // úteis" fixo, que é a linha de Taquaritinga: outros cartórios e outros tipos publicam
            // 5 dias. Aqui o cliente vê o prazo do cartório DELE antes de pagar.
            'prazo' => $ehCertidao ? $this->prazoCartorio($validated) : null,
        ], fn ($v) => $v !== null));
    }

    /**
     * Rótulo do prazo publicado pelo cartório ("4 horas úteis", "5 dias úteis"), ou null quando a
     * linha não traz prazo — nesse caso a tela simplesmente não promete nada.
     *
     * @param  array{uf: string, municipio: string, cartorio: int|string}  $validated
     */
    private function prazoCartorio(array $validated): ?string
    {
        $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get('registradores_certidao');

        if (! $fonte instanceof \App\Services\Consultas\Fontes\Advocacia\RegistradoresCertidaoFonte) {
            return null;
        }

        $minutos = $fonte->prazoCotadoPara([
            'imovel_uf' => strtoupper($validated['uf']),
            'imovel_municipio' => $validated['municipio'],
            'imovel_cartorio' => (string) $validated['cartorio'],
        ]);

        return $minutos === null
            ? null
            : \App\Services\Consultas\Cartorio\ExpedienteCartorio::de($fonte->expediente())->rotuloPrazo($minutos);
    }

    /**
     * Custo (R$) de uma seleção à la carte de fontes — preview de preço da tela avulsa
     * (vertical advocacia). Espelha o contrato do calcularCusto de plano.
     *
     * 🔴 Recebe `dados_pf` porque o preço de uma fonte de repasse depende do ALVO. Sem esse
     * contexto, `precificar()` cai no `precoReferencia()` — o piso da vitrine (R$ 31,00, o cartório
     * mais barato do país) — e a tela prometia esse número enquanto `executarFontes` debitava o
     * preço real do cartório escolhido (R$ 44,00 em Taquaritinga/SP). Cobrar acima do que o resumo
     * mostrou é pior que qualquer indisponibilidade: o cliente autoriza um valor e paga outro.
     *
     * Quando o preço real ainda não dá para calcular (imóvel incompleto, cartório não cotado), a
     * resposta volta com `preco_estimado: true` e a tela rotula "a partir de" em vez de fingir total.
     */
    public function calcularCustoFontes(Request $request): JsonResponse
    {
        $chaveBusca = \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA;
        $fontes = (array) $request->input('fontes', []);
        if (! in_array($chaveBusca, $fontes, true)) {
            return $this->calcularCustoFontesComum($request);
        }

        // Busca Processual Nacional selecionada como card comum (19/11/2026): não é fonte do
        // catálogo, é orquestração multi-tribunal com preço ÚNICO por alvo
        // ({@see \App\Support\Api\PrecoBuscaNacional}). Sai do `fontes[]` antes do cálculo
        // comum e soma por cima, com o mesmo preço que o card exibe.
        $user = Auth::user();
        if (! $user->podeBuscaNacional()) {
            return response()->json(['success' => false, 'error' => 'Busca processual nacional indisponível para esta conta.'], Response::HTTP_FORBIDDEN);
        }
        $quantidade = (int) $request->validate(['quantidade' => 'required|integer|min:1|max:1000'])['quantidade'];
        if (($recusa = $this->recusaPorTetoDeBuscas($user, $quantidade)) !== null) {
            return $recusa;
        }
        $precoBusca = \App\Support\Api\PrecoBuscaNacional::totalPara($user->accountOwner(), 1);
        $custoBusca = \App\Support\Api\PrecoBuscaNacional::totalPara($user->accountOwner(), $quantidade);
        $restantes = array_values(array_diff($fontes, [$chaveBusca]));

        if ($restantes === []) {
            return response()->json([
                'success' => true, 'custo_total_reais' => $custoBusca,
                'preco_por_alvo_reais' => $precoBusca, 'preco_bruto_por_alvo_reais' => $precoBusca,
                'desconto_por_alvo_reais' => 0, 'desconto_total_reais' => 0, 'kit' => null,
                'preco_estimado' => false, 'preco_uniforme' => $custoBusca === round($precoBusca * $quantidade, 2), 'fontes_resumo' => [], 'alvos_sem_fonte' => 0,
                'franquia_celulas_cobertas' => 0, 'franquia_por_fonte' => [],
                'saldo_disponivel_reais' => $this->saldoService->getBalance($user),
                'saldo_suficiente' => $this->saldoService->hasEnough($user, $custoBusca),
                'cap_gratuito' => null,
                'monitoravel' => ['custo_ciclo_reais' => 0, 'alvos' => 0, 'barradas' => [$chaveBusca], 'freq_min_dias' => 1],
            ]);
        }

        $request->merge(['fontes' => $restantes]);
        $resposta = $this->calcularCustoFontesComum($request);
        $dados = $resposta->getData(true);
        if (! ($dados['success'] ?? false)) {
            return $resposta;
        }
        // As fontes comuns rodam antes e levam a cota primeiro: o que elas cobrem não paga a busca.
        $custoBusca = \App\Support\Api\PrecoBuscaNacional::totalPara(
            $user->accountOwner(), $quantidade, (int) ($dados['franquia_celulas_cobertas'] ?? 0),
        );
        $dados['custo_total_reais'] = round((float) $dados['custo_total_reais'] + $custoBusca, 2);
        foreach (['preco_por_alvo_reais', 'preco_bruto_por_alvo_reais'] as $campo) {
            if (isset($dados[$campo])) {
                $dados[$campo] = round((float) $dados[$campo] + $precoBusca, 2);
            }
        }
        $dados['saldo_suficiente'] = $this->saldoService->hasEnough($user, (float) $dados['custo_total_reais']);

        return response()->json($dados, $resposta->status());
    }

    /**
     * Conta em cortesia tem teto de buscas: pedir 5 CNPJs com 2 sobrando cobraria ou perderia 3 no meio do
     * laço. Recusa antes, com o número.
     */
    private function recusaPorTetoDeBuscas(\App\Models\User $user, int $quantidade): ?JsonResponse
    {
        $permitidas = $user->buscasNacionaisPermitidas();
        if ($permitidas === null || $quantidade <= $permitidas) {
            return null;
        }

        return response()->json([
            'success' => false,
            'error' => 'Sua conta tem '.$permitidas.' '.($permitidas === 1 ? 'busca processual nacional liberada' : 'buscas processuais nacionais liberadas')
                .' e o pedido tem '.$quantidade.' documentos. Deixe no máximo '.$permitidas.' ou fale com a gente para liberar mais.',
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function calcularCustoFontesComum(Request $request): JsonResponse
    {
        $user = Auth::user();
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

        $validated = $request->validate([
            'fontes' => 'required|array|min:1',
            'fontes.*' => 'string|max:40',
            'quantidade' => 'required|integer|min:1|max:1000',
            'tab_id' => 'nullable|string|max:36',
            'tipos_pessoa' => 'nullable|array|max:2',
            'tipos_pessoa.*' => 'string|in:PF,PJ',
            // Declaração LGPD já digitada na etapa 2. Não entra no PREÇO — entra no recorte
            // monitorável: é ela que autoriza fonte sensível na repetição, e sem recebê-la aqui o
            // "Depois" da etapa 3 anunciava R$ 0,00 para quem já tinha declarado a finalidade.
            'finalidade_sensivel' => 'nullable|string|max:2000',
            // Contexto de preço, não de execução: só os campos de alvo entram no cálculo.
            'dados_pf' => 'nullable|array|max:1000',
            'dados_pf.*' => 'array',
            // Tipo do documento DESTE alvo (o `tipos_pessoa` acima é só o conjunto do lote, e um
            // conjunto não diz quantos alvos de cada tipo existem nem qual fonte se aplica a qual).
            'dados_pf.*.tipo_pessoa' => 'nullable|string|in:PF,PJ',
            // QUEM é o alvo — só para reler o escopo do cadastro (UF/município) quando o usuário
            // não digitou nenhum. Sem o par, o preview julga um alvo sem município e cala sobre a
            // cobertura da CND Municipal, que é o aviso que ele existe para dar.
            'dados_pf.*.tipo' => 'nullable|string|in:participante,cliente',
            'dados_pf.*.id' => 'nullable|integer|min:1',
            'dados_pf.*.documento' => 'nullable|string|max:20',
            'dados_pf.*.preconsulta_token' => 'nullable|string|size:64|alpha_num:ascii',
            // Os campos do CARTÓRIO validam aqui com o mesmo rigor do `executarFontes`: são os
            // únicos que saem desta rota para a rede (cotação no portal do ONR). Sem isto, um
            // payload de 1000 alvos com município lixo transformava cada clique de checkbox numa
            // rajada de tentativas contra um terceiro de que dependemos para cobrar.
            'dados_pf.*.imovel_municipio' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            'dados_pf.*.imovel_cartorio' => ['nullable', 'string', 'max:3', 'regex:/^[1-9]\d{0,2}$/'],
            'dados_pf.*.imovel_uf' => ['nullable', 'string', \App\Support\Uf::regra('UF do cartório')],
            // Escopo territorial escolhido na tela. Entra no PREVIEW porque a matriz de
            // aplicabilidade o consulta: sem ele o preço mostrado contaria a CND Estadual de um
            // alvo cuja UF de cadastro é coberta, e o débito contaria a da UF escolhida — o
            // divórcio entre número exibido e valor cobrado que este método existe para evitar.
            'dados_pf.*.uf' => ['nullable', 'string', \App\Support\Uf::regra('UF da consulta')],
            'dados_pf.*.municipio' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            'dados_pf.*.comarca' => ['nullable', 'string', 'max:80', \App\Support\ComarcaTjmg::regra()],
            // Certidão de IPTU do imóvel: cidade só da LISTA das abertas (rascunho com cidade que
            // fechou depois cai aqui, antes de cobrar) e a inscrição como está no carnê.
            'dados_pf.*.imovel_prefeitura' => ['nullable', 'string', 'max:60', \Illuminate\Validation\Rule::in(\App\Support\Consultas\CidadesImovel::valores())],
            'dados_pf.*.inscricao_imobiliaria' => ['nullable', 'string', 'max:40', 'regex:/^[\pL\d.\s\-–—\/]+$/u'],
            // AVCB do imóvel: endereço DIGITADO. O número vai à busca da PM como está: letra ou
            // "s/n" não acha nada e custa o captcha, então só dígitos.
            'dados_pf.*.imovel_logradouro' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\d\s.\'\-\/ºª°]+$/u'],
            'dados_pf.*.imovel_numero' => ['nullable', 'string', 'max:6', 'regex:/^\d{1,6}$/'],
            'dados_pf.*.imovel_cidade' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            'dados_pf.*.cnd_estadual_ufs' => 'sometimes|array|min:1|max:27',
            'dados_pf.*.cnd_estadual_ufs.*' => ['required', 'string', \App\Support\Uf::regra()],
            // UUID da parcela SIGEF. Vem do dossiê de bens (nunca digitado) e é o que torna o
            // `sigef_detalhes_parcela` aplicável — sem ele a fonte cai em INDISPONIVEL.
            'dados_pf.*.parcela_codigo' => ['nullable', 'string', 'max:60', self::REGEX_PARCELA_CODIGO],
            // JUCESP. `nire` é o que torna `jucesp_documentos` aplicável e `registro` o que
            // torna `jucesp_documento` aplicável — sem eles a fonte cai em INDISPONIVEL.
            'dados_pf.*.nire' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.\\-\\/ ]+$/'],
            'dados_pf.*.registro' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\\-\\/ ]+$/'],
            // Placa do veículo: é o que torna a `confirmacao_veicular` aplicável.
            'dados_pf.*.placa' => ['nullable', 'string', 'max:8', self::REGEX_PLACA],
            // Nome pesquisado: é o que torna a `busca_cpf_por_nome` aplicável. Sem ele a fonte cai
            // em INDISPONIVEL — o lote cobra, o job pula e estorna.
            'dados_pf.*.nome_busca' => ['nullable', 'string', 'max:120', self::REGEX_NOME_BUSCA],
            // Contato pesquisado: é o que torna `titular_telefone` / `titular_email` aplicáveis.
            'dados_pf.*.telefone' => ['nullable', 'string', 'max:13', self::REGEX_TELEFONE_BUSCA],
            'dados_pf.*.email' => ['nullable', 'string', 'max:120', 'email:rfc'],
        ]);

        \App\Support\Consultas\CndEstadualAdministrativa::validarEntrada($request, $validated['fontes']);
        $invalidas = array_diff($validated['fontes'], $catalogo->chavesDisponiveis(userId: Auth::id()));
        if ($invalidas !== []) {
            return response()->json([
                'success' => false,
                'error' => 'Fontes indisponíveis: '.implode(', ', $invalidas),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Um contexto por alvo, na MESMA ordem em que a tela os lista. Só vale quando a contagem
        // bate com `quantidade`: um `dados_pf` truncado somaria menos alvos que os cobrados.
        //
        // 🔴 O escopo em branco cai no CADASTRO, igual ao `executarFontes` — que resolve
        // `EscopoConsulta::resolver($dadosPf['municipio'], $registro->municipio)`. Sem esta perna o
        // preview julgava um alvo sem município e a CND Municipal passava calada aqui para só
        // aparecer vazia no resultado (lote 517, Maceió/AL): o aviso que a matriz sabe dar não
        // chegava a tempo de mudar a compra.
        $escopoDoCadastro = $this->escopoDeCadastroDosAlvos($validated['dados_pf'] ?? []);
        $contextos = collect($validated['dados_pf'] ?? [])
            ->map(function ($linha) use ($escopoDoCadastro) {
                $linha = (array) $linha;
                $contexto = $this->contextoDePreco($linha);
                if (array_key_exists('cnd_estadual_ufs', $linha)) {
                    $contexto['cnd_estadual_ufs'] = $linha['cnd_estadual_ufs'];
                }
                $doCadastro = $escopoDoCadastro[($linha['tipo'] ?? '').':'.($linha['id'] ?? '')] ?? [];

                // `contextoDePreco` devolve TODAS as chaves de escopo, vazias inclusive — união de
                // arrays não sobrescreveria string vazia. O digitado vence; o cadastro só preenche
                // o que ficou em branco, que é a precedência do `EscopoConsulta::resolver`.
                foreach ($doCadastro as $campo => $valor) {
                    if (trim((string) ($contexto[$campo] ?? '')) === '') {
                        $contexto[$campo] = $valor;
                    }
                }

                return $contexto;
            })
            ->values();
        if ($contextos->count() !== (int) $validated['quantidade']) {
            $contextos = collect();
        }

        // 🔴 O preview roda a MESMA matriz de aplicabilidade do `executarFontes` — se contasse
        // células diferentes, o número da revisão divergiria do débito. Enquanto isto era um 422,
        // um carrinho misto PF/PJ nem chegava a exibir preço: a tela mandava separar os alvos.
        //
        // Sem contexto por alvo, o preview só conhece os TIPOS presentes, então avalia um alvo
        // sintético por tipo — e um alvo de tipo indefinido quando nem isso veio, caso em que só
        // resta o preço de vitrine. Alvo sintético não carrega as chaves de entrada, e por isso a
        // matriz não o reprova por dado faltando (ver `camposFaltantes`): aqui o recorte que faz
        // sentido é o de TIPO, e o número segue marcado por `preco_estimado`.
        $tiposPreview = array_values(array_unique($validated['tipos_pessoa'] ?? []));
        $alvosPreview = ($contextos->isNotEmpty()
            ? $contextos
            : collect($tiposPreview !== [] ? $tiposPreview : [null])
                ->map(fn (?string $t) => $t !== null ? ['tipo_pessoa' => $t] : [])
        )->values()->map(fn (array $alvo, int $i) => $alvo + ['tipo' => 'preview', 'id' => $i]);

        $matriz = app(\App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz::class)
            ->montar($validated['fontes'], $alvosPreview, \App\Services\Consultas\Aplicabilidade\Modo::PREVIEW);

        if ($matriz->vazia() && ! \App\Services\Consultas\CndEstadualMultiUf::solicitada($validated['fontes'], $contextos->all())) {
            return response()->json([
                'success' => false,
                'error' => trim('Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
                    .implode(' ', $matriz->motivosDoBloqueio())),
                'fontes_resumo' => $matriz->porFonte(),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $celulasCobertasPelaFranquia = [];
        // Quanto, em R$, a cota tirou do total. É a diferença medida (antes × depois de
        // `aplicarFranquia`), nunca uma reconstrução a partir do preço de tabela: o cartório
        // coberto continua pagando emolumento + taxa, então "preço cheio × células cobertas"
        // anunciaria uma economia que não existe.
        $franquiaValorCoberto = 0.0;
        if (\App\Services\Consultas\CndEstadualMultiUf::solicitada($validated['fontes'], $contextos->all())) {
            $multi = app(\App\Services\Consultas\CndEstadualMultiUf::class);
            $grupos = $multi->grupos($validated['fontes'], $contextos->all(), \App\Services\Consultas\Aplicabilidade\Modo::PREVIEW);
            $orcamento = $multi->cotar($user, $grupos, fn ($fontes, $alvo) => $this->precoComPreconsultaCpf(
                $catalogo, $user, $fontes, $alvo, (string) ($validated['tab_id'] ?? ''),
            ));

            $this->registrarCustoCalculado($user, $validated, (float) $orcamento['total']);

            return response()->json([
                'success' => true, 'custo_total_reais' => $orcamento['total'],
                'preco_por_alvo_reais' => $orcamento['total'], 'preco_bruto_por_alvo_reais' => $orcamento['total'],
                'desconto_por_alvo_reais' => 0, 'desconto_total_reais' => 0, 'kit' => null,
                'preco_estimado' => collect($grupos)->contains(fn ($m) => collect($m->alvosComFonte())->contains(
                    fn ($a) => $catalogo->fontesSemPrecoPara($m->fontesDe($a), $a) !== [],
                )),
                'preco_uniforme' => false, 'fontes_resumo' => [], 'alvos_sem_fonte' => 0,
                'cnd_estadual_resumo' => array_values($orcamento['linhas']),
                'franquia_celulas_cobertas' => $orcamento['cota'],
                // A multi-UF cota por GRUPO, não por fonte: o detalhe por fonte vive em
                // `cnd_estadual_resumo`, que já traz o `cota` de cada UF.
                'franquia_por_fonte' => [],
                'saldo_disponivel_reais' => $this->saldoService->getBalance($user),
                'saldo_suficiente' => $this->saldoService->hasEnough($user, $orcamento['total']),
                'cap_gratuito' => $orcamento['total'] <= 0 ? $this->pricingCatalogService->gratuitoCapStatus($user, $orcamento['quantidade']) : null,
                'monitoravel' => ['custo_ciclo_reais' => 0, 'alvos' => 0, 'barradas' => [], 'freq_min_dias' => 1],
            ]);
        }
        if ($contextos->isEmpty()) {
            // Sem contexto não há preço real de fonte de repasse — o número é piso de vitrine.
            $fontesPreview = $matriz->fontesAplicaveis();
            $preco = $catalogo->precificar($fontesPreview, (int) $user->id);
            $pisoBuscaAplicado = (bool) ($preco['piso_busca_aplicado'] ?? false);
            $custoTotal = round($preco['total'] * $validated['quantidade'], 2);
            $descontoTotal = round($preco['desconto_reais'] * $validated['quantidade'], 2);
            $abatimentoPreconsultas = 0.0;
            $estimado = $catalogo->temPrecoDinamico($fontesPreview);
        } else {
            // SOMA por alvo, como `executarFontes` debita: dois imóveis em municípios diferentes
            // têm emolumentos diferentes, e multiplicar o primeiro por N cobraria o cartório errado.
            // Cada parcela usa a LINHA daquele alvo — célula que não roda não entra no total.
            //
            // 🔴 Só as linhas COM célula, espelhando o `executarFontes`, que tira do lote o alvo que
            // não roda nada. Incluir a linha vazia não muda a soma (ela é zero), mas `first()` vira
            // `preco_por_alvo_reais`: num carrinho `['cndt']` com um CPF na frente de um CNPJ, a
            // tela anunciava "R$ 0,00/alvo" com total R$ 1,00.
            //
            $porAlvo = collect($matriz->alvosComFonte())->map(fn (array $alvo) => $this->precoComPreconsultaCpf(
                $catalogo,
                $user,
                $matriz->fontesDe($alvo),
                $alvo,
                (string) ($validated['tab_id'] ?? ''),
            ));
            $pisoBuscaAplicado = $porAlvo->contains(fn ($p) => (bool) ($p['piso_busca_aplicado'] ?? false));

            // Cota do plano (fix #1, 2026-09-30): a MESMA leitura do débito
            // (`ExecutarLoteAvulsoService::aplicarFranquia`, que só LÊ a cota via
            // `FranquiaCota::alocar` — nada é reservado aqui). Sem isto a revisão cobrava o preço
            // CHEIO enquanto o Executar debitava já com a cota aplicada: um assinante com cota
            // sobrando e saldo R$ 0 via "saldo insuficiente" e o botão travado para um lote que, no
            // débito real, custaria R$ 0.
            //
            // 🔴 A chave que `aplicarFranquia()` recebe aqui é o ÍNDICE da linha, não
            // `Matriz::chaveDe($alvo)` (tipo:id): a mesma PESSOA pode aparecer em duas linhas (dois
            // imóveis dela no mesmo lote — ver `PrecoPreviewIgualCobradoTest::soma por alvo`), e
            // chavear pelo alvo colapsava a segunda linha na primeira, perdendo um imóvel inteiro
            // da soma. Inofensivo pra cota: o LIMITE é por eixo (`FranquiaCota::alocar` soma
            // `unidades` num pool só), a chave de alvo é só o rótulo que liga a célula de volta ao
            // preço dela — qualquer rótulo único por linha serve igualmente bem.
            $totalAntesDaCota = round((float) $porAlvo->sum('total'), 2);
            try {
                ['precos_por_alvo' => $porAlvoCotado, 'cobertas' => $celulasCobertasPelaFranquia] = app(
                    \App\Services\Consultas\ExecutarLoteAvulsoService::class
                )->aplicarFranquia($user, $porAlvo->all(), alvos: collect($matriz->alvosComFonte())->all());
            } catch (\App\Services\Consultas\Exceptions\UsoJustoAtingido $e) {
                // O orçamento avisa ANTES do clique o que o Executar recusaria (uso justo, 2026-10-14).
                return response()->json([
                    'success' => false,
                    'error' => $e->getMessage(),
                    'uso_justo' => ['teto' => $e->teto],
                ], Response::HTTP_TOO_MANY_REQUESTS);
            }
            // Desconto por volume no mês (07/12/2026): a MESMA posição por célula que o débito usa
            // (`aplicarVolume`), senão um lote que atravessa a divisa mostra um total e cobra outro.
            $porAlvoCotado = app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)
                ->aplicarVolume($user, $porAlvoCotado, $celulasCobertasPelaFranquia, collect($matriz->alvosComFonte())->all())['precos_por_alvo'];
            $porAlvo = collect($porAlvoCotado);
            $franquiaValorCoberto = max(0.0, round($totalAntesDaCota - (float) $porAlvo->sum('total'), 2));

            $preco = $porAlvo->first();
            $custoTotal = round((float) $porAlvo->sum('total'), 2);
            $descontoTotal = round((float) $porAlvo->sum('desconto_reais'), 2);
            $abatimentoPreconsultas = round((float) $porAlvo->sum('abatimento_preconsulta_reais'), 2);

            // Alguma fonte dinâmica ficou sem cotação em algum alvo? Então parte do total ainda é
            // piso, e chamá-lo de "Total" seria mentira — mesmo que os outros alvos estejam cotados.
            $estimado = $alvosPreview->contains(
                fn (array $alvo) => $catalogo->fontesSemPrecoPara($matriz->fontesDe($alvo), $alvo) !== [],
            );
        }

        // ===== Preview da RECORRÊNCIA (bloco "Com que frequência" da etapa 3) =====
        //
        // O ciclo custa MENOS que a consulta de hoje sempre que a seleção tem fonte não-monitorável:
        // ela roda agora e fica fora da assinatura. Anunciar "depois R$ X" com o total da compra
        // seria cobrar na tela um valor que o ciclo nunca vai debitar — e cobrança recorrente
        // nascida de tela de compra avulsa é ímã de estorno.
        // A finalidade só destrava a fonte sensível quando cumpre o mesmo mínimo que o executar
        // exige — texto de 3 letras não vira base legal por passar pela validação de tamanho.
        $finalidadeParaMonitorar = mb_strlen(trim((string) ($validated['finalidade_sensivel'] ?? '')))
            >= (int) config('advocacia.sensivel.finalidade_min', 10);

        $barradasMonitor = [];
        // Quantos alvos barram cada fonte, e em quantos ela É monitorável. Num lote misto PF+PJ a
        // mesma fonte pode cair dos dois lados — `cnd_federal` pede data de nascimento, então sai
        // da repetição do CPF e fica na do CNPJ. Dizer "não entra na repetição" ali seria mentira
        // para metade da seleção; com as duas contagens a tela diz "em 1 de 2 alvos".
        $barradaEmAlvos = [];
        $monitoravelEmAlvos = [];
        $cicloPorAlvo = 0.0;
        $cicloTotal = 0.0;
        $alvosMonitoraveis = 0;
        foreach ($matriz->alvosComFonte() as $alvoMonitor) {
            $daLinha = $matriz->fontesDe($alvoMonitor);
            $barradasDoAlvo = $catalogo->fontesNaoMonitoraveis(
                $daLinha,
                strtoupper((string) ($alvoMonitor['tipo_pessoa'] ?? 'PJ')),
                $finalidadeParaMonitorar,
            );
            $barradasMonitor += $barradasDoAlvo;
            foreach (array_keys($barradasDoAlvo) as $chaveBarrada) {
                $barradaEmAlvos[$chaveBarrada] = ($barradaEmAlvos[$chaveBarrada] ?? 0) + 1;
            }

            $monitoraveis = array_values(array_diff($daLinha, array_keys($barradasDoAlvo)));
            foreach ($monitoraveis as $chaveOk) {
                $monitoravelEmAlvos[$chaveOk] = ($monitoravelEmAlvos[$chaveOk] ?? 0) + 1;
            }
            if ($monitoraveis === []) {
                continue;
            }

            $alvosMonitoraveis++;
            $parcela = (float) $catalogo->precificar($monitoraveis, (int) $user->id, $alvoMonitor)['total'];
            $cicloTotal += $parcela;
            if ($cicloPorAlvo <= 0) {
                $cicloPorAlvo = $parcela;
            }
        }
        if ($contextos->isEmpty()) {
            // Mesmo tratamento do total nesta pernas: sem contexto por alvo, o preview conhece só
            // os TIPOS e multiplica o alvo sintético pela quantidade.
            $cicloTotal = $cicloPorAlvo * (int) $validated['quantidade'];
            $alvosMonitoraveis = $alvosMonitoraveis > 0 ? (int) $validated['quantidade'] : 0;
        }

        // Quais FONTES a cota cobriu, e em quantos alvos. O count sozinho não dá para riscar o
        // preço da linha certa na revisão: num carrinho de 5 consultas com cota para 2, "2 células
        // cobertas" não diz QUAIS, e a tela voltava a imprimir o preço cheio em todas elas.
        // Cartório ONR coberto NÃO sai a R$ 0 (emolumento + taxa do degrau, 2026-10-27) — vai
        // marcado para a tela dizer "na cota" sem prometer gratuidade.
        $franquiaPorFonte = [];
        foreach ($celulasCobertasPelaFranquia as $celula) {
            $chaveFonte = (string) $celula['fonte'];
            $franquiaPorFonte[$chaveFonte] ??= [
                'chave' => $chaveFonte,
                'alvos' => 0,
                'onr' => in_array($chaveFonte, \App\Support\Consultas\PrecoOnr::FONTES, true),
            ];
            $franquiaPorFonte[$chaveFonte]['alvos']++;
        }

        $this->registrarCustoCalculado($user, $validated, (float) $custoTotal);

        return response()->json([
            'success' => true,
            'preco_por_alvo_reais' => $preco['total'],
            'preco_bruto_por_alvo_reais' => $preco['bruto'],
            'desconto_por_alvo_reais' => $preco['desconto_reais'],
            'desconto_total_reais' => $descontoTotal,
            'abatimento_preconsultas_reais' => $abatimentoPreconsultas,
            'kit' => $preco['kit'],
            // Desconto do plano de assinatura, já embutido no total. Vai separado para a tela
            // poder dizer DE ONDE veio a economia (plano × kit) enquanto o usuário decide.
            'desconto_plano_percentual' => $preco['desconto_plano_percentual'] ?? 0,
            'custo_total_reais' => $custoTotal,
            // `true` = o número é piso ("a partir de"), não o valor que será debitado.
            'preco_estimado' => $estimado,
            'preco_uniforme' => $contextos->isEmpty() || $porAlvo->pluck('total')->unique()->count() === 1,
            // Quantos alvos cada fonte marcada realmente atende, e por que os outros ficaram de
            // fora. É o que substitui o desmarcar-em-silêncio: a fonte continua marcada e conta a
            // verdade, em vez de sumir e o usuário concluir que ela saiu do produto.
            'fontes_resumo' => $matriz->porFonte(),
            'alvos_sem_fonte' => count($matriz->alvosSemFonte()),
            // Quantas células (alvo × fonte) a cota do plano cobre neste lote — já refletido no
            // `custo_total_reais` acima. Sem consumidor na tela ainda (parte 3 renderiza); existe
            // para o preview parar de mentir mais caro que o débito real (fix #1, 2026-09-30).
            'franquia_celulas_cobertas' => count($celulasCobertasPelaFranquia),
            // Unidades da cota que isso gasta: a busca processual de preço único conta 1 por alvo,
            // não 1 por tribunal (10/11/2026). É o número que a tela mostra ao lado do botão.
            // O total inclui o mínimo por busca de processos (preço único): a tela diz isso.
            'piso_busca_aplicado' => $pisoBuscaAplicado,
            'franquia_unidades' => \App\Support\Consultas\BuscaProcessual::ativa()
                ? app(\App\Services\Consultas\FranquiaCota::class)->unidades($user, $celulasCobertasPelaFranquia)
                : null,
            // Fonte a fonte, para a revisão riscar o preço e escrever "incluída no plano" na
            // linha exata em vez de anunciar o valor cheio de algo que não vai ser debitado.
            'franquia_por_fonte' => array_values($franquiaPorFonte),
            // Quanto a cota abateu do total, para o Resumo mostrar a linha da economia em vez de
            // deixar "Preço por alvo" cheio ao lado de um Total menor, sem explicar a diferença.
            'franquia_valor_coberto_reais' => $franquiaValorCoberto,
            'saldo_disponivel_reais' => $this->saldoService->getBalance($user),
            'saldo_suficiente' => $this->saldoService->hasEnough($user, $custoTotal),
            // Pix da primeira consulta (20/11/2026): conta que nunca depositou paga no Pix o que falta
            // para ESTE lote (piso R$ 5) em vez do depósito mínimo. Null = segue a recarga normal.
            // Valor estimado ("a partir de") não vira cobrança: o Pix precisa do número exato.
            'pix_primeira_consulta_reais' => $estimado ? null : $this->pricingCatalogService->valorPixPrimeiraConsulta(
                $user, (float) $custoTotal, (float) $this->saldoService->getBalance($user)
            ),
            // Sem saldo a tela ainda mostra o preço e quanto falta (Luan, 08/12/2026: "não exibe o
            // valor"). Recarga mínima e quem pode recarregar: só o dono põe saldo na conta.
            'recarga_minima_reais' => $this->pricingCatalogService->getMinimumDeposit(),
            'pode_recarregar' => $user->accountOwner()->id === $user->id,
            // Seleção sem custo passa pelo cap de gratuitas, não pelo saldo — devolvido aqui pra
            // a tela avisar ANTES do submit, em vez de o usuário levar 402 ao executar.
            'cap_gratuito' => $custoTotal <= 0 && $abatimentoPreconsultas <= 0
                ? $this->pricingCatalogService->gratuitoCapStatus($user, (int) $validated['quantidade'])
                : null,
            // O segundo número da etapa 3: "hoje R$ X · depois R$ Y a cada N dias".
            'monitoravel' => [
                'custo_ciclo_reais' => round($cicloTotal, 2),
                'preco_por_alvo_reais' => round($cicloPorAlvo, 2),
                'alvos' => $alvosMonitoraveis,
                'barradas' => array_map(
                    fn (array $b) => $b + [
                        // `parcial` = a fonte entra na repetição de ALGUNS alvos e não de outros.
                        'parcial' => ($monitoravelEmAlvos[$b['chave']] ?? 0) > 0,
                        'alvos_barrados' => $barradaEmAlvos[$b['chave']] ?? 0,
                    ],
                    $catalogo->descreverNaoMonitoraveis($barradasMonitor),
                ),
                // Só sugestão: certidão que entra na repetição e TAMBÉM pode renovar por vencimento.
                // Nunca barra nada (a frequência segue aceitando todas).
                'renovaveis' => $catalogo->sugerirRenovacao(array_keys($monitoravelEmAlvos)),
                'freq_min_dias' => $this->entitlements->frequenciaMinimaMonitoramento($user),
            ],
        ]);
    }

    /**
     * Rastro da intenção com preço na tela (analista de uso): as fontes marcadas e o valor que a
     * pessoa viu. Emitido também quando o saldo não cobre — a desistência no preço é justamente o
     * que interessa. 🔴 Nunca leva `dados_pf` nem documento: só chaves de fonte, contagens e valor.
     *
     * @param  array<string, mixed>  $validated
     */
    private function registrarCustoCalculado(\App\Models\User $user, array $validated, float $valorExibido): void
    {
        app(\App\Services\Analista\RegistrarEventoUso::class)->registrar(
            $user,
            \App\Models\EventoUso::CUSTO_CALCULADO,
            [
                'fontes' => array_values($validated['fontes']),
                'quantidade' => (int) $validated['quantidade'],
                'tipos_pessoa' => array_values($validated['tipos_pessoa'] ?? []),
                'valor_exibido' => round($valorExibido, 2),
            ],
            sessaoId: isset($validated['tab_id']) ? (string) $validated['tab_id'] : null,
        );
    }

    /**
     * Recorta de um `dados_pf` cru só o que PRECIFICA — os campos de alvo declarados em
     * `advocacia.requisitos_alvo`. O resto (nome, RG, filiação) não muda preço nenhum e não tem por
     * que trafegar num preview que roda a cada clique em checkbox (minimização, LGPD art. 6º III).
     *
     * A normalização espelha a de `executarFontes`: sem isso o preview cotaria "sp" e o débito
     * cotaria "SP", e um cache-miss silencioso faria os dois números divergirem.
     *
     * @param  array<string, mixed>  $dadosPf
     * @return array<string, string>
     */
    /**
     * UF e município GRAVADOS de cada alvo do preview, indexados por `tipo:id`.
     *
     * 🔴 É o fallback que o `executarFontes` já faz por alvo (`EscopoConsulta::resolver`), trazido
     * para a etapa 3. O preview conhecia só o que o usuário DIGITOU, e ninguém digita o município
     * da sede — ele vem da Receita. Resultado: a matriz avaliava a CND Municipal sem cidade,
     * `foraDeCobertura()` respondia "não sei" e o aviso nunca aparecia; a cliente do lote 517 pagou
     * a espera para ver a célula vazia de Maceió/AL no fim.
     *
     * Uma query por tipo, `user_id` obrigatório: este endpoint roda a cada clique de checkbox e
     * não pode virar leitura do cadastro alheio nem N+1.
     *
     * @param  array<int, mixed>  $dadosPf
     * @return array<string, array{uf?: string, municipio?: string, documento?: string}>
     */
    private function escopoDeCadastroDosAlvos(array $dadosPf): array
    {
        $ids = ['participante' => [], 'cliente' => []];
        foreach ($dadosPf as $linha) {
            $linha = (array) $linha;
            $tipo = (string) ($linha['tipo'] ?? '');
            $id = (int) ($linha['id'] ?? 0);
            if ($id > 0 && isset($ids[$tipo])) {
                $ids[$tipo][] = $id;
            }
        }

        $userId = (int) Auth::id();
        $out = [];

        foreach ([
            'participante' => Participante::class,
            'cliente' => \App\Models\Cliente::class,
        ] as $tipo => $model) {
            if ($ids[$tipo] === []) {
                continue;
            }

            $registros = $model::where('user_id', $userId)
                ->whereIn('id', array_unique($ids[$tipo]))
                ->get(['id', 'uf', 'municipio', 'documento']);

            foreach ($registros as $registro) {
                $escopo = [];
                // CNPJ do cadastro: é o que deixa a cotação ver matriz e filiais no mesmo pedido
                // (`FontesDaRaiz`). Sem ele a tela mostraria mais do que o débito.
                $documento = Documento::normalizar((string) $registro->documento);
                if (strlen((string) $documento) === 14) {
                    $escopo['documento'] = $documento;
                }
                if (trim((string) $registro->uf) !== '') {
                    $escopo['uf'] = strtoupper(trim((string) $registro->uf));
                }
                if (trim((string) $registro->municipio) !== '') {
                    $escopo['municipio'] = trim((string) $registro->municipio);
                }
                if ($escopo !== []) {
                    $out[$tipo.':'.$registro->id] = $escopo;
                }
            }
        }

        return $out;
    }

    private function contextoDePreco(array $dadosPf): array
    {
        // Escopo territorial: os campos de `EscopoConsulta::TODOS` não são requisito de fonte
        // nenhuma (em branco valem o cadastro), mas a matriz de aplicabilidade os lê — a CND
        // Estadual só roda em UF coberta, o TJ estadual gateia pela UF e a certidão do TJMG só é
        // aplicável quando há COMARCA. Fora desta lista, o preview avaliaria um alvo SEM escopo e
        // divergiria do débito.
        $campos = array_unique(array_merge(
            \App\Support\EscopoConsulta::TODOS,
            ...array_values(array_map(
                fn ($lista) => (array) $lista,
                (array) config('advocacia.requisitos_alvo', []),
            )),
        ));

        $contexto = [];
        foreach ($campos as $campo) {
            $valor = trim((string) ($dadosPf[$campo] ?? ''));
            $contexto[$campo] = str_starts_with($campo, 'uf') || str_ends_with($campo, '_uf')
                ? strtoupper($valor)
                : $valor;
        }

        // O tipo do documento não precifica nada, mas decide APLICABILIDADE: sem ele o preview
        // não sabe que a fonte PJ-only sai da conta neste alvo e devolveria um total maior do que
        // o débito. É o único campo fora de `requisitos_alvo` que entra aqui, e por esse motivo.
        $tipoPessoa = strtoupper(trim((string) ($dadosPf['tipo_pessoa'] ?? '')));
        if ($tipoPessoa === 'PF' || $tipoPessoa === 'PJ') {
            $contexto['tipo_pessoa'] = $tipoPessoa;
        }

        // Exceção de minimização necessária para validar o crédito da busca já paga: o token é
        // escopado ao documento e ao alvo. Nenhum dos dois altera o preço por si só.
        $tipoAlvo = (string) ($dadosPf['tipo'] ?? '');
        $idAlvo = (int) ($dadosPf['id'] ?? 0);
        if (in_array($tipoAlvo, ['participante', 'cliente'], true) && $idAlvo > 0) {
            $contexto['tipo'] = $tipoAlvo;
            $contexto['id'] = $idAlvo;
        }

        $documento = Documento::normalizar((string) ($dadosPf['documento'] ?? ''));
        if ($documento !== null) {
            $contexto['documento'] = $documento;
        }

        $preconsultaToken = trim((string) ($dadosPf['preconsulta_token'] ?? ''));
        if ($preconsultaToken !== '') {
            $contexto['preconsulta_token'] = $preconsultaToken;
        }

        return $contexto;
    }

    /**
     * Aplica, só no preview, o crédito da resposta `/cpf3` que já foi comprada no modal.
     * A execução repete a mesma conta dentro de `ExecutarLoteAvulsoService`, que é a autoridade
     * final do débito; token adulterado simplesmente não reduz o número mostrado.
     */
    private function precoComPreconsultaCpf(
        \App\Services\Advocacia\CatalogoFontesAvulsas $catalogo,
        \App\Models\User $user,
        array $fontes,
        array $alvo,
        string $tabId,
    ): array {
        $preco = $catalogo->precificar($fontes, (int) $user->id, $alvo);
        $preco['abatimento_preconsulta_reais'] = 0.0;

        $token = trim((string) ($alvo['preconsulta_token'] ?? ''));
        if ($token === ''
            || ! in_array('investigativa_cpf', $fontes, true)
            || ! array_key_exists('investigativa_cpf', $preco['precos'])
            || app(\App\Services\Consultas\PreconsultaCpfStore::class)->obter(
                $user,
                $token,
                (string) ($alvo['documento'] ?? ''),
                $tabId,
            ) === null) {
            return $preco;
        }

        $preco['abatimento_preconsulta_reais'] = (float) $preco['precos']['investigativa_cpf'];
        $preco['precos']['investigativa_cpf'] = 0.0;
        $preco['total'] = round(array_sum($preco['precos']), 2);
        $preco['desconto_reais'] = round((float) $preco['bruto'] - (float) $preco['total'], 2);

        return $preco;
    }

    /**
     * Preenche o nome de um alvo novo sem criar cadastro nem cobrar.
     *
     * CNPJ usa a mesma ficha pública/cacheada do canvas. CPF só relê o perfil privado da conta;
     * quando ele ainda não existe, a resposta oferece a consulta paga com o preço vigente, mas
     * nenhuma origem externa é chamada por este endpoint.
     */
    public function prefillAlvo(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'tab_id' => 'nullable|string|max:36',
        ]);

        ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'motivo' => $motivo]
            = $this->classificarDocumentoAlvo($validated['documento']);

        if ($motivo !== null) {
            return response()->json([
                'success' => false,
                'error' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($tipoPessoa === 'PJ') {
            $ficha = app(\App\Services\Investigacao\FichaCadastralPublica::class)->consultar($documento);
            $nome = trim((string) data_get($ficha, 'dados.razao_social'));
            // A SEDE oficial, de graça e da mesma ficha cacheada: a tela sugere "Onde consultar"
            // com ela e avisa quando o usuário aponta para outro lugar. Sem isto o município
            // obrigatório da CND Municipal era chute, e a escolha chutada vence a Receita no job
            // (lote 930: empresa de Itajaí/SC consultada em Dourados/MS). Município na grafia do
            // IBGE, que é a que o campo aceita; fora da lista, vai como a Receita grava.
            $ufSede = strtoupper(trim((string) data_get($ficha, 'dados.endereco.uf')));
            $municipioSede = trim((string) data_get($ficha, 'dados.endereco.municipio'));

            return response()->json([
                'success' => true,
                'status' => $nome !== '' ? 'preenchido' : (string) ($ficha['status'] ?? 'indisponivel'),
                'tipo_pessoa' => 'PJ',
                'nome' => $nome !== '' ? $nome : null,
                'sede' => \App\Support\Uf::valida($ufSede) ? [
                    'uf' => $ufSede,
                    'municipio' => \App\Support\MunicipiosIbge::canonico($ufSede, $municipioSede) ?? ($municipioSede ?: null),
                ] : null,
                'origem' => 'Receita Federal via Minha Receita',
                'gratuito' => true,
                'do_cache' => (bool) ($ficha['do_cache'] ?? false),
            ]);
        }

        $identidadesPf = app(\App\Services\PrivCpfDataService::class);
        $identidade = $identidadesPf->identidadeConhecida($documento);
        // Só nome oficial ou completo conta como conhecido; "Gabriel" solto oferece a consulta.
        $nome = (string) $identidadesPf->nomeConfiavel($documento);
        if ($nome !== '') {
            return response()->json([
                'success' => true,
                'status' => 'preenchido',
                'tipo_pessoa' => 'PF',
                'nome' => $nome,
                'origem' => 'Já conhecido nesta conta',
                'gratuito' => true,
                'do_cache' => true,
                'dados_pf' => array_filter([
                    'nome' => $nome,
                    'birthdate' => $identidade['birthdate'] ?? null,
                    'nome_mae' => $identidade['nome_mae'] ?? null,
                    'nome_pai' => $identidade['nome_pai'] ?? null,
                    'uf_nascimento' => $identidade['uf_nascimento'] ?? null,
                    'titulo_eleitoral' => $identidade['titulo_eleitoral'] ?? null,
                ], fn ($valor) => $valor !== null && $valor !== ''),
            ]);
        }

        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        $disponivel = in_array('investigativa_cpf', $catalogo->chavesDisponiveis(userId: Auth::id()), true);
        $preco = round($catalogo->precoDe(
            'investigativa_cpf',
            [],
            (int) Auth::user()->accountOwner()->id,
        ), 2);

        return response()->json([
            'success' => true,
            'status' => 'oferecer_consulta',
            'tipo_pessoa' => 'PF',
            'consulta_cpf' => [
                'disponivel' => $disponivel,
                'preco_reais' => $preco,
                'incluso_no_plano' => $preco <= 0,
                'fonte' => 'Base agregada privada',
            ],
        ]);
    }

    /**
     * Descobre a identidade de um CPF por ação explícita do usuário.
     *
     * A resposta paga pode ser reaproveitada uma vez no lote corrente por um token opaco. Isso
     * mantém a ficha completa no servidor e impede nova chamada/cobrança se `investigativa_cpf`
     * também estiver selecionada.
     */
    public function descobrirCpfAlvo(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'finalidade' => 'required|string|min:'.$min.'|max:2000',
            'idempotency_key' => 'required|string|min:16|max:80',
            'tab_id' => 'required|string|max:36',
        ], [
            'finalidade.required' => 'Declare a finalidade antes de buscar dados pessoais.',
            'finalidade.min' => "A finalidade precisa de pelo menos {$min} caracteres.",
        ]);

        if (! \App\Support\Cpf::valido($validated['documento'])) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta de identidade parte de um CPF inteiro e válido.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = Auth::user();
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
        if (! in_array('investigativa_cpf', $catalogo->chavesDisponiveis(userId: Auth::id()), true)) {
            return response()->json([
                'success' => false,
                'error' => 'A descoberta de identidade por CPF está temporariamente indisponível.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $preco = round($catalogo->precoDe(
            'investigativa_cpf',
            [],
            (int) $user->accountOwner()->id,
        ), 2);
        if ($preco > 0 && ! $this->saldoService->hasEnough($user, $preco)) {
            return response()->json([
                'success' => false,
                'error' => $this->saldoService->motivoIndisponibilidade($user, $preco) ?? 'Saldo insuficiente.',
                'valor_necessario_reais' => $preco,
                'saldo_disponivel_reais' => (float) $this->saldoService->getBalance($user),
            ], Response::HTTP_PAYMENT_REQUIRED);
        }

        try {
            $resultado = app(\App\Services\Investigacao\DescobrirIdentidadePorCpf::class)->executar(
                $user,
                $validated['documento'],
                trim($validated['finalidade']),
                $validated['idempotency_key'],
                $validated['tab_id'],
            );
        } catch (\Throwable $e) {
            report($e);

            $semNome = str_contains($e->getMessage(), 'não devolveu o nome');

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], $semNome ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->json([
            'success' => true,
            'preco_reais' => (float) $resultado['preco'],
            'cpf' => $resultado['cpf'],
            'nome' => $resultado['nome'],
            'nascimento' => $resultado['nascimento'],
            'mae' => $resultado['mae'],
            'pai' => $resultado['pai'] ?? null,
            'do_cache' => (bool) $resultado['do_cache'],
            'preconsulta_token' => $resultado['preconsulta_token'] ?? null,
            'origem' => 'Base agregada privada: dado de descoberta, sem fé pública',
        ]);
    }

    /**
     * Resolve um alvo de consulta DIGITADO na hora (CPF/CNPJ fora do sistema) no painel à la
     * carte. Fluxo B (documento já é participante OU cliente do usuário): carrega e devolve —
     * NÃO duplica (invariante de identidade escopada por movimento). Fluxo A (documento novo):
     * sem associação escolhida devolve `status=novo` pedindo a escolha; com a escolha
     * (propria | cliente | novo_cliente) cria a entidade e devolve `{tipo, id}`.
     *
     * Guardas antes de qualquer criação: DV de CPF/CNPJ (nada de entidade sobre documento
     * inválido) + máscara (CNPJ mascarado de consulta sem certificado nunca vira entidade).
     * O `cliente_id` não influencia a consulta em si (executarFontes consulta por documento) —
     * é só o arquivamento organizacional. Enriquecimento cadastral (razão social/UF) do PJ vem
     * de graça no 1º consult (CadastroFonte roda em todo plano). Spec: docs/plataforma/camada-consultas/criar-alvo-avulso.md (F1).
     */
    public function resolverAlvo(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'associacao' => 'nullable|string|'.VinculoParticipante::regraValidacao(),
            'cliente_id' => 'nullable|integer|exists:clientes,id',
            'finalidade' => 'nullable|string|max:2000',
            // A PORTA declara o papel: /app/consultas manda nada (⇒ investigado),
            // /app/processos manda parte_processual. Validado contra o enum — papel não é gate de
            // nada, então o pior caso de um cliente malicioso é rotular o próprio cadastro errado.
            'papel' => 'nullable|string|'.PapelParticipante::regraValidacao(),
            // A PORTA também declara de ONDE o documento veio. `investigacao` é o canvas
            // (`/app/investigacao/{id}`): a raiz vira Cliente; os demais nós viram Participantes
            // investigados. A finalidade de LGPD é a da diligência, não uma por documento.
            'origem' => 'nullable|string|in:consulta,investigacao',
            'investigacao_id' => 'nullable|integer',
        ]);

        ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'motivo' => $motivoInvalido]
            = $this->classificarDocumentoAlvo($validated['documento']);

        if ($motivoInvalido !== null) {
            // CNPJ mascarado (prefixo 00000 + DV inválido, contraparte sem certificado) nunca vira
            // Participante/Cliente — regra dura do clearance (CnpjMascaradoResolver).
            $erro = $motivoInvalido === 'Documento mascarado'
                ? 'Documento mascarado (contraparte sem certificado) não pode ser cadastrado.'
                : 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.';

            return response()->json(['success' => false, 'error' => $erro], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Porta do canvas: a POSIÇÃO do nó decide o destino. A raiz escolhida conscientemente vira
        // Cliente; os documentos descobertos viram Participantes investigados desse Cliente. O
        // browser não escolhe nem envia o vínculo — o servidor o rederiva da investigação.
        $investigacao = null;
        if (($validated['origem'] ?? null) === 'investigacao') {
            $investigacao = Investigacao::doUsuario($user->id)
                ->whereKey((int) ($validated['investigacao_id'] ?? 0))
                ->first();

            if (! $investigacao) {
                return response()->json([
                    'success' => false,
                    'error' => 'Investigação não encontrada.',
                ], Response::HTTP_NOT_FOUND);
            }
        }

        $ehAlvoPrincipal = false;
        $clienteRaizInvestigacao = null;

        if ($investigacao) {
            $documentoRaiz = $investigacao->alvoEhCpfMascarado()
                ? ''
                : (Documento::normalizar((string) $investigacao->alvo_documento) ?? '');
            $ehAlvoPrincipal = $documentoRaiz !== '' && $documento === $documentoRaiz;

            $clienteRaizInvestigacao = $investigacao->alvo_cliente_id
                ? Cliente::where('user_id', $user->id)->whereKey($investigacao->alvo_cliente_id)->first()
                : null;

            // Compatibilidade com investigação criada antes da FK: se a raiz já era Cliente da
            // conta, ligar é idempotente e não cria/reclassifica entidade nenhuma.
            if (! $clienteRaizInvestigacao && $documentoRaiz !== '') {
                $clienteRaizInvestigacao = Cliente::where('user_id', $user->id)
                    ->where('documento', $documentoRaiz)
                    ->first();

                if ($clienteRaizInvestigacao) {
                    $investigacao->forceFill(['alvo_cliente_id' => $clienteRaizInvestigacao->id])->save();
                }
            }
        }

        // Fluxo B — já existe (invariante: no mesmo usuário 1 documento é participante OU cliente).
        $associacao = $investigacao
            ? ($ehAlvoPrincipal ? VinculoParticipante::NOVO_CLIENTE : VinculoParticipante::CLIENTE)
            : ($validated['associacao'] ?? null);
        // F5 — LGPD: criar cadastro de PF (dado pessoal) exige declaração de finalidade.
        // Vinda do canvas, ela é a da DILIGÊNCIA e é lida do banco, nunca do payload: o texto que
        // vai para a trilha tem de ser o mesmo que o usuário declarou ao abrir a investigação.
        $finalidade = $investigacao
            ? (string) $investigacao->finalidadeDeclarada()
            : trim((string) ($validated['finalidade'] ?? ''));
        $participante = Participante::where('user_id', $user->id)->where('documento', $documento)->first();
        $cliente = Cliente::where('user_id', $user->id)->where('documento', $documento)->first();

        // Já é cliente: consultável como está — "tornar cliente" seria no-op.
        if ($cliente) {
            if ($investigacao && $ehAlvoPrincipal && $investigacao->alvo_cliente_id !== $cliente->id) {
                $investigacao->forceFill(['alvo_cliente_id' => $cliente->id])->save();
            }

            return $this->respostaAlvoExistente($cliente, 'cliente', $documento, $tipoPessoa);
        }

        if ($participante) {
            // F4 — promover participante existente a Cliente (só sob pedido explícito). A invariante
            // roda nos triggers ao inserir o cliente: participante SÓ cadastro consolida (a linha
            // vira cliente); participante COM movimento (efd_notas/xml_notas) sobrevive e o vínculo é
            // carimbado em efd_notas.contraparte_cliente_id. docs/plataforma/camada-consultas/criar-alvo-avulso.md F4.
            if ($associacao === VinculoParticipante::NOVO_CLIENTE) {
                // Promover participante EXISTENTE a Cliente é reclassificação de dado já cadastrado
                // (a PF entrou pelo fluxo de criação, que já exigiu finalidade) — não re-pede finalidade.
                $tinhaMovimento = $this->participanteTemMovimento($participante->id);
                $nome = trim((string) ($validated['nome'] ?? '')) ?: (trim((string) $participante->razao_social) ?: null);

                $novoCliente = $this->criarClienteAlvo($user, $tipoPessoa, $documento, $nome, $finalidade, $investigacao);

                return response()->json([
                    'success' => true,
                    'status' => 'criado',
                    'tipo' => 'cliente',
                    'id' => $novoCliente->id,
                    'documento' => $documento,
                    'tipo_pessoa' => $tipoPessoa,
                    'nome' => $nome,
                    'consolidado' => ! $tinhaMovimento,
                    'mensagem' => $tinhaMovimento
                        ? 'Cadastrado como Cliente. O participante foi mantido porque tem movimento (notas); o vínculo de cliente foi adicionado.'
                        : 'Cadastrado como Cliente. Sem notas vinculadas, o participante foi consolidado no cliente.',
                ]);
            }

            if ($investigacao) {
                if (! $clienteRaizInvestigacao) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Guarde primeiro o alvo principal como Cliente antes de salvar entidades relacionadas.',
                        'requer_cliente_raiz' => true,
                    ], Response::HTTP_UNPROCESSABLE_ENTITY);
                }

                if ((int) $participante->cliente_id !== (int) $clienteRaizInvestigacao->id) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Este documento já é participante de outro Cliente. O vínculo existente foi preservado.',
                        'conflito_vinculo' => true,
                    ], Response::HTTP_CONFLICT);
                }
            }

            return $this->respostaAlvoExistente($participante, 'participante', $documento, $tipoPessoa);
        }

        if ($investigacao && ! $ehAlvoPrincipal && ! $clienteRaizInvestigacao) {
            return response()->json([
                'success' => false,
                'error' => 'Guarde primeiro o alvo principal como Cliente antes de salvar entidades relacionadas.',
                'requer_cliente_raiz' => true,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Fluxo A — documento novo. Sem escolha de associação: pede a escolha (peek), não cria.
        if ($associacao === null) {
            return response()->json([
                'success' => true,
                'status' => 'novo',
                'requer_associacao' => true,
                'documento' => $documento,
                'tipo_pessoa' => $tipoPessoa,
                'opcoes' => VinculoParticipante::valores(),
            ]);
        }

        $nome = trim((string) ($validated['nome'] ?? '')) ?: null;

        // F5 — LGPD: qualquer criação de alvo PF (participante ou cliente) exige finalidade declarada.
        if ($investigacao && $tipoPessoa === 'PF' && $finalidade === '') {
            return response()->json([
                'success' => false,
                'error' => 'Declare a finalidade desta investigação antes de guardar uma pessoa física.',
                'requer_finalidade_investigacao' => true,
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($resp = $this->guardFinalidadePf($tipoPessoa, $finalidade)) {
            return $resp;
        }

        // 🔴 Nome OBRIGATÓRIO na criação (2026-08-20). Depois do guard de LGPD de propósito: a
        // finalidade é exigência legal e vem primeiro na mensagem quando faltam as duas. Ele era opcional porque a razão social do PJ
        // chega de graça na 1ª consulta (`CadastroFonte` roda em todo plano) — mas isso só vale
        // quando a consulta INCLUI a fonte cadastro, e na à la carte ela pode nem ser comprada.
        // O alvo então nascia anônimo e assim ficava: "Sem razão social" na lista do lote, no PDF do
        // comprovante e no e-mail de alerta, com o usuário sem saber de quem era o documento.
        // Preencher na hora custa um campo; descobrir depois custa reabrir a ficha de cada um.
        //
        // A validação NÃO pode ser `required` na regra do request: a mesma rota é chamada antes,
        // só com o documento, para descobrir se o alvo já existe (devolve `requer_associacao`) — e
        // nesse momento a tela ainda não pediu nome nenhum. O guard vive aqui, depois daquele
        // retorno e antes de qualquer `create()`.
        if ($nome === null) {
            return response()->json([
                'success' => false,
                'error' => $tipoPessoa === 'PJ'
                    ? 'Informe a razão social para cadastrar este CNPJ.'
                    : 'Informe o nome completo para cadastrar este CPF.',
                'campo' => 'nome',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // (c) Tornar Cliente (empresa/pessoa gerida na carteira). Vale PF e PJ.
        if ($associacao === VinculoParticipante::NOVO_CLIENTE) {
            $novoCliente = $this->criarClienteAlvo($user, $tipoPessoa, $documento, $nome, $finalidade, $investigacao);

            return response()->json([
                'success' => true,
                'status' => 'criado',
                'tipo' => 'cliente',
                'id' => $novoCliente->id,
                'documento' => $documento,
                'tipo_pessoa' => $tipoPessoa,
                'nome' => $nome,
            ]);
        }

        // (a) participante da empresa-própria · (b) participante de um cliente escolhido.
        if ($associacao === VinculoParticipante::PROPRIA) {
            $empresa = $user->empresaPropria();
            if (! $empresa) {
                return response()->json(['success' => false, 'error' => 'Empresa própria não encontrada.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $clienteId = $empresa->id;
        } else {
            $clienteId = $investigacao
                ? $clienteRaizInvestigacao?->id
                : ($validated['cliente_id'] ?? null);
            if (! $clienteId) {
                return response()->json(['success' => false, 'error' => 'Escolha o cliente para associar o participante.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            if (! Cliente::where('user_id', $user->id)->where('id', $clienteId)->exists()) {
                return response()->json(['success' => false, 'error' => 'Cliente não encontrado.'], Response::HTTP_FORBIDDEN);
            }
        }

        $novoParticipante = $this->criarParticipanteAlvo(
            $user,
            $tipoPessoa,
            $documento,
            $nome,
            (int) $clienteId,
            $finalidade,
            $investigacao
                ? PapelParticipante::INVESTIGADO
                : ($validated['papel'] ?? PapelParticipante::PADRAO),
            $investigacao,
        );

        return response()->json([
            'success' => true,
            'status' => 'criado',
            'tipo' => 'participante',
            'id' => $novoParticipante->id,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
        ]);
    }

    /**
     * Entrada em massa (dor "vários CNPJs"): recebe uma lista COLADA de CPF/CNPJ e casa cada um
     * SÓ contra a base já cadastrada do usuário (participantes + clientes). NÃO cria entidade —
     * a criação de alvo avulso exige associação obrigatória (própria|cliente|novo_cliente) + LGPD
     * no PF (ver `resolverAlvo`), que não cabe em massa; documento válido sem match volta em
     * `nao_encontrados` pra cadastro manual. Precedência cliente > participante (igual ao 1-a-1).
     * Devolve o mesmo shape de `respostaAlvoExistente` por item, então o front reusa o "add chip".
     * Spec: docs/verticais/advocacia/expansao-endpoints-sp-brasil.md (Fase 3b, opção A).
     */
    public function resolverAlvosEmLote(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'documentos' => 'required|string|max:40000',
        ]);

        // Separa os itens da lista sem tratar a pontuação interna da máscara como delimitador.
        // Só depois remove a máscara de cada CPF/CNPJ. Dedup preserva a primeira aparição.
        $itens = preg_split('/[\s,;|]+/u', trim($validated['documentos']), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $maxAlvos = 1000; // Espelha o cap de participante_ids/cliente_ids do executarFontes.
        $invalidos = [];
        $docsValidos = [];
        $vistos = [];

        foreach ($itens as $item) {
            $token = Documento::normalizar($item);
            if ($token === '') {
                continue;
            }

            if (isset($vistos[$token])) {
                continue;
            }
            $vistos[$token] = true;

            $motivo = $this->classificarDocumentoAlvo($token)['motivo'];
            if ($motivo !== null) {
                $invalidos[] = ['documento' => $token, 'motivo' => $motivo];

                continue;
            }

            $docsValidos[] = $token;
        }

        if (count($docsValidos) > $maxAlvos) {
            return response()->json([
                'success' => false,
                'error' => "Máximo de {$maxAlvos} documentos válidos por lote. Recebidos: ".count($docsValidos).'.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Match em batch (2 queries de alvos + 1 de perfis PF), não N. Cliente vence participante.
        $clientes = $docsValidos === [] ? collect() : Cliente::where('user_id', $user->id)
            ->whereIn('documento', $docsValidos)->get()->keyBy('documento');
        $participantes = $docsValidos === [] ? collect() : Participante::where('user_id', $user->id)
            ->whereIn('documento', $docsValidos)->get()->keyBy('documento');
        $perfisPf = app(\App\Services\PrivCpfDataService::class)->identidadesConhecidas(
            array_values(array_filter($docsValidos, fn (string $doc) => strlen($doc) === 11)),
        );

        $encontrados = [];
        $naoEncontrados = [];

        foreach ($docsValidos as $doc) {
            $tipoPessoa = strlen($doc) === 11 ? 'PF' : 'PJ';
            $perfilPf = $perfisPf[$doc] ?? [];

            if ($cliente = $clientes->get($doc)) {
                $encontrados[] = $this->itemAlvoLote($cliente, 'cliente', $doc, $tipoPessoa, $perfilPf);
            } elseif ($participante = $participantes->get($doc)) {
                $encontrados[] = $this->itemAlvoLote($participante, 'participante', $doc, $tipoPessoa, $perfilPf);
            } else {
                $naoEncontrados[] = ['documento' => $doc, 'tipo_pessoa' => $tipoPessoa];
            }
        }

        return response()->json([
            'success' => true,
            'encontrados' => $encontrados,
            'nao_encontrados' => $naoEncontrados,
            'invalidos' => $invalidos,
            'resumo' => [
                'encontrados' => count($encontrados),
                'nao_encontrados' => count($naoEncontrados),
                'invalidos' => count($invalidos),
            ],
        ]);
    }

    /** Item de alvo casado no lote — mesmo shape do "add chip" do front (espelha respostaAlvoExistente). */
    private function itemAlvoLote(
        \Illuminate\Database\Eloquent\Model $alvo,
        string $tipo,
        string $documento,
        string $tipoPessoa,
        array $perfilPf = [],
    ): array {
        $nome = trim((string) ($alvo->razao_social ?? '')) ?: (trim((string) ($alvo->nome ?? '')) ?: null);

        $item = [
            'tipo' => $tipo,
            'id' => $alvo->id,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
            // Escopo territorial do cadastro — o default de "onde consultar" no card do alvo.
            'uf' => trim((string) ($alvo->uf ?? '')) ?: null,
            'municipio' => trim((string) ($alvo->municipio ?? '')) ?: null,
            'is_empresa_propria' => $tipo === 'cliente' ? (bool) ($alvo->is_empresa_propria ?? false) : false,
        ];

        if ($tipoPessoa === 'PF') {
            $item['dados_pf'] = (object) ($perfilPf['dados_pf'] ?? []);
            $item['nome_oficial_conhecido'] = (bool) ($perfilPf['nome_oficial_conhecido'] ?? false);
        }

        return $item;
    }

    /**
     * Classifica um documento digitado como alvo: normaliza dígitos, deriva o tipo e valida DV +
     * máscara. A MÁSCARA é checada ANTES do DV — a contraparte mascarada (prefixo 00000) tem DV
     * inválido de propósito, então `Cnpj::valido` a rejeitaria como "inválido" e o motivo real se
     * perderia. Fonte única de `resolverAlvo` (1-a-1) e `resolverAlvosEmLote` (massa).
     *
     * @return array{documento: ?string, tipo_pessoa: ?string, motivo: ?string}
     */
    private function classificarDocumentoAlvo(string $bruto): array
    {
        $doc = Documento::normalizar($bruto);
        $len = strlen($doc);

        if ($len === 11) {
            return Cpf::valido($doc)
                ? ['documento' => $doc, 'tipo_pessoa' => 'PF', 'motivo' => null]
                : ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'CPF inválido'];
        }

        if ($len === 14) {
            if (app(\App\Services\Clearance\CnpjMascaradoResolver::class)->estaMascarado($doc)) {
                return ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'Documento mascarado'];
            }

            return Cnpj::valido($doc)
                ? ['documento' => $doc, 'tipo_pessoa' => 'PJ', 'motivo' => null]
                : ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'CNPJ inválido'];
        }

        return ['documento' => null, 'tipo_pessoa' => null, 'motivo' => 'Nem CPF (11) nem CNPJ (14 dígitos)'];
    }

    /** Resposta padrão para alvo que já existe (participante ou cliente) — Fluxo B. */
    private function respostaAlvoExistente(\Illuminate\Database\Eloquent\Model $alvo, string $tipo, string $documento, string $tipoPessoa): JsonResponse
    {
        $nome = trim((string) ($alvo->razao_social ?? '')) ?: (trim((string) ($alvo->nome ?? '')) ?: null);

        return response()->json([
            'success' => true,
            'status' => 'existente',
            'tipo' => $tipo,
            'id' => $alvo->id,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
            // Mesmo motivo da lista: o card do alvo pré-preenche o escopo com o cadastro.
            'uf' => trim((string) ($alvo->uf ?? '')) ?: null,
            'municipio' => trim((string) ($alvo->municipio ?? '')) ?: null,
            'is_empresa_propria' => $tipo === 'cliente' ? (bool) ($alvo->is_empresa_propria ?? false) : false,
        ]);
    }

    /** Participante tem movimento real (nota fiscal vinculada)? Espelha a regra da invariante. */
    private function participanteTemMovimento(int $participanteId): bool
    {
        return EfdNota::where('participante_id', $participanteId)->exists()
            || XmlNota::where('emit_participante_id', $participanteId)->exists()
            || XmlNota::where('dest_participante_id', $participanteId)->exists();
    }

    /**
     * F5 — Guarda LGPD na criação de alvo PF: cadastrar uma pessoa física é tratamento de DADO
     * PESSOAL, então exige declaração de finalidade (mesma trava das fontes sensíveis). PJ (dado
     * empresarial) não exige. Retorna 422 se PF sem finalidade mínima; null se ok.
     * docs/plataforma/camada-consultas/criar-alvo-avulso.md F5.
     */
    private function guardFinalidadePf(string $tipoPessoa, string $finalidade): ?JsonResponse
    {
        if ($tipoPessoa !== 'PF') {
            return null;
        }

        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        if (mb_strlen($finalidade) < $min) {
            return response()->json([
                'success' => false,
                'error' => "Cadastrar uma pessoa física exige declaração de finalidade (mínimo {$min} caracteres), "
                    .'base legal LGPD para o tratamento do dado pessoal.',
                'requer_finalidade_pf' => true,
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return null;
    }

    /**
     * Guarda no cadastro um documento que uma consulta DESCOBRIU (hoje: o CPF de um candidato da
     * `busca_cpf_por_nome`). Nunca executa consulta e nunca cobra — cria a ficha e para.
     *
     * 🔴 **A finalidade de LGPD é a do LOTE, lida do banco.** O documento é de um terceiro que não
     * pediu nada, e a única declaração legítima sobre ele é a que o usuário escreveu para comprar a
     * fonte sensível que o produziu (`consulta_lotes.sensivel_finalidade`). Aceitar um texto do
     * payload deixaria a trilha do cadastro dizer uma coisa e a da consulta outra, sobre o mesmo
     * tratamento — e a segunda é a que tem carimbo de tempo do momento em que o dado foi obtido.
     * Sem finalidade no lote (fonte não sensível, ou lote anterior à trilha), a rota recusa e a tela
     * manda cadastrar pelo fluxo normal, que pede a declaração na hora.
     *
     * 🔴 **O documento tem de ter sido NOMEADO por este resultado** ({@see DocumentosNomeados}).
     * Sem esse guard a rota vira um cadastrador genérico de CPF que empresta a finalidade de um lote
     * qualquer: bastaria trocar o número no corpo do POST para carimbar qualquer pessoa com uma
     * declaração escrita para outra.
     *
     * ⚠️ **Não decide identidade.** Homônimo é o caso normal da fonte de origem; guardar é arquivar
     * a pessoa, não afirmar que ela é a procurada. Por isso o papel é `INVESTIGADO` e o alvo do
     * resultado não é tocado — nenhum vínculo de "é este" é criado em lugar nenhum.
     */
    /** Desfaz o titular salvo sozinho por ESTE resultado — docs/produtos/consulta-cnpj/titular-automatico.md */
    public function desfazerTitularAutomatico(Request $request, int $resultado): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $p = Participante::where('user_id', $user->id)->whereKey((int) $request->input('participante_id'))->first();
        $linha = ConsultaResultado::with(['participante', 'cliente'])->find($resultado);
        $dono = $linha?->participante ?: $linha?->cliente;

        if (! $p || ! $dono || (int) $dono->user_id !== (int) $user->id) {
            return response()->json(['success' => false, 'error' => 'Não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $ref = (array) $p->origem_ref;
        if (($ref['automatico'] ?? false) !== true || (int) ($ref['resultado_id'] ?? 0) !== (int) $linha->id) {
            return response()->json(['success' => false, 'error' => 'Esta pessoa não foi guardada automaticamente por esta consulta.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Apagar cascateia vigilância, grupo e fila de lote, e solta processo, certidão, bem e
        // alerta (SET NULL) — qualquer uso desses torna o desfazer uma perda silenciosa.
        $usado = ConsultaResultado::where('participante_id', $p->id)->exists()
            || MonitoramentoAssinatura::where('participante_id', $p->id)->exists()
            || $this->participanteTemMovimento($p->id)
            || collect(['processos', 'vigilancias_parte', 'participantes_grupos_pivot', 'consulta_lote_participantes',
                'certidoes', 'certidao_pedidos', 'bens_encontrados', 'alertas'])
                ->contains(fn (string $tabela) => \Illuminate\Support\Facades\DB::table($tabela)->where('participante_id', $p->id)->exists());
        if ($usado) {
            return response()->json(['success' => false, 'error' => 'Não dá para desfazer: esta pessoa já tem consultas, notas ou monitoramento. Você pode editar a ficha.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $p->delete();

        return response()->json(['success' => true, 'removido' => true]);
    }

    public function guardarDocumentoDoResultado(Request $request, int $resultado): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            'associacao' => 'required|string|'.VinculoParticipante::regraValidacao(),
            'cliente_id' => 'nullable|integer|exists:clientes,id',
        ]);

        // Escopo de CONTA no WHERE, nunca depois: `consulta_resultados` não tem `user_id`, então a
        // dona é a ficha do alvo — a mesma leitura que o presenter faz para o cruzamento.
        $linha = ConsultaResultado::with(['participante', 'cliente', 'lote'])->find($resultado);
        $alvo = $linha?->participante ?: $linha?->cliente;

        if (! $linha || ! $alvo || (int) $alvo->user_id !== (int) $user->id) {
            return response()->json(['success' => false, 'error' => 'Resultado não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'motivo' => $motivoInvalido]
            = $this->classificarDocumentoAlvo($validated['documento']);

        if ($motivoInvalido !== null) {
            return response()->json([
                'success' => false,
                'error' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (! DocumentosNomeados::contem((array) $linha->resultado_dados, $documento)) {
            return response()->json([
                'success' => false,
                'error' => 'Este documento não foi devolvido por esta consulta.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Já é gente do usuário: devolve a ficha existente em vez de duplicar. A invariante é que
        // um documento seja participante OU cliente da conta — nunca os dois, nunca duas vezes.
        if ($cliente = Cliente::where('user_id', $user->id)->where('documento', $documento)->first()) {
            return $this->respostaAlvoExistente($cliente, 'cliente', $documento, $tipoPessoa);
        }

        if ($participante = Participante::where('user_id', $user->id)->where('documento', $documento)->first()) {
            return $this->respostaAlvoExistente($participante, 'participante', $documento, $tipoPessoa);
        }

        $finalidade = trim((string) ($linha->lote?->sensivel_finalidade ?? ''));

        if ($resp = $this->guardFinalidadePf($tipoPessoa, $finalidade)) {
            return $resp;
        }

        $nome = trim((string) ($validated['nome'] ?? '')) ?: null;

        if ($nome === null) {
            return response()->json([
                'success' => false,
                'error' => 'Informe o nome para cadastrar este documento.',
                'campo' => 'nome',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if ($validated['associacao'] === VinculoParticipante::NOVO_CLIENTE) {
            $novoCliente = $this->criarClienteAlvo($user, $tipoPessoa, $documento, $nome, $finalidade);
            $this->aplicarFichaDescoberta($novoCliente, (array) $linha->resultado_dados, $documento, (int) $linha->id);

            return response()->json([
                'success' => true,
                'status' => 'criado',
                'tipo' => 'cliente',
                'id' => $novoCliente->id,
                'documento' => $documento,
                'tipo_pessoa' => $tipoPessoa,
                'nome' => $nome,
            ]);
        }

        if ($validated['associacao'] === VinculoParticipante::PROPRIA) {
            $empresa = $user->empresaPropria();
            if (! $empresa) {
                return response()->json(['success' => false, 'error' => 'Empresa própria não encontrada.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $clienteId = (int) $empresa->id;
        } else {
            $clienteId = (int) ($validated['cliente_id'] ?? 0);
            if ($clienteId <= 0) {
                return response()->json(['success' => false, 'error' => 'Escolha o cliente para associar o participante.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            if (! Cliente::where('user_id', $user->id)->where('id', $clienteId)->exists()) {
                return response()->json(['success' => false, 'error' => 'Cliente não encontrado.'], Response::HTTP_FORBIDDEN);
            }
        }

        $novoParticipante = $this->criarParticipanteAlvo(
            $user,
            $tipoPessoa,
            $documento,
            $nome,
            $clienteId,
            $finalidade,
            // Diligência, sempre: o documento veio de uma busca investigativa, não de nota fiscal
            // nem de processo. Herdar o default do banco funcionaria por acidente.
            PapelParticipante::INVESTIGADO,
        );
        $this->aplicarFichaDescoberta($novoParticipante, (array) $linha->resultado_dados, $documento, (int) $linha->id);

        return response()->json([
            'success' => true,
            'status' => 'criado',
            'tipo' => 'participante',
            'id' => $novoParticipante->id,
            'documento' => $documento,
            'tipo_pessoa' => $tipoPessoa,
            'nome' => $nome,
        ]);
    }

    /**
     * Completa a ficha recém-criada com o que a consulta devolveu além do nome.
     *
     * Só na CRIAÇÃO: ficha que já existia volta como `existente` antes de chegar aqui, e endereço
     * de base agregada nunca sobrescreve o que o usuário já cadastrou. A `descoberta` no
     * `origem_ref` é o que permite, meses depois, saber que aquele endereço veio da linha
     * telefônica X — e não de registro público.
     */
    private function aplicarFichaDescoberta(Cliente|Participante $ficha, array $dados, string $documento, int $resultadoId): void
    {
        \App\Support\Consultas\FichaAlvoDescoberto::aplicarFicha($ficha, $dados, $documento, $resultadoId);
    }

    /**
     * Cria o Cliente de um alvo — a ÚNICA porta de criação de cliente por decisão do usuário.
     *
     * 🔴 Existe como peça única porque três chamadores (promover participante existente, documento
     * novo no picker, CPF descoberto numa consulta) precisam do MESMO conjunto: `origem_ref` com a
     * trilha LGPD, `razao_social` só em PJ e o religamento da raiz da investigação. Cada cópia era
     * uma chance de um cadastro nascer sem a finalidade declarada — que é justamente o campo que
     * torna o tratamento do dado pessoal defensável.
     */
    private function criarClienteAlvo(
        \App\Models\User $user,
        string $tipoPessoa,
        string $documento,
        ?string $nome,
        string $finalidade,
        ?Investigacao $investigacao = null,
    ): Cliente {
        return \Illuminate\Support\Facades\DB::transaction(function () use (
            $user,
            $tipoPessoa,
            $documento,
            $nome,
            $finalidade,
            $investigacao,
        ) {
            $clienteCriado = Cliente::create([
                'user_id' => $user->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $documento,
                'nome' => $nome,
                'razao_social' => $tipoPessoa === 'PJ' ? $nome : null,
                'origem_tipo' => $investigacao ? 'INVESTIGACAO' : 'MANUAL',
                'origem_ref' => $this->origemRefAlvo($tipoPessoa, $finalidade, $investigacao),
                'ativo' => true,
            ]);

            if ($investigacao) {
                $investigacao->forceFill(['alvo_cliente_id' => $clienteCriado->id])->save();
            }

            return $clienteCriado;
        });
    }

    /**
     * Cria o Participante de um alvo. Gêmeo de {@see criarClienteAlvo()}, e pelo mesmo motivo.
     *
     * PF guarda o nome civil em `razao_social`; PJ guarda a razão social digitada, que o
     * `CadastroFonte` enriquece de graça na primeira consulta.
     */
    private function criarParticipanteAlvo(
        \App\Models\User $user,
        string $tipoPessoa,
        string $documento,
        ?string $nome,
        int $clienteId,
        string $finalidade,
        string $papel,
        ?Investigacao $investigacao = null,
    ): Participante {
        // Porta única: o titular automático do job cria pelo mesmo caminho.
        return \App\Support\Consultas\FichaAlvoDescoberto::criarParticipante($user, $tipoPessoa, $documento, $nome, $clienteId, $finalidade, $papel, $investigacao);
    }

    /** origem_ref do alvo criado; em PF grava a trilha LGPD (finalidade declarada + base legal). */
    private function origemRefAlvo(string $tipoPessoa, string $finalidade, ?Investigacao $investigacao = null): array
    {
        return \App\Support\Consultas\FichaAlvoDescoberto::origemRef($tipoPessoa, $finalidade, $investigacao);
    }

    /**
     * Identidade PF já conhecida (durável) de um CPF — prefill dos campos que certas fontes exigem
     * como input (nascimento, filiação, UF nasc., título). Vazio p/ documento não-PF ou desconhecido.
     * docs/plataforma/camada-consultas/criar-alvo-avulso.md F5.
     */
    public function perfilPf(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $documento = Documento::normalizar((string) $request->query('documento', ''));
        if (strlen($documento) !== 11) {
            return response()->json(['success' => true, 'dados_pf' => (object) []]);
        }

        $perfilPf = app(\App\Services\PrivCpfDataService::class);

        return response()->json([
            'success' => true,
            'dados_pf' => (object) $perfilPf->identidadeConhecida($documento),
            // Flag p/ o painel decidir se oferece a verificação do nome oficial (cadastro_pf) junto
            // do antecedentes: já conhecido → reutiliza de graça; null → 1ª vez, paga a verificação.
            'nome_oficial_conhecido' => $perfilPf->nomeOficialConhecido($documento) !== null,
        ]);
    }

    /**
     * Salva (durável) a identidade PF que o usuário está preenchendo na ficha do alvo, sem esperar a
     * execução da consulta — para o prefill (F6) valer já a partir daqui. Idempotente (COALESCE por
     * CPF). Só grava quando há algo preenchido. docs/plataforma/camada-consultas/criar-alvo-avulso.md F6.
     */
    public function perfilPfSalvar(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'documento' => 'required|string|max:20',
            'nome' => 'nullable|string|max:200',
            // Janela civil, não só "antes de hoje": `0002-04-08` é passado e passava reto.
            'birthdate' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de nascimento')],
            'nome_mae' => 'nullable|string|max:200',
            'nome_pai' => 'nullable|string|max:200',
            // TJAL: os dois são exigidos pela tela do tribunal e não existem em fonte nenhuma —
            // são fatos civis que só o cliente informa. `estado_civil` chega como RÓTULO e a fonte
            // o traduz para o código do portal, que muda de tribunal para tribunal.
            'nacionalidade' => 'nullable|string|max:60',
            'estado_civil' => 'nullable|string|max:40',
            // `size:2` aceitava "XX". A UF vai para a origem (recorte territorial do MPT, PRT),
            // e uma sigla inexistente vira chamada FATURADA sem resultado.
            'uf_nascimento' => ['nullable', 'string', \App\Support\Uf::regra()],
            'uf' => ['nullable', 'string', \App\Support\Uf::regra()],
            'titulo_eleitoral' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s.\-]*$/'],
            // A sincronização da ficha principal é escolha visível na tela. Tipo+id são obrigatórios
            // só quando ela está ligada; procurar pelo CPF global poderia atingir cadastro alheio.
            'atualizar_nome_ficha' => 'nullable|boolean',
            'alvo_tipo' => 'nullable|string|in:participante,cliente',
            'alvo_id' => 'nullable|integer|min:1',
        ]);

        $documento = Documento::normalizar((string) $validated['documento']);
        $campos = ['nome', 'birthdate', 'nome_mae', 'nome_pai', 'uf_nascimento', 'uf', 'titulo_eleitoral', 'nacionalidade', 'estado_civil'];
        $temAlgo = collect($campos)->contains(fn ($k) => trim((string) ($validated[$k] ?? '')) !== '');

        if (strlen($documento) !== 11 || ! $temAlgo) {
            return response()->json(['success' => true, 'salvo' => false]);
        }

        $nomeAtualizado = false;
        $nomeFicha = null;
        if ((bool) ($validated['atualizar_nome_ficha'] ?? false)) {
            if (empty($validated['alvo_tipo']) || empty($validated['alvo_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'alvo_id' => 'Informe qual ficha deve receber o nome confirmado.',
                ]);
            }

            $alvo = $this->atualizarNomeAlvoPf->execute(
                (int) Auth::id(),
                (string) $validated['alvo_tipo'],
                (int) $validated['alvo_id'],
                $documento,
                (string) ($validated['nome'] ?? ''),
            );
            $nomeAtualizado = true;
            $nomeFicha = $alvo instanceof Participante
                ? (string) $alvo->razao_social
                : (string) $alvo->nome;
        }

        app(\App\Services\PrivCpfDataService::class)->lembrarIdentidade($documento, $validated);

        return response()->json([
            'success' => true,
            'salvo' => true,
            'nome_atualizado' => $nomeAtualizado,
            'nome_ficha' => $nomeFicha,
        ]);
    }

    /**
     * Corrige o CPF de um alvo recém-criado pelo modal, antes da primeira consulta. A ação recusa
     * qualquer cadastro com proveniência externa, duplicidade ou histórico: documento corrigido
     * não pode transformar resultado antigo de uma pessoa em resultado de outra.
     */
    public function corrigirDocumentoAlvoPf(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'alvo_tipo' => 'required|string|in:participante,cliente',
            'alvo_id' => 'required|integer|min:1',
            'documento_atual' => 'required|string|max:20',
            'novo_documento' => 'required|string|max:20',
            'confirmado' => 'accepted',
        ]);

        $resultado = $this->corrigirDocumentoAlvoPf->execute(
            (int) Auth::id(),
            (string) $validated['alvo_tipo'],
            (int) $validated['alvo_id'],
            (string) $validated['documento_atual'],
            (string) $validated['novo_documento'],
        );

        $alvo = $resultado['alvo'];

        return response()->json([
            'success' => true,
            'documento_anterior' => $resultado['documento_anterior'],
            'documento' => $resultado['documento'],
            'tipo' => $validated['alvo_tipo'],
            'id' => $alvo->getKey(),
            'nome' => $alvo instanceof Participante
                ? (string) $alvo->razao_social
                : (string) $alvo->nome,
            'message' => 'CPF corrigido. Os dados de pesquisa foram recarregados para o documento correto.',
        ]);
    }

    /**
     * Executa lote AVULSO por fontes (à la carte, vertical advocacia): sem plano — a seleção
     * explícita de fontes define escopo, etapas (dinâmicas por grupo) e preço (R$ por fonte,
     * CatalogoFontesAvulsas). Reusa o motor inteiro: ProcessarConsultaJob recebe
     * consultasIncluidas = atributosDe(seleção) e deriva as mesmas fontes de volta; estorno
     * usa o PREÇO cobrado via precosVenda. O cadastro grátis é incluído automaticamente apenas
     * para PJ; cadastro PF é pago e precisa ser selecionado explicitamente.
     */
    public function executarFontes(Request $request): JsonResponse
    {
        if (! $request->has('pedido_busca') && Auth::check()
            && in_array(\App\Support\Api\PrecoBuscaNacional::CHAVE_COTA, (array) $request->input('fontes', []), true)) {
            return $this->executarComBuscaNacional($request);
        }
        if (! $request->has('pedido_busca') || ! Auth::check()) {
            return $this->executarFontesUmaVez($request);
        }
        $request->validate(['pedido_busca' => 'required|uuid', 'tab_id' => 'required|same:pedido_busca']);
        $payload = $request->except(['_token']);
        ksort($payload);
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $hash) {
            // A trava cobre também a ausência do lote: duas primeiras tentativas não debitam juntas.
            \App\Models\User::whereKey(Auth::id())->lockForUpdate()->firstOrFail();
            $lote = \App\Models\ConsultaLote::where('user_id', Auth::id())
                ->where('tab_id', $request->input('pedido_busca'))->first();
            if ($lote) {
                $pedido = $lote->resultado_resumo['pedido_busca'] ?? [];
                if (($pedido['hash'] ?? null) !== $hash || ! isset($pedido['resposta'])) {
                    return response()->json(['success' => false, 'error' => 'Este pedido já foi registrado. Confira a busca existente antes de iniciar outra.',
                        'consulta_lote_id' => $lote->id], 409);
                }

                return response()->json($pedido['resposta'])->header('Idempotent-Replayed', 'true');
            }
            $resposta = $this->executarFontesUmaVez($request);
            $dados = $resposta->getData(true);
            if (($dados['success'] ?? false) && isset($dados['consulta_lote_id'])) {
                $lote = \App\Models\ConsultaLote::where('user_id', Auth::id())->findOrFail($dados['consulta_lote_id']);
                $resumo = $lote->resultado_resumo ?? [];
                $cobertura = [];
                foreach ((array) $lote->fontes_selecionadas as $chave) {
                    $prova = config('varredura_judicial.fontes.'.$chave);
                    $fonte = app(\App\Services\Consultas\FonteRegistry::class)->get($chave);
                    if (is_array($prova) && $fonte instanceof \App\Services\Consultas\Contracts\FonteProcessual) {
                        $cobertura[$chave] = ['limite' => $prova['limite'],
                            'tribunais' => $fonte->tribunaisAtendidos(), 'graus' => $fonte->grausAtendidos()];
                    }
                }
                $resumo['pedido_busca'] = ['hash' => $hash, 'resposta' => $dados, 'cobertura' => $cobertura];
                $lote->update(['resultado_resumo' => $resumo]);
            }

            return $resposta;
        });
    }

    /**
     * Busca Processual Nacional marcada como card comum no catálogo (19/11/2026). Ela não é fonte
     * do catálogo: sai do `fontes[]`, o resto segue o lote de sempre e, para cada alvo, a busca
     * nacional é disparada pelo motor próprio ({@see \App\Services\Investigacao\DispararBuscaNacionalWeb}),
     * que cobra o preço único e cai no histórico. Alvo que nenhum tribunal atende não é cobrado.
     */
    private function executarComBuscaNacional(Request $request): JsonResponse
    {
        $user = Auth::user();
        $chaveBusca = \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA;
        if (! $user->podeBuscaNacional()) {
            return response()->json(['success' => false, 'error' => 'Busca processual nacional indisponível para esta conta.'], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validate([
            'participante_ids' => 'nullable|array|max:1000',
            'participante_ids.*' => 'integer',
            'cliente_ids' => 'nullable|array|max:1000',
            'cliente_ids.*' => 'integer',
            'finalidade_sensivel' => 'nullable|string|max:2000',
            'frequencia' => 'nullable|string|max:20',
        ]);

        if (\App\Support\FrequenciaMonitoramento::repete((string) ($validated['frequencia'] ?? \App\Support\FrequenciaMonitoramento::UMA_VEZ))) {
            return response()->json([
                'success' => false,
                'error' => 'A busca processual nacional não entra em monitoramento recorrente. Desmarque-a para contratar a repetição.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $finalidade = trim((string) ($validated['finalidade_sensivel'] ?? ''));
        $min = (int) config('advocacia.sensivel.finalidade_min', 10);
        if (mb_strlen($finalidade) < $min) {
            return response()->json([
                'success' => false,
                'error' => "Consulta a dado sensível exige declaração de finalidade (mínimo {$min} caracteres) "
                    .'para o exercício regular de direitos (LGPD art. 11).',
                'requer_finalidade_sensivel' => true,
                'base_legal' => config('advocacia.sensivel.base_legal'),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Alvos da busca: os MESMOS do lote, lidos do banco do usuário (nunca do payload).
        $alvos = Participante::where('user_id', $user->id)
            ->whereIn('id', array_values(array_unique($validated['participante_ids'] ?? [])))
            ->pluck('documento')
            ->map(fn ($doc) => ['documento' => (string) $doc, 'cliente_id' => null])
            ->concat(\App\Models\Cliente::where('user_id', $user->id)
                ->whereIn('id', array_values(array_unique($validated['cliente_ids'] ?? [])))
                ->get(['id', 'documento'])
                ->map(fn ($c) => ['documento' => (string) $c->documento, 'cliente_id' => (int) $c->id]))
            ->filter(fn (array $a) => trim($a['documento']) !== '')
            ->values();

        if ($alvos->isEmpty()) {
            return response()->json([
                'success' => false,
                'error' => 'Selecione ao menos um alvo com CPF ou CNPJ para a busca processual nacional.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (($recusa = $this->recusaPorTetoDeBuscas($user, $alvos->count())) !== null) {
            return $recusa;
        }

        $restantes = array_values(array_diff((array) $request->input('fontes', []), [$chaveBusca]));
        $dados = null;
        $status = Response::HTTP_OK;
        if ($restantes !== []) {
            $request->merge(['fontes' => $restantes]);
            $resposta = $this->executarFontesUmaVez($request);
            $dados = $resposta->getData(true);
            if (! ($dados['success'] ?? false)) {
                return $resposta;
            }
            $status = $resposta->status();
        }

        $disparador = app(\App\Services\Investigacao\DispararBuscaNacionalWeb::class);
        $lotes = [];
        $falhas = [];
        foreach ($alvos as $alvo) {
            ['documento' => $documento, 'tipo_pessoa' => $tipoPessoa, 'motivo' => $motivo]
                = $this->classificarDocumentoAlvo($alvo['documento']);
            if ($motivo !== null) {
                $falhas[] = 'documento inválido';

                continue;
            }
            try {
                // Requisição limpa: o alvo da busca nacional não herda campos do lote comum.
                $lotes[] = $disparador->disparar(
                    $user, new Request(['cpf_cnpj' => $documento]), $documento, $tipoPessoa,
                    $alvo['cliente_id'], $finalidade, 'consultas',
                )->id;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
                $falhas[] = $e->getMessage();
            } catch (\App\Services\Consultas\Exceptions\SaldoInsuficiente) {
                $falhas[] = 'saldo insuficiente.';
            } catch (\Illuminate\Validation\ValidationException $e) {
                $falhas[] = collect($e->errors())->flatten()->first() ?? 'dados inválidos.';
            } catch (\Throwable $e) {
                report($e);
                $falhas[] = 'falha ao iniciar.';
            }
        }

        $aviso = $falhas === [] ? null
            : 'Busca processual nacional não iniciada em '.count($falhas).' alvo(s): '.implode(' ', array_unique($falhas));

        if ($dados !== null) {
            $dados['busca_nacional_lote_ids'] = $lotes;
            if ($aviso !== null) {
                $dados['aviso'] = $aviso;
            }

            return response()->json($dados, $status);
        }

        if ($lotes === []) {
            return response()->json(['success' => false, 'error' => $aviso ?? 'Não foi possível iniciar a busca processual nacional.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json([
            'success' => true,
            'consulta_lote_id' => $lotes[0],
            'busca_nacional_lote_ids' => $lotes,
            'aviso' => $aviso,
            'redirect_url' => count($lotes) === 1
                ? route('app.consulta.lote.show', ['id' => $lotes[0]])
                : route('app.consulta.historico'),
        ]);
    }

    private function executarFontesUmaVez(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

        $validated = $request->validate([
            'participante_ids' => 'nullable|array|max:1000',
            'participante_ids.*' => 'integer|exists:participantes,id',
            'cliente_ids' => 'nullable|array|max:1000',
            'cliente_ids.*' => 'integer|exists:clientes,id',
            'fontes' => 'required|array|min:1|max:'.self::MAX_FONTES_POR_CONSULTA,
            'fontes.*' => 'string|max:40',
            'cliente_id' => 'nullable|integer|exists:clientes,id',
            'tab_id' => 'required|string|max:36',
            'finalidade_sensivel' => 'nullable|string|max:2000',
            // Etapa 3 da tela: `uma_vez` (default) roda o lote e acabou; qualquer outra contrata a
            // repetição no MESMO POST. Ver `App\Actions\Monitoramento\ContratarRecorrencia`.
            'fluxo' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['alvos', 'monitoramento'])],
            'frequencia' => ['nullable', 'string', \Illuminate\Validation\Rule::in(
                $request->input('fluxo') === 'alvos'
                    ? [\App\Support\FrequenciaMonitoramento::UMA_VEZ]
                    : \App\Support\FrequenciaMonitoramento::chaves()
            )],
            'dados_pf' => 'nullable|array|max:1000',
            'dados_pf.*.tipo' => 'required_with:dados_pf|string|in:participante,cliente',
            'dados_pf.*.id' => 'required_with:dados_pf|integer',
            'dados_pf.*.documento' => 'nullable|string|max:20',
            'dados_pf.*.preconsulta_token' => 'nullable|string|size:64|alpha_num:ascii',
            'dados_pf.*.nome' => 'nullable|string|max:200',
            // Data parcial do `<input type="date">` (ano ainda sendo digitado) chegava aqui como
            // `0002-04-08`, era guardada no perfil durável e voltava `608` FATURADO da origem.
            'dados_pf.*.birthdate' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de nascimento')],
            // Abertura da PJ, exigida pelo BCB Valores a Receber. NÃO é campo de formulário: a
            // tela preenche com o que a RFB publica de graça (minhareceita), porque o cadastro
            // local só ganha a data depois de uma consulta cadastral. Sem este canal, a fonte
            // ficava INDISPONÍVEL para todo CNPJ nunca consultado — e o canvas, que já tem a
            // ficha pública na mão, não tinha por onde entregar o dado.
            'dados_pf.*.data_inicio_atividade' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de abertura da empresa')],
            'dados_pf.*.nome_mae' => 'nullable|string|max:200',
            'dados_pf.*.nome_pai' => 'nullable|string|max:200',
            'dados_pf.*.nacionalidade' => 'nullable|string|max:60',
            'dados_pf.*.estado_civil' => 'nullable|string|max:40',
            // UF real, não dois caracteres quaisquer: sigla inexistente chega ao provedor e volta
            // FATURADA. Vale para todas as fontes com recorte territorial (MPT/PRT, CND estadual).
            'dados_pf.*.uf_nascimento' => ['nullable', 'string', \App\Support\Uf::regra()],
            'dados_pf.*.uf' => ['nullable', 'string', \App\Support\Uf::regra('UF da consulta')],
            'dados_pf.*.cnd_estadual_ufs' => 'sometimes|array|min:1|max:27',
            'dados_pf.*.cnd_estadual_ufs.*' => ['required', 'string', \App\Support\Uf::regra()],
            'total_confirmado' => 'nullable|numeric|min:0',
            // Município ESCOLHIDO para a consulta (não o do cadastro): é ele que resolve o slug da
            // CND Municipal, a comarca do TJ e a regional do TRT (capital paulista é TRT2, interior
            // é TRT15). Mesma regex dos outros municípios — dígito aqui é erro de digitação, e
            // grafia estranha vira 606/607 FATURADO na origem.
            'dados_pf.*.municipio' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            // COMARCA escolhida para a certidão do TJMG — campo próprio, e não o município acima:
            // uma comarca cobre vários municípios, e a certidão vale só para a comarca pedida.
            // Validada contra o rol (`ComarcaTjmg::regra`) para o erro cair no campo, e não virar
            // uma fonte que some da lista sem explicação.
            'dados_pf.*.comarca' => ['nullable', 'string', 'max:80', \App\Support\ComarcaTjmg::regra()],
            // Certidão de IPTU do imóvel: cidade só da LISTA das abertas (rascunho com cidade que
            // fechou depois cai aqui, antes de cobrar) e a inscrição como está no carnê.
            'dados_pf.*.imovel_prefeitura' => ['nullable', 'string', 'max:60', \Illuminate\Validation\Rule::in(\App\Support\Consultas\CidadesImovel::valores())],
            'dados_pf.*.inscricao_imobiliaria' => ['nullable', 'string', 'max:40', 'regex:/^[\pL\d.\s\-–—\/]+$/u'],
            // AVCB do imóvel: endereço DIGITADO. O número vai à busca da PM como está: letra ou
            // "s/n" não acha nada e custa o captcha, então só dígitos.
            'dados_pf.*.imovel_logradouro' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\d\s.\'\-\/ºª°]+$/u'],
            'dados_pf.*.imovel_numero' => ['nullable', 'string', 'max:6', 'regex:/^\d{1,6}$/'],
            'dados_pf.*.imovel_cidade' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            'dados_pf.*.titulo_eleitoral' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s.\-]*$/'],
            // Atestado de antecedentes da SSP-SP: gênero (a origem só tem os dois valores) e o
            // DOCUMENTO DE IDENTIDADE, em um dos dois ramos — RG + dígito + expedição, ou a data de
            // expedição da CIN (o documento que usa o número do CPF). Não é dado derivável do CPF;
            // ver AntecedentesSpFonte::aplicavelPara().
            'dados_pf.*.genero' => 'nullable|string|in:MASCULINO,FEMININO',
            'dados_pf.*.rg' => 'nullable|string|max:20',
            // 🔴 Sem esta linha o campo chegava e o `validate()` o DESCARTAVA em silêncio: as 11
            // certidões do TJRS e as 9 do TJBA exigem `orgao_expedidor` e ficavam INDISPONÍVEL
            // para todo CPF. A origem exige de verdade — medido: sem ele o TJRS recusa.
            'dados_pf.*.orgao_expedidor' => 'nullable|string|max:20',
            'dados_pf.*.uf_rg' => ['nullable', 'string', \App\Support\Uf::regra('UF do RG')],
            'dados_pf.*.rg_digito' => 'nullable|string|max:2',
            'dados_pf.*.rg_expedicao' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de expedição do RG')],
            'dados_pf.*.cin_expedicao' => ['nullable', 'string', \App\Support\DataInformada::regra('Data de expedição da CIN')],
            'dados_pf.*.ano' => 'nullable|integer|min:1900|max:'.now()->year,
            // SQL do imóvel (Prefeitura de São Paulo): 11 dígitos, aceito com ou sem máscara.
            'dados_pf.*.sql' => 'nullable|string|max:20',
            // Certidão de Obra: o CNO tem 12 dígitos e DV próprio, conferido pela `CndObraFonte`
            // (`App\Support\Cno`) antes de qualquer corrida de robô. Aqui só a FORMA — 16 cabe a
            // máscara `00.000.00000/00`. A aferição é opcional e tem padrão `000`.
            'dados_pf.*.cno' => 'nullable|string|max:16',
            'dados_pf.*.afericao' => ['nullable', 'string', 'max:3', 'regex:/^\d{1,3}$/'],
            // Identificadores de imóvel RURAL: CIB/NIRF (Receita Federal) e CAR (ambiental).
            // Formato fechado: alfanumérico com separadores. A máscara da tela já entrega assim, mas
            // o POST é chamável direto — e caractere estranho aqui vira 606/607 FATURADO.
            'dados_pf.*.cib' => ['nullable', 'string', 'max:30', self::REGEX_CODIGO_IMOVEL],
            'dados_pf.*.nirf' => ['nullable', 'string', 'max:30', self::REGEX_CODIGO_IMOVEL],
            'dados_pf.*.car' => ['nullable', 'string', 'max:60', self::REGEX_CODIGO_IMOVEL],
            // Trio obrigatório do CCIR/SNCR (o endpoint endereça o imóvel, não o titular).
            'dados_pf.*.codigo_imovel' => ['nullable', 'string', 'max:30', self::REGEX_CODIGO_IMOVEL],
            // `size:2` aceitava "XX": UF inexistente chega ao provedor e volta FATURADA.
            'dados_pf.*.uf_sede' => ['nullable', 'string', \App\Support\Uf::regra('UF da sede do imóvel')],
            'dados_pf.*.municipio_sede' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            // Visualização de matrícula (RI Digital/ONR). `imovel_cartorio` é INTEIRO por contrato
            // (1 = 1º RI); município e UF são os do CARTÓRIO, não os do imóvel.
            'dados_pf.*.imovel_matricula' => ['nullable', 'string', 'max:40', self::REGEX_CODIGO_IMOVEL],
            // Só dígitos e nunca zero: "01º" ou "1º RI" viram 607 FATURADO na origem.
            'dados_pf.*.imovel_cartorio' => ['nullable', 'string', 'max:3', 'regex:/^[1-9]\d{0,2}$/'],
            'dados_pf.*.imovel_municipio' => ['nullable', 'string', 'max:80', self::REGEX_MUNICIPIO],
            'dados_pf.*.imovel_uf' => ['nullable', 'string', \App\Support\Uf::regra('UF do cartório')],
            // UUID da parcela SIGEF. Vem do dossiê de bens (nunca digitado) e é o que torna o
            // `sigef_detalhes_parcela` aplicável — sem ele a fonte cai em INDISPONIVEL.
            'dados_pf.*.parcela_codigo' => ['nullable', 'string', 'max:60', self::REGEX_PARCELA_CODIGO],
            // JUCESP. `nire` é o que torna `jucesp_documentos` aplicável e `registro` o que
            // torna `jucesp_documento` aplicável — sem eles a fonte cai em INDISPONIVEL.
            'dados_pf.*.nire' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.\\-\\/ ]+$/'],
            'dados_pf.*.registro' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\\-\\/ ]+$/'],
            // Placa do veículo: é o que torna a `confirmacao_veicular` aplicável.
            'dados_pf.*.placa' => ['nullable', 'string', 'max:8', self::REGEX_PLACA],
            // Nome pesquisado: é o que torna a `busca_cpf_por_nome` aplicável. Sem ele a fonte cai
            // em INDISPONIVEL — o lote cobra, o job pula e estorna.
            'dados_pf.*.nome_busca' => ['nullable', 'string', 'max:120', self::REGEX_NOME_BUSCA],
            // Contato pesquisado: é o que torna `titular_telefone` / `titular_email` aplicáveis.
            'dados_pf.*.telefone' => ['nullable', 'string', 'max:13', self::REGEX_TELEFONE_BUSCA],
            'dados_pf.*.email' => ['nullable', 'string', 'max:120', 'email:rfc'],
        ], [
            ...$this->mensagensSelecaoFontes($request),
            'dados_pf.*.imovel_cartorio.regex' => 'Informe o cartório como número (1 para 1º RI).',
            'dados_pf.*.imovel_municipio.regex' => 'Município do cartório: use apenas letras.',
            'dados_pf.*.municipio_sede.regex' => 'Município da sede: use apenas letras.',
        ]);

        $fontesSelecionadas = array_values(array_unique($validated['fontes']));
        \App\Support\Consultas\CndEstadualAdministrativa::validarEntrada($request, $fontesSelecionadas);
        $invalidas = array_diff($fontesSelecionadas, $catalogo->chavesDisponiveis(userId: Auth::id()));
        if ($invalidas !== []) {
            return response()->json([
                'success' => false,
                'error' => 'Fontes indisponíveis para consulta avulsa: '.implode(', ', $invalidas),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Safeguard LGPD: fonte sensível (antecedentes/mandado) exige declaração de finalidade.
        // A base legal é do sistema (art. 11, II, d — exercício regular de direitos); a finalidade
        // é declarada pelo advogado e persistida na trilha de auditoria (consulta_lotes).
        $finalidadeSensivel = null;
        if ($catalogo->selecaoTemSensivel($fontesSelecionadas)) {
            $finalidadeSensivel = trim((string) ($validated['finalidade_sensivel'] ?? ''));
            $min = (int) config('advocacia.sensivel.finalidade_min', 10);
            if (mb_strlen($finalidadeSensivel) < $min) {
                return response()->json([
                    'success' => false,
                    'error' => "Consulta a dado sensível exige declaração de finalidade (mínimo {$min} caracteres) "
                        .'para o exercício regular de direitos (LGPD art. 11).',
                    'requer_finalidade_sensivel' => true,
                    'base_legal' => config('advocacia.sensivel.base_legal'),
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Recorrência escolhida na etapa 3. `null` = consulta avulsa de sempre (o caminho da
        // maioria dos lotes), e é o default: recorrência é opt-in explícito, nunca herdada.
        $frequencia = (string) ($validated['frequencia'] ?? \App\Support\FrequenciaMonitoramento::UMA_VEZ);
        $frequenciaDias = \App\Support\FrequenciaMonitoramento::repete($frequencia)
            ? \App\Support\FrequenciaMonitoramento::dias($frequencia)
            : null;

        // O teto de cadência é do PLANO do usuário (`frequenciaMinimaMonitoramento`). A tela já
        // desabilita o radio, mas o POST é chamável direto — e cadência abaixo do teto viraria
        // débito recorrente que o plano não vendeu.
        if ($frequenciaDias !== null) {
            $freqMin = $this->entitlements->frequenciaMinimaMonitoramento($user);
            if ($frequenciaDias < $freqMin) {
                return response()->json([
                    'success' => false,
                    'error' => "Seu plano permite monitorar no máximo a cada {$freqMin} dias. "
                        .'Escolha uma frequência menor ou faça upgrade.',
                ], Response::HTTP_FORBIDDEN);
            }
        }

        $participanteIds = array_values(array_unique($validated['participante_ids'] ?? []));
        $clienteIds = array_values(array_unique($validated['cliente_ids'] ?? []));

        if (empty($participanteIds) && empty($clienteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Selecione ao menos um participante ou cliente para consultar.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Ownership + documento de alvo (CPF ou CNPJ). A validade do CPF é checada abaixo antes
        // de qualquer débito; CNPJ mantém o comportamento histórico (14 dígitos).
        $participantes = Participante::where('user_id', $user->id)
            ->whereIn('id', $participanteIds)
            ->whereRaw(Documento::sqlEhDocumento('documento'))
            ->get(['id', 'documento', 'razao_social', 'uf', 'municipio', 'crt', 'data_inicio_atividade']);

        if ($participantes->count() !== count($participanteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Alguns participantes selecionados são inválidos para consulta.',
            ], Response::HTTP_FORBIDDEN);
        }

        $clientes = \App\Models\Cliente::where('user_id', $user->id)
            ->whereIn('id', $clienteIds)
            ->whereRaw(Documento::sqlEhDocumento('documento'))
            ->get([
                'id', 'documento', 'nome', 'razao_social', 'tipo_pessoa', 'uf', 'municipio',
                'data_inicio_atividade',
            ]);

        if ($clientes->count() !== count($clienteIds)) {
            return response()->json([
                'success' => false,
                'error' => 'Alguns clientes selecionados são inválidos (CPF/CNPJ ausente) para consulta.',
            ], Response::HTTP_FORBIDDEN);
        }

        $dadosPfPorAlvo = collect($validated['dados_pf'] ?? [])->keyBy(
            fn (array $dados) => $dados['tipo'].':'.$dados['id'],
        );
        $perfilPf = app(\App\Services\PrivCpfDataService::class);
        // 🔴 Identidade PF durável (perfil por CPF) dos alvos deste lote, numa query só. É o
        // FALLBACK do que o POST não trouxe. Quem desconta requisito já conhecido do formulário é a
        // tela — o canvas de investigação tira do drawer o campo que o perfil responde
        // (`InvestigacaoController::requisitosFaltantes`) — e, sem esta releitura aqui, o lote
        // chegava sem `birthdate` e a matriz reprovava a `cadastro_pf` com "precisa de:
        // Nascimento", pedindo na origem exatamente o dado que a tela, com razão, não pediu.
        $identidadesPf = $perfilPf->identidadesConhecidas(
            $participantes->pluck('documento')->concat($clientes->pluck('documento'))->all(),
        );
        // Municípios ESCOLHIDOS que não existem na UF (lista do IBGE). Recolhidos dentro do
        // `$montarAlvo` e recusados logo depois, antes de qualquer cobrança.
        $municipiosInvalidos = [];
        // Município escolhido para alvo cujo cadastro não tinha município: gravado depois da
        // validação, para a próxima consulta já vir preenchida.
        $municipiosParaCadastro = [];
        $montarAlvo = function ($registro, string $tipo) use ($dadosPfPorAlvo, $identidadesPf, &$municipiosInvalidos, &$municipiosParaCadastro): array {
            $documento = Documento::normalizar((string) $registro->documento);
            $tipoPessoa = strlen($documento) === 11 ? 'PF' : 'PJ';
            $dadosPf = (array) ($dadosPfPorAlvo->get($tipo.':'.$registro->id) ?? []);

            // Município da consulta: escolhido da lista do IBGE na tela, conferido aqui porque o
            // POST é chamável direto. Grafia fora da lista vira o par UF + cidade que a origem não
            // conhece — INDISPONÍVEL na CND Municipal, e na CEAT de SP a cidade desconhecida cai
            // no interior (TRT15) e a certidão sai da regional errada (lote 748, 2026-09-24).
            // O município do CADASTRO passa como está: a Receita grava nomes antigos ("MOJI
            // MIRIM") e a tela pré-preenche o campo com eles; recusar travaria quem nem tocou nele.
            $municipioEscolhido = trim((string) ($dadosPf['municipio'] ?? ''));
            $ufEscolhida = \App\Support\EscopoConsulta::resolver($dadosPf['uf'] ?? null, $registro->uf ?? null, true);
            if ($municipioEscolhido !== '' && $ufEscolhida !== null
                && ! \App\Support\MunicipiosIbge::mesmoNome($municipioEscolhido, (string) ($registro->municipio ?? ''))
                && \App\Support\MunicipiosIbge::daUf($ufEscolhida) !== []) {
                $canonico = \App\Support\MunicipiosIbge::canonico($ufEscolhida, $municipioEscolhido);
                if ($canonico === null) {
                    $municipiosInvalidos[] = "{$municipioEscolhido}/{$ufEscolhida}";
                } else {
                    $dadosPf['municipio'] = $canonico;

                    // Só preenche LACUNA, e só na UF do próprio cadastro (ou sem UF): município de
                    // SP colado num cadastro do RJ seria endereço inventado.
                    $ufCadastro = strtoupper(trim((string) ($registro->uf ?? '')));
                    if (trim((string) ($registro->municipio ?? '')) === ''
                        && ($ufCadastro === '' || $ufCadastro === $ufEscolhida)) {
                        $municipiosParaCadastro[] = [$tipo, (int) $registro->id, $ufEscolhida, $canonico];
                    }
                }
            }
            $razaoSocial = trim((string) ($registro->razao_social ?? ''));
            $nomeCadastro = trim((string) ($registro->nome ?? ''));
            $nomeBase = $razaoSocial !== '' ? $razaoSocial : ($nomeCadastro !== '' ? $nomeCadastro : null);
            $nome = trim((string) ($dadosPf['nome'] ?? $nomeBase ?? ''));
            $identidade = $tipoPessoa === 'PF'
                ? (array) ($identidadesPf[$documento]['dados_pf'] ?? [])
                : [];
            // Nome civil oficial (RFB) já resolvido vence: é o que o antecedentes exige EXATO, então
            // usá-lo evita o 608 billable mesmo quando o cadastro_pf não está neste lote. O
            // `nome` da identidade JÁ É o oficial quando ele existe (ver `identidadeDaLinha`);
            // a flag é o que separa "oficial resolvido" de "nome do cadastro local".
            if ($tipoPessoa === 'PF' && ($identidadesPf[$documento]['nome_oficial_conhecido'] ?? false)) {
                $nome = (string) ($identidade['nome'] ?? $nome);
            }
            // Campo de IDENTIDADE: o que o POST mandou vence; vazio cai no perfil durável. `uf`
            // fica FORA de propósito — lá ela é escopo da consulta (escolha do usuário nesta tela),
            // não atributo da pessoa, e o perfil sobrescrevê-la mudaria onde a consulta é feita.
            $daIdentidade = fn (string $campo): string => trim((string) ($dadosPf[$campo] ?? '')) !== ''
                ? (string) $dadosPf[$campo]
                : (string) ($identidade[$campo] ?? '');
            $dataInicio = $registro->data_inicio_atividade ?? null;
            $dataInicio = $dataInicio instanceof \DateTimeInterface
                ? $dataInicio->format('Y-m-d')
                : trim((string) $dataInicio);
            // O cadastro local vence quando existe: é o dado que o usuário mantém. O POST só
            // preenche a lacuna — é o caso do CNPJ que nunca passou por consulta cadastral, onde
            // a coluna nasce nula e a tela traz a abertura publicada pela RFB.
            if ($dataInicio === '' && trim((string) ($dadosPf['data_inicio_atividade'] ?? '')) !== '') {
                $dataInicio = trim((string) $dadosPf['data_inicio_atividade']);
            }

            return [
                'tipo' => $tipo,
                'id' => $registro->id,
                'tipo_pessoa' => $tipoPessoa,
                'documento' => $documento,
                // Aliases preservam todas as fontes legadas durante a migração do shape.
                'cpf' => $tipoPessoa === 'PF' ? $documento : null,
                'cnpj' => $tipoPessoa === 'PJ' ? $documento : null,
                // 🔴 ONDE a consulta é feita — a escolha do USUÁRIO vence o cadastro do alvo.
                //
                // A precedência era a inversa (`cadastro ?: escolha`), e isso tratava "onde a
                // empresa é" e "onde eu quero consultar" como a mesma coisa. Não são: uma empresa
                // de SP não conseguia pedir a CND Estadual do RJ (onde ela opera), e as certidões
                // de TJ estadual, que gateiam por UF em `aplicavelPara`, eram inalcançáveis para
                // qualquer alvo de fora — inclusive quando é lá que corre o processo. Como todo
                // PJ consultado já ganha UF de cadastro na consulta cadastral grátis, o campo da
                // tela seria letra morta enquanto o cadastro vencesse.
                //
                // Em branco continua valendo o cadastro: quem não escolheu nada tem exatamente o
                // comportamento de antes. Ver `App\Support\EscopoConsulta`.
                'uf' => \App\Support\EscopoConsulta::resolver($dadosPf['uf'] ?? null, $registro->uf ?? null, true),
                ...(array_key_exists('cnd_estadual_ufs', $dadosPf) ? ['cnd_estadual_ufs' => $dadosPf['cnd_estadual_ufs']] : []),
                'municipio' => \App\Support\EscopoConsulta::resolver($dadosPf['municipio'] ?? null, $registro->municipio ?? null),
                // A COMARCA não tem contrapartida no cadastro: nenhuma tabela guarda a comarca do
                // alvo, e deduzi-la do município só acerta quando ele é sede. Por isso o cadastro
                // entra como `null` — quem escolhe é o usuário, e em branco a própria fonte cai na
                // sugestão pelo município (`CertidaoTjmgFonte::comarcaId`), que é o comportamento
                // de antes deste campo existir.
                'comarca' => \App\Support\EscopoConsulta::resolver($dadosPf['comarca'] ?? null, null),
                // Quais dos três o usuário ESCOLHEU: sem a marca, o cadastral da Receita reescrevia a
                // escolha dentro do job (ver `EscopoConsulta::CHAVE_ESCOLHIDOS`). O cadastro entra
                // para separar escolha de sugestão: a tela pré-preenche o campo com ele.
                \App\Support\EscopoConsulta::CHAVE_ESCOLHIDOS => \App\Support\EscopoConsulta::escolhidos($dadosPf, [
                    'uf' => $registro->uf ?? null,
                    'municipio' => $registro->municipio ?? null,
                ]),
                'crt' => $registro->crt ?? null,
                'razao_social' => $nomeBase,
                'nome' => $nome,
                'birthdate' => trim($daIdentidade('birthdate')),
                'nome_mae' => trim($daIdentidade('nome_mae')),
                'nome_pai' => trim($daIdentidade('nome_pai')),
                'uf_nascimento' => strtoupper(trim($daIdentidade('uf_nascimento'))),
                'titulo_eleitoral' => preg_replace('/\D/', '', $daIdentidade('titulo_eleitoral')),
                // 🔴 Exigidos pelas nove do TJBA desde 2026-09-17 e nunca entregues ao alvo — as
                // fontes ficavam INDISPONÍVEL para todo CPF. Vão pelo `daIdentidade` (o POST vence,
                // o perfil durável preenche a lacuna) porque, ao contrário do RG, são atributos
                // que o cadastro pode manter. No TJRS eles são opcionais: sem eles o documento sai
                // com a lacuna, e é assim que tem de ser — default ali afirmaria algo falso.
                'nacionalidade' => trim($daIdentidade('nacionalidade')),
                'estado_civil' => trim($daIdentidade('estado_civil')),
                // Documento de identidade do atestado da SSP-SP: é a única fonte PF que não parte
                // do CPF. Fica no alvo do lote e NÃO no perfil durável do CPF — RG de terceiro
                // guardado é exposição sem ganho (minimização, LGPD art. 6º III).
                'genero' => strtoupper(trim((string) ($dadosPf['genero'] ?? ''))),
                'rg' => preg_replace('/\D/', '', (string) ($dadosPf['rg'] ?? '')),
                // 🔴 Acompanha o RG e faltava: as 11 certidões do TJRS e as 9 do TJBA exigem o
                // órgão expedidor, e sem esta linha elas ficavam INDISPONÍVEL para TODO CPF — o
                // campo nem existia na tela, nem na validação, nem aqui. A origem do TJRS exige de
                // verdade (medido em 2026-09-21: sem ele, recusa nos dois graus). Fica no alvo do
                // lote e não no perfil durável, pela mesma razão do RG (minimização).
                'orgao_expedidor' => trim((string) ($dadosPf['orgao_expedidor'] ?? '')),
                'uf_rg' => strtoupper(trim((string) ($dadosPf['uf_rg'] ?? ''))),
                'rg_digito' => preg_replace('/\D/', '', (string) ($dadosPf['rg_digito'] ?? '')),
                'rg_expedicao' => trim((string) ($dadosPf['rg_expedicao'] ?? '')),
                'cin_expedicao' => trim((string) ($dadosPf['cin_expedicao'] ?? '')),
                'ano' => trim((string) ($dadosPf['ano'] ?? '')),
                // Identificador do BEM, não da pessoa: as fontes municipais de imóvel (valor de
                // referência hoje; IPTU quando o RESTRITO liberar) endereçam o SQL, e o CPF/CNPJ
                // do alvo só diz quem consulta.
                'sql' => preg_replace('/\D/', '', (string) ($dadosPf['sql'] ?? '')),
                // Certidão de IPTU do imóvel: chave da cidade (lista fechada) e inscrição do carnê, como
                // digitada; quem normaliza por sistema é `InscricaoImobiliaria`, dentro da fonte.
                'imovel_prefeitura' => strtolower(trim((string) ($dadosPf['imovel_prefeitura'] ?? ''))),
                'inscricao_imobiliaria' => trim(preg_replace('/\s+/', ' ', (string) ($dadosPf['inscricao_imobiliaria'] ?? '')) ?? ''),
                // AVCB do imóvel: chaves PRÓPRIAS, nunca `logradouro`/`municipio`, que o cadastro da
                // Receita reescreve no job com a sede (ver `AvcbImovelFonte`).
                'imovel_logradouro' => trim(preg_replace('/\s+/', ' ', (string) ($dadosPf['imovel_logradouro'] ?? '')) ?? ''),
                'imovel_numero' => trim((string) ($dadosPf['imovel_numero'] ?? '')),
                'imovel_cidade' => trim((string) ($dadosPf['imovel_cidade'] ?? '')),
                // CIB e NIRF são alfanuméricos na origem; o CAR carrega hífens que fazem parte da
                // grafia — nenhum dos três pode ser reduzido a dígitos como o SQL.
                'cib' => trim((string) ($dadosPf['cib'] ?? '')),
                'nirf' => trim((string) ($dadosPf['nirf'] ?? '')),
                'car' => trim((string) ($dadosPf['car'] ?? '')),
                'codigo_imovel' => trim((string) ($dadosPf['codigo_imovel'] ?? '')),
                // 🔴 Identificador da parcela SIGEF. Estava validado no POST e no prefill de
                // `/app/bens`, mas NUNCA chegava aqui — e é daqui que
                // `SigefDetalhesParcelaFonte::aplicavelPara()` lê. Sem esta linha a fonte era
                // sempre inaplicável: o lote cobrava R$ 1,00, o job pulava e estornava, e a
                // oferta "Onde a fazenda está registrada" não entregava nada, nunca.
                'parcela_codigo' => trim((string) ($dadosPf['parcela_codigo'] ?? '')),
                // 🔴 Mesma lição das linhas acima, e o mesmo preço se faltar: é DAQUI que
                // `CndObraFonte::aplicavelPara()` lê o CNO. Sem esta linha a fonte seria sempre
                // inaplicável — o card apareceria na vitrine e nunca entregaria nada.
                //
                // Normalizados na entrada (dígitos + zeros à esquerda) para o mesmo CNO ter UMA
                // grafia no contexto persistido: com máscara e sem máscara são a mesma obra, e a
                // reconsulta compara texto.
                'cno' => \App\Support\Cno::normalizar($dadosPf['cno'] ?? null),
                'afericao' => trim((string) ($dadosPf['afericao'] ?? '')) !== ''
                    ? \App\Support\Cno::afericao($dadosPf['afericao'])
                    : '',
                // 🔴 Mesma lição, de novo: é DAQUI que `JucespDocumentosFonte` e
                // `JucespDocumentoFonte` leem. Sem estas duas linhas as fontes seriam sempre
                // inaplicáveis — o card apareceria, o lote cobraria e o job estornaria.
                'nire' => trim((string) ($dadosPf['nire'] ?? '')),
                'registro' => trim((string) ($dadosPf['registro'] ?? '')),
                // 🔴 Mesma lição da linha acima, aplicada antes de custar: é DAQUI que
                // `ConfirmacaoVeicularFonte::aplicavelPara()` lê a placa. Sem esta linha a fonte
                // seria sempre inaplicável — o lote cobraria, o job pularia e estornaria, e o botão
                // "de quem é este veículo hoje" nunca entregaria nada.
                'placa' => trim((string) ($dadosPf['placa'] ?? '')),
                // 🔴 Idem para a busca inversa: é DAQUI que `BuscaCpfPorNomeFonte::aplicavelPara()`
                // lê o nome pesquisado. `nome_busca`, nunca `nome` — `nome` é o do titular do CPF
                // do alvo, e confundi-los faria a fonte pesquisar quem já se conhece.
                'nome_busca' => trim((string) ($dadosPf['nome_busca'] ?? '')),
                // Idem para as duas buscas por contato. Sem estas linhas as fontes seriam SEMPRE
                // inaplicáveis: o lote cobra, o job pula e estorna.
                'telefone' => trim((string) ($dadosPf['telefone'] ?? '')),
                'email' => trim((string) ($dadosPf['email'] ?? '')),
                'uf_sede' => strtoupper(trim((string) ($dadosPf['uf_sede'] ?? ''))),
                'municipio_sede' => trim((string) ($dadosPf['municipio_sede'] ?? '')),
                // Matrícula do imóvel: a fonte já normaliza o cartório para dígitos, mas o alvo
                // guarda o que o usuário digitou — quem decide a grafia final é o contrato da fonte.
                'imovel_matricula' => trim((string) ($dadosPf['imovel_matricula'] ?? '')),
                'imovel_cartorio' => trim((string) ($dadosPf['imovel_cartorio'] ?? '')),
                'imovel_municipio' => trim((string) ($dadosPf['imovel_municipio'] ?? '')),
                'imovel_uf' => strtoupper(trim((string) ($dadosPf['imovel_uf'] ?? ''))),
                'data_inicio_atividade' => $dataInicio,
                // Token opaco, usado só na fronteira de cobrança. O executor o remove do alvo
                // antes de serializar o job/persistir `_alvo_contexto`.
                '_preconsulta_token' => trim((string) ($dadosPf['preconsulta_token'] ?? '')),
            ];
        };

        $alvos = $participantes->map(fn ($p) => $montarAlvo($p, 'participante'))
            ->concat($clientes->map(fn ($c) => $montarAlvo($c, 'cliente')))
            ->values();

        // CPF inválido é erro de CADASTRO, não de aplicabilidade: não existe fonte que rode com
        // ele, e deixar passar só empurraria um 606 FATURADO para a origem. Segue matando o lote.
        foreach ($alvos->where('tipo_pessoa', 'PF') as $alvoPf) {
            if (! \App\Support\Cpf::valido($alvoPf['documento'])) {
                return response()->json([
                    'success' => false,
                    'error' => 'CPF inválido no alvo selecionado.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // Lembra (durável, por CPF) os dados de identidade PF informados — prefill nas próximas
        // consultas para não re-pedir (padrão IM: resolve 1×). docs/plataforma/camada-consultas/criar-alvo-avulso.md F5.
        // Roda ANTES da matriz: o que o usuário digitou não pode se perder porque o lote foi recusado.
        $perfilPf = app(\App\Services\PrivCpfDataService::class);
        foreach ($alvos->where('tipo_pessoa', 'PF') as $alvoPf) {
            $perfilPf->lembrarIdentidade((string) ($alvoPf['documento'] ?? ''), $alvoPf);
        }

        if ($municipiosInvalidos !== []) {
            $lista = implode(', ', array_unique($municipiosInvalidos));
            $uf = explode('/', $municipiosInvalidos[0])[1] ?? '';
            [$nome] = explode('/', $municipiosInvalidos[0]);

            return response()->json([
                'success' => false,
                'error' => count(array_unique($municipiosInvalidos)) === 1
                    ? "O município \"{$nome}\" não existe em {$uf}. Escolha um da lista."
                    : "Estes municípios não existem na UF escolhida: {$lista}. Escolha da lista.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Lote 748: CPF sem município no cadastro, e a CEAT/CND Municipal saíram "não se aplica".
        // O que o usuário escolheu da lista do IBGE vira o município do cadastro quando lá não
        // havia nenhum — nunca sobrescreve (o `where` repete a condição para não correr com outra
        // escrita). `user_id` no filtro: os registros já foram carregados com ele, mas a escrita
        // não confia nisso.
        foreach ($municipiosParaCadastro as [$tipoAlvo, $idAlvo, $ufAlvo, $municipioAlvo]) {
            $modelo = $tipoAlvo === 'cliente' ? \App\Models\Cliente::class : Participante::class;
            $modelo::query()
                ->where('id', $idAlvo)
                ->where('user_id', (int) $user->id)
                ->where(fn ($q) => $q->whereNull('municipio')->orWhere('municipio', ''))
                ->update([
                    'municipio' => $municipioAlvo,
                    // Igual à do cadastro ou preenchendo cadastro sem UF — a condição foi
                    // conferida no `montarAlvo`.
                    'uf' => $ufAlvo,
                ]);
        }

        // 🔴 A partir daqui a unidade é a CÉLULA (fonte × alvo), não o lote.
        //
        // Até 2026-08-17 este trecho era uma fila de quatro 422 all-or-nothing — tipo de pessoa,
        // requisitos de alvo, requisitos PF, preço/venda bloqueada. Cada um matava o lote inteiro
        // por causa de UMA célula: um CPF no meio de dez CNPJs derrubava as fontes PJ-only de todo
        // mundo, e uma matrícula faltando num alvo de trinta impedia os outros vinte e nove. Pior,
        // fonte PF-only ficava inalcançável enquanto houvesse um CNPJ no carrinho.
        //
        // O comportamento parcial não inventa conceito: é o mesmo que o motor já dá a uma fonte
        // INDISPONÍVEL — não roda e não cobra. Os dois gates de dinheiro (`fontesSemPrecoPara`, do
        // lote 297, e `fontesComVendaBloqueada`, do 620 FATURADO dos lotes 298-300) continuam
        // valendo integralmente; mudou só o escopo, que passou de lote para par.
        // Ver App\Services\Consultas\Aplicabilidade\Matriz.
        $matriz = app(\App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz::class)
            ->montar($fontesSelecionadas, $alvos);

        if ($matriz->vazia() && ! \App\Services\Consultas\CndEstadualMultiUf::solicitada($fontesSelecionadas, $alvos->all())) {
            return response()->json([
                'success' => false,
                'error' => trim('Nenhuma das consultas selecionadas se aplica aos alvos escolhidos. '
                    .implode(' ', $matriz->motivosDoBloqueio())),
                'fontes_resumo' => $matriz->porFonte(),
                'exclusoes_por_alvo' => $matriz->exclusoesPorAlvo(),
                // Contrato preservado de quando estes eram 422 próprios: a tela destaca a fonte
                // exata que não pôde ser cotada ou está com pedido vigente na origem.
                'fontes_sem_preco' => $matriz->chavesPorMotivo(\App\Services\Consultas\Aplicabilidade\Matriz::SEM_PRECO),
                'fontes_bloqueadas' => $matriz->chavesPorMotivo(\App\Services\Consultas\Aplicabilidade\Matriz::VENDA_BLOQUEADA),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Alvo sem nenhuma célula aplicável sai do lote: não vira job, não conta no total e não é
        // cobrado. A resposta o nomeia para o usuário não achar que consultou quem não consultou.
        //
        // 🔴 Daqui para baixo quem manda é o `ExecutarLoteAvulsoService`: orçar, cap, saldo,
        // débito, lote, jobs e estorno são os MESMOS da API pública (`POST /v1/consultas/{slug}`).
        // Enquanto este bloco morava só aqui, executar por outro caminho significava um segundo
        // caminho de dinheiro — e dois caminhos de dinheiro divergem no primeiro estorno novo.
        try {
            $multiUf = \App\Services\Consultas\CndEstadualMultiUf::solicitada($fontesSelecionadas, $alvos->all());
            if ($multiUf && $frequenciaDias !== null) {
                throw \Illuminate\Validation\ValidationException::withMessages(['frequencia' => 'A seleção de várias UFs está disponível para consulta avulsa.']);
            }
            $opcoesMulti = [
                'tab_id' => $validated['tab_id'], 'cliente_id' => $validated['cliente_id'] ?? null,
                'finalidade_sensivel' => $finalidadeSensivel,
                'total_confirmado' => $validated['total_confirmado'] ?? $request->attributes->get('consulta_total_confirmado'),
                'origem' => \App\Support\TelaOrigemConsulta::daRequisicao($request),
            ];
            $execucao = $multiUf ? app(\App\Services\Consultas\CndEstadualMultiUf::class)->executar(
                $user,
                app(\App\Services\Consultas\CndEstadualMultiUf::class)->grupos($fontesSelecionadas, $alvos->all(), \App\Services\Consultas\Aplicabilidade\Modo::EXECUCAO),
                $opcoesMulti,
                fn ($fontes, $alvo) => $this->precoComPreconsultaCpf(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class), $user, $fontes,
                    $alvo + ['preconsulta_token' => $alvo['_preconsulta_token'] ?? ''], $validated['tab_id']),
            ) : app(\App\Services\Consultas\ExecutarLoteAvulsoService::class)->executar(
                $user,
                $matriz,
                [
                    'tab_id' => $validated['tab_id'],
                    'cliente_id' => $validated['cliente_id'] ?? null,
                    'finalidade_sensivel' => $finalidadeSensivel,
                    'total_confirmado' => $validated['total_confirmado'] ?? $request->attributes->get('consulta_total_confirmado'),
                    'telefone_direto' => $fontesSelecionadas === ['titular_telefone'] && $alvos->count() === 1 && $frequenciaDias === null,
                    'frequencia_dias' => $frequenciaDias,
                    'origem' => \App\Support\TelaOrigemConsulta::daRequisicao($request),
                ],
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\App\Services\Consultas\Exceptions\CapGratuitoAtingido $e) {
            return response()->json([
                'success' => false,
                'error' => "Limite de {$e->cap['limite']} consultas gratuitas atingido"
                    .', adicione saldo para continuar consultando.',
                'cap_gratuito' => $e->cap,
            ], Response::HTTP_PAYMENT_REQUIRED);
        } catch (\App\Services\Consultas\Exceptions\UsoJustoAtingido $e) {
            // Investigação Ilimitado acima do uso justo do dia (2026-10-14): recusa sem cobrar.
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'uso_justo' => ['teto' => $e->teto],
            ], Response::HTTP_TOO_MANY_REQUESTS);
        } catch (\App\Services\Consultas\Exceptions\SaldoInsuficiente $e) {
            return response()->json([
                'success' => false,
                'error' => $e->motivo ?? 'Saldo insuficiente.',
                'valor_necessario_reais' => $e->valorNecessario,
                'saldo_disponivel_reais' => $e->saldoDisponivel,
            ], Response::HTTP_PAYMENT_REQUIRED);
        } catch (\App\Services\Consultas\Exceptions\PreconsultaCpfInvalida $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'preconsulta_invalida' => true,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\Throwable) {
            // O serviço já registrou, marcou o lote como erro e ESTORNOU o que tiver sido
            // debitado. Aqui sobra a forma da resposta.
            return response()->json([
                'success' => false,
                'error' => 'Erro interno ao processar consulta.',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $lote = $execucao['lote'];

        return response()->json([
            'success' => true,
            'consulta_lote_id' => $lote->id,
            // Presente só quando a etapa 3 pediu repetição. A tela do lote usa para dizer
            // "e volta a rodar a cada N dias", com o que ficou de fora da assinatura.
            'monitoramento' => $execucao['recorrencia'],
            'redirect_url' => route('app.consulta.lote.show', ['id' => $lote->id]),
            'message' => 'Consulta iniciada com sucesso.',
            'valor_cobrado_reais' => $execucao['custo_total'],
            'novo_saldo_reais' => $this->saldoService->getBalance($user),
            'etapas' => $execucao['etapas'],
            // O que NÃO entrou. Vai na resposta de sucesso de propósito: um lote parcial que não
            // conta o que ficou de fora é indistinguível, para o usuário, de um lote que rodou
            // inteiro — e ele só descobriria a diferença lendo o resultado fonte a fonte.
            'fontes_resumo' => $matriz->porFonte(),
            'exclusoes_por_alvo' => $matriz->exclusoesPorAlvo(),
            'alvos_ignorados' => array_map(
                fn (array $alvo) => [
                    'tipo' => $alvo['tipo'] ?? null,
                    'id' => $alvo['id'] ?? null,
                    'nome' => $alvo['razao_social'] ?? $alvo['nome'] ?? null,
                    'documento' => $alvo['documento'] ?? null,
                ],
                $matriz->alvosSemFonte(),
            ),
        ]);
    }

    /**
     * Mensagens da seleção de fontes em português. O locale da aplicação é `en`, e o texto da
     * validação chega cru no modal da tela: sem isto o usuário lia "The fontes field must not
     * have more than 80 items." sob o título genérico "Não foi possível continuar".
     *
     * @return array<string, string>
     */
    private function mensagensSelecaoFontes(Request $request): array
    {
        $marcadas = count((array) $request->input('fontes', []));
        $limite = self::MAX_FONTES_POR_CONSULTA;

        return [
            'fontes.required' => 'Selecione ao menos uma fonte.',
            'fontes.min' => 'Selecione ao menos uma fonte.',
            'fontes.array' => 'Selecione ao menos uma fonte.',
            'fontes.max' => "Você marcou {$marcadas} fontes, mas o limite é {$limite} por consulta. "
                .'Desmarque '.max(1, $marcadas - $limite).' para continuar.',
        ];
    }

    /**
     * Salva a seleção atual de fontes como PRESET PESSOAL do usuário ("meu plano") — reusa
     * consulta_kits com user_id. Sem desconto (preço = soma); o desconto é privilégio do kit
     * global do admin. Um clique na tela repõe a seleção salva.
     */
    public function salvarPlano(Request $request): JsonResponse
    {
        $user = Auth::user();
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

        $validated = $request->validate([
            'nome' => 'required|string|max:120',
            'fontes' => 'required|array|min:1|max:'.self::MAX_FONTES_POR_CONSULTA,
            'fontes.*' => 'string|max:40',
        ], $this->mensagensSelecaoFontes($request));

        $fontes = array_values(array_unique($validated['fontes']));
        // Busca Processual Nacional é card comum desde 19/11/2026 e pode compor plano salvo, mas
        // não é fonte do catálogo: entra pelo gate do ATOR, como no executar.
        $permitidas = $catalogo->chavesDisponiveis(userId: Auth::id());
        if ($user->podeBuscaNacional()) {
            $permitidas[] = \App\Support\Api\PrecoBuscaNacional::CHAVE_COTA;
        }
        $invalidas = array_diff($fontes, $permitidas);
        if ($invalidas !== []) {
            return response()->json([
                'success' => false,
                'error' => 'Consultas indisponíveis: '.implode(', ', $invalidas),
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Teto por usuário: `presets()` carrega TODOS a cada render da tela de consulta, então
        // uma lista sem limite degrada a página (e um script encheria consulta_kits).
        $maximo = (int) config('advocacia.max_presets_por_usuario', 30);
        if (\App\Models\ConsultaKit::doUsuario((int) $user->id)->count() >= $maximo) {
            return response()->json([
                'success' => false,
                'error' => "Você já tem {$maximo} planos salvos, exclua um antes de salvar outro.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $atributos = [
            'user_id' => $user->id,
            'nome' => $validated['nome'],
            'fontes' => $fontes,
            'desconto_percentual' => 0,
            'ativo' => true,
            'ordem' => 0,
        ];

        // `slug` é UNIQUE global e é resolvido por sondagem (SELECT exists + INSERT), então dois
        // submits simultâneos com o mesmo nome escolhem o mesmo slug livre e o 2º INSERT viola a
        // constraint. Re-sonda e tenta de novo em vez de estourar 500 na cara do usuário.
        $preset = null;
        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            try {
                $preset = \App\Models\ConsultaKit::create($atributos + [
                    'slug' => $this->slugPresetDisponivel($validated['nome'], (int) $user->id),
                ]);
                break;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                if ($tentativa === 3) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Não foi possível salvar o plano agora. Tente de novo.',
                    ], Response::HTTP_CONFLICT);
                }
            }
        }

        return response()->json([
            'success' => true,
            'preset' => [
                'id' => $preset->id,
                'nome' => $preset->nome,
                'fontes' => $fontes,
                'preco_total' => $catalogo->precoPreset($fontes, $user),
            ],
        ]);
    }

    /** Exclui um preset pessoal do próprio usuário (nunca kit global — esses têm user_id null). */
    public function excluirPlano(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();

        $preset = \App\Models\ConsultaKit::doUsuario((int) $user->id)->find($id);
        if ($preset === null) {
            return response()->json(['success' => false, 'error' => 'Plano não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $preset->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Detalhe expansível de UM alvo (participante/cliente) na tela de seleção. Devolve DUAS peças:
     *
     *  - `ficha_html`: a ficha cadastral do documento (o que o sistema já sabe, do cadastro, sem
     *    custo de consulta). Existe SEMPRE, inclusive sem consulta anterior — é a identidade do
     *    alvo. O CNPJ não tinha nada equivalente ao formulário PF, e o card abria direto no
     *    mosaico gigante de certidões.
     *  - `html`: o partial `detalhe-blocos` (as MESMAS certidões/fontes da última consulta),
     *    a partir do snapshot canônico por documento. Sem consulta anterior vem vazio
     *    (`tem_consulta = false`) e o front mostra fallback.
     *
     * Só dados do próprio usuário.
     */
    public function certidoesAlvo(Request $request, string $tipo, int $id)
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        if (! in_array($tipo, ['participante', 'cliente'], true)) {
            return response()->json(['success' => false, 'error' => 'Tipo de alvo inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Ownership do alvo.
        if ($tipo === 'participante') {
            $entidade = Participante::where('user_id', $user->id)->find($id);
        } else {
            $entidade = \App\Models\Cliente::where('user_id', $user->id)->find($id);
        }
        if ($entidade === null) {
            return response()->json(['success' => false, 'error' => 'Alvo não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $fichaHtml = view('autenticado.consulta.partials._ficha-alvo', [
            'ficha' => $this->fichaCadastralAlvo($entidade, $tipo),
        ])->render();

        $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
        $catalogo = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);

        // "TODAS as consultas possíveis": universo do presenter ∩ o que o catálogo oferece (prontas
        // + à venda). Passado como `esperadas` → o MESMO partial do resultado de consulta mostra
        // cada consulta possível (consultada com dado; não-consultada como placeholder disponível).
        $esperadas = $presenter->esperadasTodas($catalogo->chavesDisponiveis(userId: Auth::id()));

        // FONTE ÚNICA: reusa o mesmo montador do "Ver detalhes" da Consulta CNPJ / Score de Risco.
        $detalhe = $tipo === 'participante'
            ? $presenter->detalheDoParticipante($entidade, esperadasOverride: $esperadas)
            : $presenter->detalheDoCliente($entidade, esperadasOverride: $esperadas);

        // O REGISTRO canônico (`certidoes`) tem documento que o lote não tem: certidão de 2 etapas
        // que fechou depois, PDF vindo da trilha de e-mail do tribunal, emissão avulsa. Sem isto a
        // aba dizia "nenhuma consulta" (alvo sem lote) ou, pior, carimbava **"Não consultada"** em
        // cima de certidão emitida, paga e vigente, só porque o lote exibido era outro.
        $detalhe = $detalhe === null
            ? $presenter->detalheDoRegistro($tipo, (int) $entidade->getKey(), (int) $user->id)
            : $presenter->complementarComRegistro($detalhe, $tipo, (int) $entidade->getKey(), (int) $user->id);

        if ($detalhe === null) {
            return response()->json([
                'success' => true,
                'tem_consulta' => false,
                'html' => '',
                'ficha_html' => $fichaHtml,
            ]);
        }

        $html = view('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => $detalhe['blocos'],
            'certidoes' => $detalhe['certidoes'],
            'resumo' => $detalhe['resumo'] ?? null,
            'cabecalho' => $detalhe['cabecalho'] ?? [],
        ])->render();

        // Contagem do cabeçalho do bloco retrátil: o mosaico lista TODAS as consultas possíveis
        // (placeholder "Não consultada" inclusive), então "N de M" é o que o usuário precisa ver
        // com o bloco fechado.
        $certidoes = $detalhe['certidoes'] ?? [];
        $realizadas = count(array_filter(
            $certidoes,
            fn (array $c) => ($c['label'] ?? '') !== 'Não consultada'
        ));

        return response()->json([
            'success' => true,
            'tem_consulta' => true,
            'consultado_em' => ($detalhe['consultado_em'] ?? null)?->format('d/m/Y H:i'),
            'consultas_realizadas' => $realizadas,
            'consultas_possiveis' => count($certidoes),
            'html' => $html,
            'ficha_html' => $fichaHtml,
        ]);
    }

    /**
     * Grava IE/IM do alvo a partir da ficha do painel. São os ÚNICOS campos editáveis da ficha:
     * a minhareceita não devolve nenhum dos dois (não estão no `$map` do
     * AtualizarFichaCadastralService), então só entram por EFD 0000, XML, colheita da CND ou
     * manualmente. O resto da ficha é da RFB e fica read-only — e como o service é
     * preenche-se-vazio, um valor digitado por cima BLINDARIA o campo contra a fonte oficial.
     *
     * A IM aqui fecha o beco sem saída do `CndMunicipalFonte::motivoIndisponivel()`, que manda
     * "cadastre a IM no perfil do CNPJ" sem oferecer onde. Ver `InscricaoMunicipalResolver`:
     * gravada no perfil, ela é lida no passo 1 da cadeia e nunca mais é reconsultada.
     */
    public function consultarCadastroAlvo(string $tipo, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        if (! in_array($tipo, ['participante', 'cliente'], true)) {
            return response()->json(['success' => false, 'error' => 'Tipo de alvo inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = Auth::id();
        $entidade = $tipo === 'participante'
            ? Participante::where('user_id', $userId)->find($id)
            : Cliente::where('user_id', $userId)->find($id);

        if ($entidade === null) {
            return response()->json(['success' => false, 'error' => 'Alvo não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $documento = Documento::normalizar((string) $entidade->documento) ?? '';
        if (strlen($documento) !== 14) {
            return response()->json([
                'success' => false,
                'error' => 'A consulta cadastral gratuita só existe para CNPJ.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Mesma origem e mesma normalização da fonte `cadastro` (minhareceita, cache de 12 h), sem
        // lote nem cobrança: é R$ 0,00 em todo plano. O service é preenche-se-vazio, então IE/IM
        // digitadas na ficha e regime real nunca são sobrescritos por aqui.
        $resposta = app(\App\Services\Investigacao\FichaCadastralPublica::class)->consultar($documento);
        $status = (string) ($resposta['status'] ?? 'indisponivel');

        if ($status !== 'sucesso' || ! is_array($resposta['dados'] ?? null)) {
            return response()->json([
                'success' => false,
                'status' => $status,
                'error' => $status === 'nao_encontrado'
                    ? 'A Receita não tem cadastro para este CNPJ.'
                    : 'A Receita não respondeu agora. Tente de novo em instantes.',
            ]);
        }

        app(\App\Services\Consultas\AtualizarFichaCadastralService::class)->aplicar($entidade, $resposta['dados']);

        return response()->json([
            'success' => true,
            'status' => 'sucesso',
            'ficha_html' => view('autenticado.consulta.partials._ficha-alvo', [
                'ficha' => $this->fichaCadastralAlvo($entidade->refresh(), $tipo),
            ])->render(),
        ]);
    }

    /**
     * Consulta a inscrição estadual do alvo no CCC (todas as UFs, R$ 0) e a grava no cadastro.
     *
     * Janela fechada: só admin executa (`ConsultaIeCcc::liberada`, lido do ATOR); para os demais o
     * botão aparece com "Em breve". A UF vem do cadastro — o CCC exige UF, e é a do endereço do alvo.
     * Preenche-se-vazio, como o resto da ficha: IE digitada à mão não é sobrescrita; a divergência
     * volta na resposta para o usuário decidir.
     */
    public function consultarIeAlvo(string $tipo, int $id, \App\Services\Consultas\Ccc\CccConsultaService $ccc): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        if (! \App\Support\ConsultaIeCcc::liberada()) {
            return response()->json(['success' => false, 'error' => 'Consulta de IE ainda não está disponível.'], Response::HTTP_FORBIDDEN);
        }

        if (! in_array($tipo, ['participante', 'cliente'], true)) {
            return response()->json(['success' => false, 'error' => 'Tipo de alvo inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = Auth::id();
        $entidade = $tipo === 'participante'
            ? Participante::where('user_id', $userId)->find($id)
            : Cliente::where('user_id', $userId)->find($id);

        if ($entidade === null) {
            return response()->json(['success' => false, 'error' => 'Alvo não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        $documento = Documento::normalizar((string) $entidade->documento) ?? '';
        if (strlen($documento) !== 14) {
            return response()->json(['success' => false, 'error' => 'Inscrição estadual só se aplica a CNPJ.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $uf = strtoupper(trim((string) $entidade->uf));
        if (strlen($uf) !== 2) {
            return response()->json([
                'success' => false,
                'error' => 'O cadastro não tem UF. Consulte o cadastro na Receita antes de buscar a IE.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $resultado = $ccc->consultar($uf, $documento);

        if ($resultado['status'] !== 'sucesso') {
            return response()->json([
                'success' => false,
                'status' => $resultado['status'],
                'error' => match ($resultado['status']) {
                    'nao_encontrado' => "Sem inscrição estadual para este CNPJ em {$uf} no Cadastro Centralizado de Contribuintes.",
                    'sessao_expirada' => 'A sessão do CCC expirou. É preciso logar de novo no gov.br.',
                    default => $resultado['mensagem'] ?: 'Não deu pra consultar o CCC agora.',
                },
            ]);
        }

        $principal = \App\Services\Consultas\Ccc\CccConsultaService::principal($resultado['registros']);
        $ie = (string) ($principal['ie'] ?? '');
        $atual = trim((string) $entidade->inscricao_estadual);
        // Várias IEs sem uma Normal clara (lote 764: produtor rural + substituto tributário): ninguém
        // grava por desempate — a ficha oferece as opções e quem conhece o caso escolhe.
        $ambiguo = \App\Services\Consultas\Ccc\CccConsultaService::inequivoca($resultado['registros']) === null
            && count($resultado['registros']) > 1;

        // 20 caracteres é o teto de `clientes.inscricao_estadual`; IE sem dígito não é número.
        $gravou = false;
        if (! $ambiguo && $atual === '' && $ie !== '' && strlen($ie) <= 20 && preg_match('/\d{2,}/', $ie)) {
            $entidade->inscricao_estadual = $ie;
            $entidade->save();
            $gravou = true;
        }

        return response()->json([
            'success' => true,
            'status' => 'sucesso',
            'inscricao_estadual' => $ie,
            'situacao_ie' => $principal['situacao_ie'] ?? null,
            'tipo_ie' => $principal['tipo_ie'] ?? null,
            'uf' => $uf,
            'gravou' => $gravou,
            'ambiguo' => $ambiguo,
            'divergente' => $atual !== '' && $atual !== $ie,
            'registros' => $resultado['registros'],
        ]);
    }

    public function salvarInscricoesAlvo(Request $request, string $tipo, int $id): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json(['success' => false, 'error' => 'Usuário não autenticado.'], Response::HTTP_UNAUTHORIZED);
        }

        if (! in_array($tipo, ['participante', 'cliente'], true)) {
            return response()->json(['success' => false, 'error' => 'Tipo de alvo inválido.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $userId = Auth::id();
        $entidade = $tipo === 'participante'
            ? Participante::where('user_id', $userId)->find($id)
            : Cliente::where('user_id', $userId)->find($id);

        if ($entidade === null) {
            return response()->json(['success' => false, 'error' => 'Alvo não encontrado.'], Response::HTTP_NOT_FOUND);
        }

        // A INSCRIÇÃO MUNICIPAL também existe em CPF: o autônomo inscrito no cadastro mobiliário
        // da prefeitura tem IM, e sem ela a CND de Ribeirão Preto recusa o pedido com 606 —
        // BILLABLE, e igual para CPF e CNPJ (smoke pago de 2026-08-22, os dois documentos).
        // A inscrição ESTADUAL segue restrita a CNPJ: é cadastro de contribuinte de ICMS.
        $ehCpf = strlen(Documento::normalizar((string) $entidade->documento)) !== 14;
        if ($ehCpf && trim((string) $request->input('inscricao_estadual', '')) !== '') {
            return response()->json([
                'success' => false,
                'error' => 'Inscrição estadual só se aplica a CNPJ.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // `max:30` cobre a maior IE do país com folga; string (não numérico) porque IE aceita
        // "ISENTO" e algumas UFs usam separadores.
        $validated = $request->validate([
            'inscricao_estadual' => 'nullable|string|max:30',
            'inscricao_municipal' => 'nullable|string|max:30',
        ]);

        foreach ($ehCpf ? ['inscricao_municipal'] : ['inscricao_estadual', 'inscricao_municipal'] as $campo) {
            if (! array_key_exists($campo, $validated)) {
                continue;
            }

            // Campo apagado vira NULL (e não ''): o resolver de IM testa `whereNotNull` + `!= ''`,
            // mas o passo 1 da cadeia usa truthy — string vazia e null se comportam igual lá.
            $entidade->{$campo} = trim((string) $validated[$campo]) ?: null;
        }

        $entidade->save();

        return response()->json([
            'success' => true,
            'salvo' => true,
            'inscricao_estadual' => $entidade->inscricao_estadual,
            'inscricao_municipal' => $entidade->inscricao_municipal,
        ]);
    }

    /**
     * Ficha cadastral do alvo: o que o sistema JÁ sabe do documento (cadastro em
     * `participantes`/`clientes`), sem custo de consulta. Ambas as tabelas carregam os mesmos
     * campos da Receita, então um montador só serve os dois tipos.
     *
     * @return array{
     *     razao: string,
     *     documento: string,
     *     tipo_pessoa: string,
     *     situacao: ?string,
     *     regime: ?string,
     *     regime_nota: ?string,
     *     regime_estimado: bool,
     *     itens: array<int, array{label: string, valor: string}>,
     *     ultima_consulta: ?string,
     *     editavel: bool,
     *     inscricao_estadual: string,
     *     inscricao_municipal: string,
     *     salvar_url: string,
     *     editar_url: ?string
     * }
     */
    /**
     * Ficha cadastral do alvo — zero consulta, zero custo.
     *
     * 🔴 O corpo saiu daqui em 2026-08-25 para `App\Support\FichaCadastralAlvo`: o dossiê da Busca
     * de Bens passou a abrir pela MESMA ficha, e duas telas montando "quem é este CNPJ" a partir
     * das mesmas colunas divergiriam no primeiro campo novo. Aqui ela continua editável — é onde a
     * consulta vai usar a IE e a IM.
     *
     * @return array<string, mixed>
     */
    private function fichaCadastralAlvo(Participante|Cliente $entidade, string $tipo): array
    {
        return \App\Support\FichaCadastralAlvo::de($entidade, $tipo) + [
            // Botão "Consultar IE" (CCC): só o painel o tem, porque só aqui a IE é editável.
            'ie_ccc_liberada' => \App\Support\ConsultaIeCcc::liberada(),
            'ie_ccc_url' => route('app.consulta.alvo.ie', ['tipo' => $tipo, 'id' => $entidade->id]),
        ];
    }

    /** Slug globalmente único p/ preset pessoal (consulta_kits.slug é UNIQUE). */
    private function slugPresetDisponivel(string $nome, int $userId): string
    {
        $base = \Illuminate\Support\Str::slug(\Illuminate\Support\Str::limit($nome, 40, '')) ?: 'plano';
        $base = "{$base}-u{$userId}";
        $slug = $base;
        for ($i = 2; \App\Models\ConsultaKit::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    /**
     * SSE para acompanhar progresso do lote.
     */
    public function streamProgresso(Request $request)
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $userId = auth()->id();
        $tabId = $request->query('tab_id');

        if (! $tabId) {
            return response()->json([
                'success' => false,
                'error' => 'tab_id obrigatório.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $cacheKey = "progresso:{$userId}:{$tabId}";

        Log::info('SSE Consulta streamProgresso iniciado', [
            'user_id' => $userId,
            'tab_id' => $tabId,
            'cache_key' => $cacheKey,
        ]);

        return response()->stream(function () use ($cacheKey, $userId, $tabId) {
            // Garantir que PHP não bufferize a saída SSE
            if (function_exists('ini_set')) {
                ini_set('output_buffering', 'Off');
                ini_set('zlib.output_compression', 'Off');
            }
            // Padding inicial para forçar flush em proxies que ainda bufferizam
            echo str_repeat(' ', 2048)."\n";

            $tentativas = 0;
            $maxTentativas = 600; // 5 minutos com 0.5s de intervalo
            $lastDataHash = null;

            echo ": SSE connection established for consulta progress stream (user:{$userId}, tab:{$tabId})\n";
            echo "retry: 3000\n\n";
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();

            while ($tentativas < $maxTentativas) {
                try {
                    $data = Cache::get($cacheKey);

                    if ($data) {
                        $hashData = array_diff_key($data, ['updated_at' => true]);
                        $currentHash = md5(json_encode($hashData));

                        if ($currentHash !== $lastDataHash) {
                            $lastDataHash = $currentHash;

                            echo 'data: '.json_encode($data)."\n\n";

                            if (ob_get_level() > 0) {
                                ob_flush();
                            }
                            flush();

                            if (in_array($data['status'] ?? '', [ConsultaLote::STATUS_FINALIZADO, ConsultaLote::STATUS_ERRO], true)) {
                                Log::info('SSE Consulta streamProgresso: status terminal recebido', [
                                    'user_id' => $userId,
                                    'tab_id' => $tabId,
                                    'status' => $data['status'],
                                ]);
                                Cache::forget($cacheKey);
                                break;
                            }
                        }
                    }

                    if (connection_aborted()) {
                        Log::info('SSE Consulta streamProgresso: conexão abortada pelo cliente', [
                            'user_id' => $userId,
                            'tab_id' => $tabId,
                        ]);
                        break;
                    }

                    usleep(500000);
                    $tentativas++;

                    if ($tentativas % 15 === 0) {
                        echo ": ping\n\n";
                        if (ob_get_level() > 0) {
                            ob_flush();
                        }
                        flush();
                    }

                } catch (\Exception $e) {
                    Log::error('SSE Consulta streamProgresso: erro no loop', [
                        'user_id' => $userId,
                        'tab_id' => $tabId,
                        'error' => $e->getMessage(),
                    ]);
                    usleep(500000);
                    $tentativas++;
                    if (connection_aborted()) {
                        break;
                    }
                }
            }

            if ($tentativas >= $maxTentativas) {
                echo 'data: '.json_encode([
                    'status' => 'timeout',
                    'progresso' => 0,
                    'mensagem' => 'Tempo limite atingido. Verifique o histórico.',
                ])."\n\n";
                if (ob_get_level() > 0) {
                    ob_flush();
                }
                flush();
                Log::warning('SSE Consulta streamProgresso: timeout', [
                    'user_id' => $userId,
                    'tab_id' => $tabId,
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
     * Download do relatório de um lote — só PDF. Planilha (CSV/XLSX) saiu em 2026-09-29:
     * ninguém além do contador usava, e mesmo ele pouco.
     *
     * Gera o relatório on-demand a partir dos dados em consulta_resultados.
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function baixarLote(Request $request, int $id)
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        $lote = ConsultaLote::where('id', $id)
            ->where('user_id', $user->id)
            ->with(['plano', 'resultados.participante'])
            ->first();

        if (! $lote) {
            abort(404, 'Lote não encontrado.');
        }

        if (! $lote->isFinalizado()) {
            abort(400, 'Lote ainda não foi processado.');
        }

        // Lote sem nenhum resultado não tem o que exportar. Em vez de uma página de
        // erro crua (abort 404), volta para o histórico — defesa caso o link seja
        // acionado direto, já que a view só mostra exportação quando há resultado.
        if (! $lote->resultados()->exists()) {
            return redirect()
                ->route('app.consulta.historico')
                ->with('export_erro', 'Este lote não possui resultados para exportar.');
        }

        // A busca nacional tem relatório próprio: o genérico dava 309 páginas e estourava a memória (lote 1170).
        if (\App\Services\Api\BuscaNacional\PainelBuscaNacional::ehBuscaNacional($lote)) {
            $pdf = SenhaPdf::aplicar(app(\App\Services\Api\BuscaNacional\RelatorioBuscaNacional::class)->pdf($lote), $request);

            return $this->comTokenDownload($pdf->download("busca_nacional_{$lote->id}.pdf"), $request);
        }

        // O relatório acompanha o perfil ativo, sem perguntar nem aceitar override pela URL.
        $presetSlug = RelatorioPresetRegistry::padraoParaUsuario($user);

        $pdf = SenhaPdf::aplicar($this->reportService->gerarPdf($lote, $presetSlug), $request);

        return $this->comTokenDownload($pdf->download("consulta_lote_{$lote->id}.pdf"), $request);
    }

    /**
     * Anexa cookie `bi_download=<token>` à resposta de download quando o request traz
     * `download_token`. O frontend (<x-download-button>: iframe nativo + poll do cookie)
     * usa isso para saber que o arquivo chegou e esconder o spinner. httpOnly=false:
     * o JS precisa ler a PRESENÇA do nome (o valor é criptografado pelo EncryptCookies).
     */
    private function comTokenDownload($response, Request $request)
    {
        $token = $request->query('download_token');
        if ($token) {
            $response->headers->setCookie(cookie('bi_download', (string) $token, 1, '/', null, null, false));
        }

        return $response;
    }

    /**
     * Adiciona um CNPJ como participante (cadastro rápido).
     * Opcionalmente associa a um Cliente existente.
     */
    public function adicionarCnpj(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $cnpjRaw = $request->input('cnpj', '');
        $cnpj = preg_replace('/[^0-9]/', '', trim($cnpjRaw));

        if (strlen($cnpj) !== 14) {
            return response()->json([
                'success' => false,
                'error' => 'CNPJ inválido. Informe 14 dígitos.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $clienteDoDocumento = Cliente::where('user_id', $user->id)
            ->where('documento', $cnpj)
            ->first();
        if ($clienteDoDocumento) {
            return response()->json([
                'success' => false,
                'error' => 'Este CNPJ já está cadastrado como Cliente. Selecione-o na aba Clientes.',
                'cliente_id' => $clienteDoDocumento->id,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Associação a cliente. Sem escolha explícita, o dono é a empresa própria — participante
        // nunca nasce órfão (docs/plataforma/identidade/README.md §F1).
        $clienteId = VinculoParticipante::donoPadrao($user);
        $clienteIdInput = $request->input('cliente_id');

        if ($clienteIdInput) {
            $clienteId = (int) $clienteIdInput;
            $clienteExists = Cliente::where('id', $clienteId)
                ->where('user_id', $user->id)
                ->exists();

            if (! $clienteExists) {
                return response()->json([
                    'success' => false,
                    'error' => 'Cliente não encontrado.',
                ], Response::HTTP_BAD_REQUEST);
            }
        }

        $participante = Participante::firstOrCreate(
            ['user_id' => $user->id, 'documento' => $cnpj],
            [
                'origem_tipo' => 'MANUAL',
                'tipo_documento' => 'PJ',
                'cliente_id' => $clienteId,
                // Digitado no painel de consulta: diligência, não relação comercial.
                'papel' => PapelParticipante::INVESTIGADO,
            ]
        );

        $isNew = $participante->wasRecentlyCreated;

        // Se já existia e cliente_id foi informado, atualizar vínculo
        if (! $isNew && $clienteId && ! $participante->cliente_id) {
            $participante->update(['cliente_id' => $clienteId]);
        }

        $message = $isNew
            ? 'Participante adicionado com sucesso.'
            : 'CNPJ já cadastrado. Selecionado para consulta.';

        if ($clienteId && ! $isNew && ! $participante->getOriginal('cliente_id')) {
            $message = 'CNPJ já cadastrado. Vinculado ao cliente.';
        }

        // Load cliente relationship for response
        $participante->load('cliente:id,razao_social');

        return response()->json([
            'success' => true,
            'is_new' => $isNew,
            'participante' => [
                'id' => $participante->id,
                'cnpj' => $participante->documento,
                'razao_social' => $participante->razao_social,
                'uf' => $participante->uf,
                'cliente' => $participante->cliente ? [
                    'id' => $participante->cliente->id,
                    'razao_social' => $participante->cliente->razao_social,
                ] : null,
            ],
            'message' => $message,
        ]);
    }

    /**
     * Retorna IDs de participantes vinculados a clientes específicos.
     */
    public function getParticipanteIdsByClientes(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $validated = $request->validate([
            'cliente_ids' => 'required|array|min:1',
            'cliente_ids.*' => 'integer',
        ]);

        $ids = Participante::where('user_id', auth()->id())
            ->whereIn('cliente_id', $validated['cliente_ids'])
            ->somenteCnpj()
            ->pluck('id');

        return response()->json([
            'success' => true,
            'ids' => $ids,
        ]);
    }

    /**
     * Retorna lista de clientes do usuário (AJAX).
     */
    public function getClientes(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        $query = Cliente::where('user_id', $user->id)
            ->where('ativo', true)
            ->withCount('participantes');

        $validated = $request->validate([
            'busca' => 'nullable|string|max:100',
            'tipo_pessoa' => 'nullable|string|in:PF,PJ',
            'situacao_cadastral' => 'nullable|string|max:50',
            // Filtro de listagem: UF real evita busca silenciosamente vazia por sigla digitada errada.
            'uf' => ['nullable', 'string', \App\Support\Uf::regra()],
            'faixa_participantes' => 'nullable|string|in:0,1-10,11-50,51+',
        ]);

        $busca = $validated['busca'] ?? null;
        $buscaAproximada = false;

        if (! empty($validated['tipo_pessoa'])) {
            $query->where('tipo_pessoa', strtoupper($validated['tipo_pessoa']));
        }

        if (! empty($validated['situacao_cadastral'])) {
            $query->where('situacao_cadastral', 'ILIKE', $validated['situacao_cadastral']);
        }

        if (! empty($validated['uf'])) {
            $query->where('uf', strtoupper($validated['uf']));
        }

        if (! empty($validated['faixa_participantes'])) {
            match ($validated['faixa_participantes']) {
                '0' => $query->having('participantes_count', '=', 0),
                '1-10' => $query->havingBetween('participantes_count', [1, 10]),
                '11-50' => $query->havingBetween('participantes_count', [11, 50]),
                '51+' => $query->having('participantes_count', '>=', 51),
                default => null,
            };
        }

        // Busca por último, pelo mesmo motivo dos participantes: se a exata não achar ninguém,
        // a query sem ela é reaproveitada na passada aproximada. Mesma régua das duas listas —
        // achar o participante e não achar o cliente homônimo parece bug de cadastro.
        if ($busca) {
            $semBusca = clone $query;
            BuscaAlvos::aplicar($query, $busca, self::COLUNAS_BUSCA_CLIENTE);

            if (BuscaAlvos::podeAproximar($busca) && ! (clone $query)->exists()) {
                $query = $semBusca;
                BuscaAlvos::aplicarAproximada($query, $busca, self::COLUNAS_BUSCA_CLIENTE);
                BuscaAlvos::ordenarPorAproximacao($query, $busca, self::COLUNAS_BUSCA_CLIENTE);
                $buscaAproximada = true;
            } else {
                BuscaAlvos::ordenarPorRelevancia($query, $busca, self::COLUNAS_BUSCA_CLIENTE);
            }
        }

        // `origem_tipo`/`origem_ref` no select: o cliente também pode ter nascido de uma
        // diligência (`GuardarRaizComoCliente`), e a lista de alvos precisa dizer isso.
        $clientes = $query->orderBy('razao_social')
            ->get(['id', 'razao_social', 'nome', 'nome_fantasia', 'documento', 'tipo_pessoa', 'is_empresa_propria', 'situacao_cadastral', 'uf', 'municipio', 'origem_tipo', 'origem_ref']);

        $agora = Carbon::now();
        $documentosClientes = $clientes
            ->pluck('documento')
            ->filter()
            ->unique()
            ->values();

        $participantesEquivalentes = Participante::query()
            ->where('user_id', $user->id)
            ->whereIn('documento', $documentosClientes)
            ->orderBy('id')
            ->get(['id', 'documento'])
            ->unique('documento')
            ->keyBy('documento');

        $participanteIds = $participantesEquivalentes->pluck('id')->all();
        $ultimosResultados = ConsultaResultado::query()
            ->whereIn('participante_id', $participanteIds)
            ->where('status', ConsultaResultado::STATUS_SUCESSO)
            ->orderBy('consultado_em', 'desc')
            ->get()
            ->unique('participante_id')
            ->keyBy('participante_id');

        // Score canônico: consulta feita pela aba Clientes persiste com cliente_id;
        // feita como contraparte, com participante_id (mesmo documento). O mais recente vence.
        $scoresAlvo = ParticipanteScore::query()
            ->where(function ($q) use ($clientes, $participanteIds) {
                $q->whereIn('cliente_id', $clientes->pluck('id')->all())
                    ->orWhereIn('participante_id', $participanteIds);
            })
            ->get();
        $scorePorClienteId = $scoresAlvo->whereNotNull('cliente_id')->keyBy('cliente_id');
        $scorePorParticipanteId = $scoresAlvo->whereNotNull('participante_id')->keyBy('participante_id');

        // Movimento PRÓPRIO do cliente = notas que ELE possui (o ledger dele foi importado),
        // independente da fonte: EFD (fiscal) + XML deduplicado por chave (EFD vence). Fonte única
        // compartilhada com a grade /app/clientes e o panorama. Antes só somava efd_notas.cliente_id,
        // então um cliente só-XML dizia "sem movimentação" mesmo com o XML todo importado.
        $movPorCliente = MovimentoClienteUnificadoQuery::agregadoPorCliente($user->id, $clientes->pluck('id')->all());

        return response()->json([
            'success' => true,
            'data' => $clientes->map(function ($c) use ($participantesEquivalentes, $ultimosResultados, $agora, $scorePorClienteId, $scorePorParticipanteId, $movPorCliente) {
                $participanteEquivalente = $participantesEquivalentes->get($c->documento);
                $ultimoResultado = $participanteEquivalente
                    ? $ultimosResultados->get($participanteEquivalente->id)
                    : null;
                $score = collect([
                    $scorePorClienteId->get($c->id),
                    $participanteEquivalente ? $scorePorParticipanteId->get($participanteEquivalente->id) : null,
                ])
                    ->filter()
                    ->sortByDesc(fn (ParticipanteScore $s) => $s->ultima_consulta_em?->getTimestamp() ?? 0)
                    ->first();
                $alerta = $this->buildParticipanteAlertData($score, $ultimoResultado, $agora);

                // Movimento próprio do cliente (EFD + XML deduplicado) — evita o falso "sem
                // movimentação". Contagem por DOCUMENTO (deduplicado), valor total em R$.
                $mov = $movPorCliente[$c->id] ?? null;
                $qtdDocs = $mov ? ($mov['qtd_entrada'] + $mov['qtd_saida']) : 0;
                $fiscalResumo = $qtdDocs > 0
                    ? [
                        'papel' => 'escrituracao',
                        'papel_label' => 'Movimentação',
                        'empresa_label' => number_format($qtdDocs, 0, ',', '.').' '.($qtdDocs === 1 ? 'nota' : 'notas'),
                        'total_formatado' => Dinheiro::brl($mov['comprado'] + $mov['vendido']),
                    ]
                    : null;

                return [
                    'id' => $c->id,
                    'fiscal_resumo' => $fiscalResumo,
                    'razao_social' => $c->razao_social ?? $c->nome,
                    'nome' => $c->nome,
                    'nome_fantasia' => $c->nome_fantasia,
                    'documento' => $c->documento,
                    'tipo_pessoa' => $c->tipo_pessoa,
                    'is_empresa_propria' => $c->is_empresa_propria,
                    'situacao_cadastral' => $c->situacao_cadastral,
                    'uf' => $c->uf,
                    'municipio' => $c->municipio,
                    'participantes_count' => $c->participantes_count,
                    'investigacao' => $c->origem_tipo === 'INVESTIGACAO'
                        ? array_filter([
                            'id' => (int) data_get($c->origem_ref, 'investigacao_id') ?: null,
                            'nome' => trim((string) data_get($c->origem_ref, 'investigacao_nome')) ?: null,
                        ])
                        : null,
                    'alerta_nivel' => $alerta['nivel'],
                    'alerta_label' => $alerta['label'],
                    'alerta_hex' => $alerta['hex'],
                    'alerta_icone' => $alerta['icone'],
                    'alerta_detalhe' => $alerta['detalhe'],
                    'alerta_motivo_curto' => $alerta['motivo_curto'],
                    'alerta_score_total' => $alerta['score_total'],
                ];
            }),
            // Participantes e clientes são endpoints separados, mas formam UMA lista na tela.
            // O frontend precisa distinguir casamento real de sugestão aproximada entre as duas
            // respostas; sem isso, dez participantes parecidos ficam antes de um cliente exato.
            'busca' => [
                'termo' => $busca,
                'aproximada' => $buscaAproximada,
            ],
        ]);
    }

    /**
     * Retorna lista de grupos do usuário (AJAX).
     */
    public function getGrupos(Request $request): JsonResponse
    {
        if (! Auth::check()) {
            return response()->json([
                'success' => false,
                'error' => 'Usuário não autenticado.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = Auth::user();

        // Conta só participantes CONSULTÁVEIS (CNPJ 14 dígitos) — bate com o que a seleção
        // do grupo realmente adiciona (CPF/sem CNPJ não são consultáveis).
        $grupos = ParticipanteGrupo::doUsuario($user->id)
            ->withCount(['participantes as participantes_count' => fn ($q) => $q->somenteCnpj()])
            ->orderBy('nome')
            ->get(['id', 'nome', 'cor']);

        $manuais = $grupos->map(fn ($g) => [
            'id' => $g->id,
            'tipo' => 'manual',
            'cliente_id' => null,
            'nome' => $g->nome,
            'cor' => $g->cor,
            'participantes_count' => $g->participantes_count,
        ]);

        // Grupos automáticos: "Participantes de <cliente>" para cada cliente que tem
        // participantes associados. Permite selecionar as contrapartes de um cliente sem
        // misturar com a consulta do CNPJ do próprio cliente (aba Clientes).
        $clientesComParticipantes = Cliente::where('user_id', $user->id)
            ->whereHas('participantes', fn ($q) => $q->somenteCnpj())
            ->withCount(['participantes as participantes_count' => fn ($q) => $q->somenteCnpj()])
            ->orderBy('razao_social')
            ->get(['id', 'nome', 'razao_social']);

        $automaticos = $clientesComParticipantes->map(fn ($c) => [
            'id' => 'cliente:'.$c->id,
            'tipo' => 'cliente',
            'cliente_id' => $c->id,
            'nome' => 'Participantes de '.($c->razao_social ?? $c->nome),
            'cor' => '#6b7280',
            'participantes_count' => $c->participantes_count,
        ]);

        return response()->json([
            'success' => true,
            'data' => $manuais->concat($automaticos)->values(),
        ]);
    }

    /**
     * Histórico de lotes do usuário.
     */
    public function historico(Request $request)
    {
        $historicoView = $this->getViewPrefix().'historico';

        if (! view()->exists($historicoView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();

        $validated = $request->validate([
            'busca' => 'nullable|string|max:100',
            'status' => 'nullable|in:pendente,processando,finalizado,concluido,parcial,erro',
            'plano_id' => 'nullable|integer|exists:monitoramento_planos,id',
            'data_inicio' => 'nullable|date',
            'data_fim' => 'nullable|date',
        ]);

        // Lotes de consulta de CNPJ (plano_id != null). Lotes de clearance (plano_id null) têm
        // histórico próprio (/app/clearance) e resultado em nfe_consultas — não entram aqui.
        $retencaoMeses = $this->entitlements->retencaoMeses($user);
        $baseQuery = $this->consultaCnpjLotesQuery($user->id, $retencaoMeses)
            ->with('plano');

        // Um relatório é UMA linha (a do primeiro lote); os outros lotes dele vão para o retrátil.
        $relatorioNoHistorico = app(\App\Services\Relatorios\RelatorioNoHistorico::class);
        $lotesDeRelatorioOcultos = $relatorioNoHistorico->lotesOcultos($user->id);
        if ($lotesDeRelatorioOcultos !== []) {
            $baseQuery->whereNotIn('consulta_lotes.id', $lotesDeRelatorioOcultos);
        }

        if (! empty($validated['busca'])) {
            $busca = trim($validated['busca']);

            $baseQuery->where(function ($q) use ($busca) {
                $q->whereRaw('CAST(consulta_lotes.id AS TEXT) LIKE ?', ["%{$busca}%"])
                    ->orWhere('consulta_lotes.error_code', 'ilike', "%{$busca}%")
                    ->orWhere('consulta_lotes.error_message', 'ilike', "%{$busca}%")
                    ->orWhereHas('plano', fn ($plano) => $plano->where('nome', 'ilike', "%{$busca}%"));

                $buscarAlvo = function ($alvo, bool $cliente = false) use ($busca) {
                    $colunas = ['razao_social', 'nome_fantasia', 'documento'];
                    if ($cliente) {
                        $colunas[] = 'nome';
                    }
                    \App\Services\Consultas\BuscaHistorico::campos($alvo, $colunas, $busca);
                };
                $q->orWhereHas('cliente', fn ($alvo) => $buscarAlvo($alvo, true))
                    ->orWhereHas('participantes', fn ($alvo) => $buscarAlvo($alvo))
                    ->orWhereHas('resultados', function ($resultado) use ($busca, $buscarAlvo) {
                        $resultado->where(function ($alvo) use ($busca, $buscarAlvo) {
                            \App\Services\Consultas\BuscaHistorico::campos($alvo, [
                                'alvo_documento', 'resultado_dados->_alvo_contexto->nome',
                                'resultado_dados->_alvo_contexto->documento',
                                'resultado_dados->nome', 'resultado_dados->razao_social',
                                'resultado_dados->cpf', 'resultado_dados->cnpj',
                            ], $busca);
                            $alvo->orWhereHas('cliente', fn ($cliente) => $buscarAlvo($cliente, true))
                                ->orWhereHas('participante', fn ($participante) => $buscarAlvo($participante));
                        });
                    });
            });
        }

        // 🔴 O filtro segue o DESFECHO por fonte, não a coluna `status`. Filtrar por
        // `status = 'erro'` devolvia zero linha sempre: o `FecharLoteService` grava CONCLUIDO em
        // todo fechamento, mesmo no lote que estornou tudo por não ter entregue nada.
        if (! empty($validated['status'])) {
            $this->desfechoLote->aplicarFiltro(
                $baseQuery,
                ConsultaLote::isSuccessfulStatus($validated['status'])
                    ? DesfechoLoteResolver::FINALIZADO
                    : $validated['status'],
            );
        }

        if (! empty($validated['plano_id'])) {
            $baseQuery->where('plano_id', $validated['plano_id']);
        }

        if (! empty($validated['data_inicio'])) {
            $baseQuery->whereDate('created_at', '>=', $validated['data_inicio']);
        }

        if (! empty($validated['data_fim'])) {
            $baseQuery->whereDate('created_at', '<=', $validated['data_fim']);
        }

        $lotes = (clone $baseQuery)
            ->with([
                'plano:id,codigo,nome',
                'resultados' => fn ($query) => $query
                    ->select([
                        'id',
                        'consulta_lote_id',
                        'participante_id',
                        'cliente_id',
                        'resultado_dados',
                        'status',
                    ])
                    ->with([
                        'participante:id,documento,razao_social,nome_fantasia',
                        // `nome` é onde o cliente PESSOA FÍSICA guarda o nome — `razao_social`
                        // fica nulo. Sem ele na projeção, todo alvo PF virava "Consulta de 1 alvo".
                        'cliente:id,documento,razao_social,nome_fantasia,nome',
                    ])
                    ->orderBy('id')
                    ->limit(3),
                'participantes' => fn ($query) => $query
                    ->select([
                        'participantes.id',
                        'participantes.documento',
                        'participantes.razao_social',
                        'participantes.nome_fantasia',
                    ])
                    ->orderBy('consulta_lote_participantes.created_at')
                    ->orderBy('participantes.id')
                    ->limit(3),
            ])
            ->withCount([
                'resultados',
                'resultados as resultados_sucesso_count' => fn ($query) => $query
                    ->where('status', ConsultaResultado::STATUS_SUCESSO),
                'resultados as resultados_falha_count' => fn ($query) => $query
                    ->whereIn('status', [ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT]),
            ])
            ->withCount(['monitoramentoConsulta as eh_monitoramento'])
            ->orderBy('created_at', 'desc')
            ->paginate(20)
            ->withQueryString();

        // Uma query para a página inteira: quantas fontes entregaram e quantas falharam por lote.
        $contagemFontes = $this->desfechoLote->contagemPorLote(
            $lotes->getCollection()->pluck('id')->all(),
        );

        $estadosFontes = $this->historicoConsultaPresenter->estadosPorLotes($lotes->getCollection()->pluck('id')->all());

        // Busca processual nacional: a linha conta as pesquisas com os números da tela do lote
        // (mesmo desfecho da API). Uma leitura por busca nacional da página, ~10 ms cada.
        $painelBuscaNacional = app(\App\Services\Api\BuscaNacional\PainelBuscaNacional::class);

        $previewsLotes = $lotes->getCollection()
            ->mapWithKeys(fn (ConsultaLote $lote) => [
                $lote->id => $this->historicoConsultaPresenter->paraLote(
                    $lote,
                    $contagemFontes[$lote->id] ?? null,
                    $estadosFontes[$lote->id] ?? [],
                    \App\Services\Api\BuscaNacional\PainelBuscaNacional::ehBuscaNacional($lote)
                        ? $painelBuscaNacional->montar($lote)
                        : null,
                ),
            ]);

        /*
         * Quais lotes desta página trouxeram PESQUISA PROCESSUAL — os únicos que ganham o atalho
         * para `/app/processos/busca/{lote}`.
         *
         * 🔴 Aquela tela era um beco: chegava-se nela pelo redirect do JS logo após buscar por
         * CPF/CNPJ, ou pelo botão do resultado, e não havia volta. Fechada a aba, o recorte do que
         * aquela consulta trouxe só era alcançável colando a URL. Ela nasceu como PASSO de um
         * fluxo, mas guarda o que nenhuma outra tela mostra, e isso não expira.
         *
         * UMA query para a página inteira (`whereIn`), não uma por linha: o histórico é paginado e
         * um `->resultados` dentro do laço da view é o N+1 clássico desta tela.
         */
        $lotesProcessuais = ConsultaResultado::query()
            ->whereIn('consulta_lote_id', $lotes->getCollection()->pluck('id')->all())
            ->get(['consulta_lote_id', 'resultado_dados'])
            ->filter(fn (ConsultaResultado $r) => $this->temPesquisaProcessual($r))
            ->pluck('consulta_lote_id')
            ->unique()
            ->flip();

        $filtros = [
            'busca' => $validated['busca'] ?? '',
            'status' => $validated['status'] ?? '',
            'plano_id' => $validated['plano_id'] ?? '',
            'data_inicio' => $validated['data_inicio'] ?? '',
            'data_fim' => $validated['data_fim'] ?? '',
        ];

        $data = [
            'lotes' => $lotes,
            'previewsLotes' => $previewsLotes,
            'lotesProcessuais' => $lotesProcessuais,
            'relatoriosHistorico' => $relatorioNoHistorico->linhas(
                $user->id,
                $lotes->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ),
            'filtros' => $filtros,
            'filtrosAtivos' => count(array_filter($filtros, fn ($value) => $value !== null && $value !== '')),
            'relatoriosLegados' => collect([]), // Tabelas legadas removidas
            'saldoReais' => ($this->saldoService->getBalance($user)),
            'retencaoMeses' => $retencaoMeses,
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($historicoView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $historicoView,
        ], $data));
    }

    private function consultaCnpjLotesQuery(int $userId, ?int $retencaoMeses = null)
    {
        $query = ConsultaLote::query()
            ->where('user_id', $userId)
            ->deConsulta()
            ->whereDoesntHave('cliente', fn ($cliente) => $cliente->where('is_empresa_propria', true));

        // O dado não é apagado; somente deixa de aparecer enquanto estiver fora da retenção do tier.
        if ($retencaoMeses !== null) {
            $query->where('consulta_lotes.created_at', '>=', now()->subMonths($retencaoMeses));
        }

        return $query;
    }

    /**
     * Exibe o detalhe de um lote de consulta.
     */
    /**
     * Corpo da tela da busca processual nacional, para o polling da própria tela (a cada 5 s
     * enquanto a busca roda). Fragmento puro: a mesma URL do lote com cabeçalho AJAX já devolve a
     * página parcial do SPA, então o polling tem endereço próprio. `X-Busca-Terminal` diz ao front
     * quando parar.
     */
    public function painelBuscaNacional(Request $request, int $id)
    {
        $lote = ConsultaLote::where('id', $id)->where('user_id', Auth::id())->first();
        abort_if($lote === null || ! \App\Services\Api\BuscaNacional\PainelBuscaNacional::ehBuscaNacional($lote), 404);

        // Este endereço só serve o corpo (polling). Aberto na barra do navegador, sairia sem layout.
        if ($request->header('Sec-Fetch-Mode') === 'navigate') {
            return redirect()->route('app.consulta.lote.show', ['id' => $lote->id]);
        }

        $painel = app(\App\Services\Api\BuscaNacional\PainelBuscaNacional::class)->montar($lote);

        return response(view($this->getViewPrefix().'partials.busca-nacional-corpo', ['lote' => $lote, 'painel' => $painel])->render())
            ->header('Content-Type', 'text/html')
            ->header('X-Busca-Terminal', $painel['terminal'] ? '1' : '0');
    }

    public function showLote(Request $request, int $id)
    {
        $loteView = $this->getViewPrefix().'lote';

        if (! view()->exists($loteView)) {
            abort(404);
        }

        if (! Auth::check()) {
            return $this->redirectToLogin($request);
        }

        $user = Auth::user();

        $lote = ConsultaLote::with(['plano', 'cliente'])
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (! $lote) {
            abort(404);
        }

        // Busca processual nacional (20/11/2026): ~97 pesquisas viravam ~97 cards. A tela própria é
        // um mapa por estado; `?visao=completa` mantém a tela de sempre (reconsulta, exportação).
        if (\App\Services\Api\BuscaNacional\PainelBuscaNacional::ehBuscaNacional($lote) && $request->query('visao') !== 'completa') {
            $data = ['lote' => $lote, 'painel' => app(\App\Services\Api\BuscaNacional\PainelBuscaNacional::class)->montar($lote)];
            $view = $this->getViewPrefix().'busca-nacional';

            if ($this->isAjaxRequest($request)) {
                return response(view($view, $data)->render())->header('Content-Type', 'text/html');
            }

            return view(self::AUTH_LAYOUT_VIEW, array_merge(['initialView' => $view], $data));
        }

        // Lotes de clearance (plano_id null SEM fontes_selecionadas) não pertencem à consulta de
        // CNPJ — o resultado vive em nfe_consultas/cte_consultas, não em consulta_resultados. Sem
        // isto, esta tela fica "verificando" pra sempre. Redireciona pra tela de resultado do
        // clearance. Lote AVULSO por fontes (advocacia) tem plano_id null mas É desta tela.
        if ($lote->plano_id === null && ! $lote->ehAvulsoPorFontes()) {
            return redirect()->route('app.clearance.notas.resultado', ['consultaLoteId' => $lote->id]);
        }

        $statusLote = ConsultaLote::normalizeStatus($lote->status);
        $statusMeta = $this->getConsultaLoteStatusMeta($statusLote);
        if ($lote->ehAvulsoPorFontes()) {
            $catalogoFontes = app(\App\Services\Advocacia\CatalogoFontesAvulsas::class);
            $documentosAlvo = $lote->resultados()
                ->with(['participante:id,documento', 'cliente:id,documento'])
                ->get(['id', 'participante_id', 'cliente_id'])
                ->map(fn (ConsultaResultado $resultado) => $resultado->participante?->documento
                    ?: $resultado->cliente?->documento)
                ->toBase()
                // Participantes já estão no pivot antes de o worker criar consulta_resultados.
                ->merge($lote->participantes()->pluck('documento'))
                ->filter()
                ->unique()
                ->values();
            $tiposAlvo = $documentosAlvo
                ->map(fn (string $documento) => strlen(Documento::normalizar($documento)) === 11 ? 'PF' : 'PJ')
                ->unique()
                ->values();

            // Antes do worker persistir o contexto, uma seleção exclusivamente PF já permite
            // reconstruir o strip correto. Se houver qualquer PJ, preserva a etapa cadastral
            // automática desse tipo.
            $tipoEtapas = $tiposAlvo->contains('PJ')
                ? 'PJ'
                : ($tiposAlvo->contains('PF') ? 'PF' : null);
            if ($tipoEtapas === null) {
                $selecionadas = (array) $lote->fontes_selecionadas;
                $soPf = $selecionadas !== [] && collect($selecionadas)->every(
                    fn (string $chave) => $catalogoFontes->aceitaTipo($chave, 'PF')
                        && ! $catalogoFontes->aceitaTipo($chave, 'PJ'),
                );
                $tipoEtapas = $soPf ? 'PF' : 'PJ';
            }

            $etapas = $catalogoFontes->etapasDe((array) $lote->fontes_selecionadas, $tipoEtapas);
        } else {
            $etapas = $lote->plano?->resolvedEtapas() ?? [];
        }
        $contadores = $lote->getContadoresResultados();
        $perPageResultados = 20;
        $temResultadosNoLote = false;

        $resultados = new LengthAwarePaginator(
            collect(),
            0,
            $perPageResultados,
            LengthAwarePaginator::resolveCurrentPage('page_resultados'),
            [
                'path' => $request->url(),
                'pageName' => 'page_resultados',
            ]
        );
        $aguardaPersistencia = $statusLote === ConsultaLote::STATUS_FINALIZADO && $contadores['total'] === 0;
        $resumo = [
            'total_lote' => (int) $lote->total_participantes,
            'total_resultados' => (int) $contadores['total'],
            'sucesso' => (int) $contadores['sucesso'],
            'erro' => (int) $contadores['erro'],
            'com_parecer' => 0,
        ];
        $analise = null;
        $temProcessual = false;
        $resultadoResumoTela = null;
        $valorEstornadoLote = 0.0;

        if ($statusLote === ConsultaLote::STATUS_FINALIZADO && ! $aguardaPersistencia) {
            // O ledger é a fonte da verdade do dinheiro. Mostrar o valor realmente devolvido
            // separa "não encontrou" (consulta entregue e cobrada) de "não concluiu" (falha com
            // estorno) sem inferir cobrança pelo status da linha.
            $valorEstornadoLote = (float) SaldoTransacao::query()
                ->where('source_type', ConsultaLote::class)
                ->where('source_id', $lote->id)
                ->where('type', 'consulta_refund')
                ->sum('amount');

            $resultadosDetalhe = $this->buildConsultaLoteResultadosDetalhe($lote);
            $temResultadosNoLote = $resultadosDetalhe->isNotEmpty();
            $resumo['com_parecer'] = $resultadosDetalhe
                ->filter(fn (array $resultado) => ($resultado['parecer_count'] ?? 0) > 0)
                ->count();

            if ($temResultadosNoLote) {
                $analise = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->analiseLote($resultadosDetalhe);
                $temProcessual = $this->loteTemPesquisaProcessual($resultadosDetalhe);
                $resultadoResumoTela = $this->resumoPublicoDoLote($resultadosDetalhe, $valorEstornadoLote);
                $resultados = $this->paginateConsultaLoteResultados($resultadosDetalhe, $perPageResultados, $request);
            }
        }

        // "Consultar novamente" (lote NOVO — histórico preservado). DOIS MODOS, porque são dois
        // produtos e oferecer o errado cobra a coisa errada:
        //  · `tela` (à la carte) — link para a tela de consulta já preenchida com alvos, fontes e
        //    os dados do lote, editáveis (`ReconsultaPelaTela`, 2026-10-14). Era um modal que
        //    refazia tudo a preço cheio com os parâmetros congelados — repetia a UF errada do
        //    lote 930 sem deixar corrigir;
        //  · `plano` (legado) — modal com a escada de planos.
        $reconsultaTudo = null;
        if ($statusLote === ConsultaLote::STATUS_FINALIZADO) {
            $reconsultaTudo = $lote->ehAvulsoPorFontes()
                ? app(\App\Services\Consultas\ReconsultaPelaTela::class)->oferta($lote, (int) $user->id)
                : $this->reconsultaTudoPorPlano($lote, $user);
        }

        // Lote à la carte entrou na reconsulta manual em 2026-08-11: o preço vem POR FONTE com
        // erro (o unitário cobrado × desconto), não do plano — que nesse lote é null e fazia a
        // conta dar R$ 0,00. Ver RetryConsultaService.
        $retryPendentes = $this->comValoresRetry($temResultadosNoLote
            ? app(\App\Services\Consultas\RetryConsultaService::class)->pendentesRetry($lote)
            : ['elegiveis' => [], 'inelegiveis' => [], 'total_preco_creditos' => 0]);

        // Consultas PENDURADAS deste lote (docs/plataforma/camada-consultas/saude-fontes.md): a origem não entregou, o
        // valor está retido e o sistema retesta sozinho. Sem mostrar isso, o usuário vê a fonte
        // faltando no resultado e tenta de novo — pagando por algo que já vai chegar.
        $penduradas = \App\Models\ConsultaPendencia::where('referencia_id', $lote->id)
            ->where('user_id', $user->id)
            ->aguardando()
            ->orderBy('proximo_reteste_em')
            ->get();

        // Células que a matriz de aplicabilidade tirou DESTE lote, agregadas por fonte.
        //
        // 🔴 Sem isto o lote parcial era indistinguível de um lote cheio: o POST devolvia o
        // resumo, mas o front redireciona na hora e o corpo se perdia. Exclusão por TIPO o
        // usuário já vê antes de pagar (card e revisão); por dado faltando ou preço não cotado,
        // não via em lugar nenhum — descobria pela fonte ausente no resultado e reconsultava,
        // pagando de novo. docs/plataforma/camada-consultas/aplicabilidade-por-alvo.md
        $naoAplicadas = [];
        foreach (ConsultaResultado::where('consulta_lote_id', $lote->id)->pluck('resultado_dados') as $dados) {
            foreach ((array) (($dados ?? [])['_fontes_excluidas'] ?? []) as $chave => $exclusao) {
                $naoAplicadas[$chave] ??= [
                    'nome' => \App\Support\NomeFonte::de($chave),
                    'detalhe' => (string) ($exclusao['detalhe'] ?? ''),
                    'alvos' => 0,
                ];
                $naoAplicadas[$chave]['alvos']++;
            }
        }
        // Piora primeiro não cabe aqui (não há veredito): ordena pelo que atingiu mais alvos.
        uasort($naoAplicadas, fn (array $a, array $b) => $b['alvos'] <=> $a['alvos']);

        // Deep-link vindo de Meus Arquivos (`?fonte=cnd_federal`): o card daquela fonte nasce
        // aberto e a tela rola até ele. Sem isto, o comprovante levava ao topo de um mosaico de
        // cards fechados — a referência existia, mas parava a um passo do lugar certo.
        $fonteDestaque = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $request->query('fonte', ''))) ?: null;

        $data = [
            'esperaDocumentos' => app(\App\Services\Consultas\EsperaDocumentoPresenter::class)->snapshot($lote),
            'redeOficial' => app(\App\Services\Consultas\RedeOficialPresenter::class)->snapshot($lote),
            'fonteDestaque' => $fonteDestaque,
            'fontesNaoAplicadas' => $naoAplicadas,
            'penduradas' => $penduradas,
            'lote' => $lote,
            'clienteLoteLabel' => $this->clienteLoteLabel($lote),
            'statusLote' => $statusLote,
            'statusMeta' => $statusMeta,
            'etapas' => $etapas,
            'resumo' => $resumo,
            'analise' => $analise,
            'resultados' => $resultados,
            'temResultadosNoLote' => $temResultadosNoLote,
            'aguardaPersistencia' => $aguardaPersistencia,
            'reconsultaTudo' => $reconsultaTudo,
            'saldoReais' => ($this->saldoService->getBalance($user)),
            'retryPendentes' => $retryPendentes,
            // Falha nossa já estornada (`fatal`), que a reconsulta com desconto não cobre: modal e
            // lote novo, sem passar pela tela de seleção (`TentarNovamenteLote`, 20/11/2026).
            'tentarNovamente' => $statusLote === ConsultaLote::STATUS_FINALIZADO && $temResultadosNoLote
                ? app(\App\Services\Consultas\TentarNovamenteLote::class)->oferta($lote, (int) $user->id, $retryPendentes)
                : null,
            'resultadoResumoTela' => $resultadoResumoTela,
            'valorEstornadoLote' => $valorEstornadoLote,
            'temProcessual' => $temProcessual,
        ];

        if ($this->isAjaxRequest($request)) {
            $renderedView = view($loteView, $data)->render();

            return response($renderedView)->header('Content-Type', 'text/html');
        }

        return view(self::AUTH_LAYOUT_VIEW, array_merge([
            'initialView' => $loteView,
        ], $data));
    }

    /**
     * Este resultado tem bloco de PESQUISA PROCESSUAL?
     *
     * Lê as chaves do `resultado_dados` direto, sem montar a fita de certidões: aqui a pergunta é
     * binária e roda sobre a página inteira do histórico. Quem responde continua sendo o
     * `ResultadoDetalhePresenter` — a mesma autoridade do card e do botão do resultado, para as
     * três telas nunca discordarem sobre o que é pesquisa e o que é certidão.
     */
    private function temPesquisaProcessual(ConsultaResultado $resultado): bool
    {
        $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
        $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];

        foreach (array_keys($dados) as $chave) {
            if (! str_starts_with((string) $chave, '_') && $presenter->ehPesquisaProcessual((string) $chave)) {
                return true;
            }
        }

        return false;
    }

    /**
     * O lote trouxe PESQUISA PROCESSUAL? É o que decide se a ponte para `/app/processos` aparece.
     *
     * Lê a fita de certidões que o `buildConsultaLoteResultadosDetalhe` já montou — nenhuma
     * consulta nova ao banco e nenhuma segunda lista de "quais fontes são processuais": quem
     * responde é o `ResultadoDetalhePresenter`, o mesmo que decide o vocabulário "N processos"
     * dentro do card.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $resultadosDetalhe
     */
    private function loteTemPesquisaProcessual($resultadosDetalhe): bool
    {
        $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);

        foreach ($resultadosDetalhe as $linha) {
            foreach ((array) ($linha['certidoes'] ?? []) as $chip) {
                $chave = (string) ($chip['chave'] ?? '');

                if ($chave !== '' && $presenter->ehPesquisaProcessual($chave)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * "Consultar novamente" do lote de PLANO (legado): alvos CNPJ do lote + escada de planos.
     *
     * @return array<string, mixed>|null
     */
    private function reconsultaTudoPorPlano(ConsultaLote $lote, $user): ?array
    {
        $rows = ConsultaResultado::where('consulta_lote_id', $lote->id)
            ->get(['participante_id', 'cliente_id']);

        $participanteIds = Participante::where('user_id', $user->id)
            ->somenteCnpj()
            ->whereIn('id', $rows->pluck('participante_id')->filter()->unique()->values())
            ->pluck('id')->values()->all();

        $clienteIds = Cliente::where('user_id', $user->id)
            ->whereIn('id', $rows->pluck('cliente_id')->filter()->unique()->values())
            ->whereRaw(Documento::sqlEhCnpj('documento'))
            ->pluck('id')->values()->all();

        $totalAlvos = count($participanteIds) + count($clienteIds);
        if ($totalAlvos === 0) {
            return null;
        }

        // is_active resolve via PlanoCatalog (accessor) — filtrar em PHP, não em SQL (DB stale).
        $planos = MonitoramentoPlano::all()
            ->filter(fn ($p) => (bool) $p->is_active)
            ->sortBy('custo_creditos')
            ->values()
            ->map(function ($p) {
                $unit = $this->pricingCatalogService->getProductPriceByPlan($p);

                return [
                    'id' => $p->id,
                    'codigo' => $p->codigo,
                    'nome' => $p->nome,
                    'valor_unitario_reais' => ($unit),
                    'rotulo_preco' => \App\Support\Dinheiro::brl(($unit)),
                ];
            })->all();

        return [
            'modo' => 'plano',
            'participante_ids' => $participanteIds,
            'cliente_ids' => $clienteIds,
            'total_alvos' => $totalAlvos,
            'planos' => $planos,
        ];
    }

    /**
     * Lista as fontes com falha do lote que podem ser reconsultadas (50% off) + as inelegíveis.
     * Vale para os dois formatos de lote: à la carte precifica por fonte, plano por CNPJ.
     */
    public function retryPendentes(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        $lote = ConsultaLote::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        $pend = app(\App\Services\Consultas\RetryConsultaService::class)->pendentesRetry($lote);
        $saldo = $this->saldoService->getBalance($user);

        // `?html=1`: o modal de reconsulta abre com spinner e busca aqui o corpo/rodapé já
        // renderizados — lista e preço saem do estado da hora do clique, não do load da página.
        if ($request->boolean('html')) {
            $dados = ['lote' => $lote, 'retryPendentes' => $this->comValoresRetry($pend), 'saldoReais' => $saldo,
                // "Não repetimos sozinho" aponta para o Consultar novamente: no lote à la carte é a
                // tela preenchida, não a consulta em branco.
                'reconsultaUrl' => $lote->ehAvulsoPorFontes()
                    ? (app(\App\Services\Consultas\ReconsultaPelaTela::class)->oferta($lote, (int) $user->id)['url'] ?? null)
                    : null];

            return response()->json([
                'corpo' => view('autenticado.consulta.partials._retry-corpo', $dados)->render(),
                'rodape' => view('autenticado.consulta.partials._retry-rodape', $dados)->render(),
            ]);
        }

        return response()->json(array_merge($pend, [
            'saldo' => $saldo,
        ]));
    }

    /** Valores em R$ que as views do modal de reconsulta leem (total e por alvo). */
    private function comValoresRetry(array $pend): array
    {
        $pend['valor_total_reais'] = $pend['total_preco_creditos'] ?? 0;
        $pend['alvos'] = collect($pend['alvos'] ?? [])->map(function (array $alvo) {
            $alvo['valor_reais'] = $alvo['preco_creditos'] ?? 0;

            return $alvo;
        })->all();

        return $pend;
    }

    /**
     * Cobra (fonte × 50% off no lote à la carte; plano × 50% off por CNPJ no lote de plano) e
     * re-despacha a reconsulta SÓ das fontes que falharam de cada CNPJ. Backend-autoritativo: não
     * recebe seleção do front (o usuário apenas confirma). Valida ownership, saldo e protege
     * contra duplo-clique (lock por user+lote).
     */
    /**
     * Pendura no card da fonte INDISPONÍVEL o formulário "informe e continue" quando o que falta
     * é um dado do alvo que o usuário pode dar (ex.: inscrição municipal). Só em lote à la carte
     * finalizado com a fonte na seleção — é o que `CompletarEntradaFonteService` aceita.
     *
     * @param  array<int, array<string, mixed>>  $blocos
     * @return array<int, array<string, mixed>>
     */
    private function comEntradaPendente(array $blocos, ConsultaLote $lote, ConsultaResultado $resultado, $participante, $cliente): array
    {
        $alvo = $participante ?? $cliente;
        if ($alvo === null || ! $lote->ehAvulsoPorFontes()
            || ConsultaLote::normalizeStatus($lote->status) !== ConsultaLote::STATUS_FINALIZADO) {
            return $blocos;
        }

        $registry = app(\App\Services\Consultas\FonteRegistry::class);
        $dados = (array) ($resultado->resultado_dados ?? []);
        $contexto = (array) ($dados['_alvo_contexto'] ?? []);

        foreach ($blocos as $i => $bloco) {
            $chave = (string) ($bloco['chave'] ?? '');
            // O bloco apresentado não carrega o status; o dado bruto da fonte, sim.
            if (strtoupper((string) ($dados[$chave]['status'] ?? '')) !== 'INDISPONIVEL'
                || ! in_array($chave, (array) $lote->fontes_selecionadas, true)) {
                continue;
            }

            $fonte = $registry->get($chave);
            if ($fonte === null || ! method_exists($fonte, 'entradaPendente')) {
                continue;
            }

            $pedido = $fonte->entradaPendente($contexto + [
                'cnpj' => $contexto['documento'] ?? null,
                'inscricao_municipal' => $alvo->inscricao_municipal ?? null,
            ]);
            if ($pedido === null) {
                continue;
            }

            $blocos[$i]['pede_entrada'] = $pedido + [
                'url' => route('app.consulta.lote.completar-entrada', ['id' => $lote->id]),
                'alvo_tipo' => $participante ? 'participante' : 'cliente',
                'alvo_id' => $alvo->id,
                'fonte' => $chave,
            ];
        }

        return $blocos;
    }

    /**
     * Informa o dado que uma fonte pediu no card (hoje: inscrição municipal da CND Municipal) e
     * roda só aquela fonte para aquele alvo. Ver `CompletarEntradaFonteService`.
     */
    public function completarEntrada(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        $lote = ConsultaLote::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        $dados = $request->validate([
            'alvo_tipo' => ['required', 'string', 'in:participante,cliente'],
            'alvo_id' => ['required', 'integer'],
            'fonte' => ['required', 'string', 'max:80'],
            'campo' => ['required', 'string', 'max:40'],
            'valor' => ['required', 'string', 'max:30'],
        ]);

        $lock = Cache::lock("consulta_retry_lock:{$user->id}:{$lote->id}", 10);
        abort_unless($lock->get(), 409, 'Esta consulta já está sendo atualizada.');

        try {
            $r = app(\App\Services\Consultas\CompletarEntradaFonteService::class)->executar(
                $lote, $dados['alvo_tipo'], (int) $dados['alvo_id'], $dados['fonte'], $dados['campo'], $dados['valor'],
            );
        } finally {
            $lock->release();
        }

        return response()->json([
            'success' => true,
            'valor_cobrado_reais' => $r['creditos'],
            'novo_saldo_reais' => $this->saldoService->getBalance($user->fresh()),
        ]);
    }

    public function retryExecutar(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        $lote = ConsultaLote::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        $lock = Cache::lock("consulta_retry_lock:{$user->id}:{$lote->id}", 10);
        abort_unless($lock->get(), 409, 'Reconsulta já em andamento.');

        try {
            $r = app(\App\Services\Consultas\RetryConsultaService::class)->executar($lote);
        } finally {
            $lock->release();
        }

        return response()->json([
            'success' => true,
            'valor_cobrado_reais' => ($r['creditos']),
            'novo_saldo_reais' => ($this->saldoService->getBalance($user->fresh())),
            'redirect_url' => route('app.consulta.lote.show', ['id' => $lote->id]),
            // RetryConsultaService::executar() troca o tab_id do lote (strip novo pro batch de
            // retry) — sem devolver o valor atualizado aqui, o front continua ouvindo o SSE do
            // tab_id antigo e o progresso real nunca chega (cai pro polling de 5s em 5s).
            'tab_id' => $lote->tab_id,
        ]);
    }

    /** Releitura autorizada de uma resposta do próprio lote, sem chamada externa. */
    public function respostaRede(Request $request, int $id, int $resultado): JsonResponse
    {
        $lote = ConsultaLote::where('user_id', Auth::id())->findOrFail($id);
        $row = $lote->resultados()->with([
            'participante' => fn ($q) => $q->where('user_id', $lote->user_id),
            'cliente' => fn ($q) => $q->where('user_id', $lote->user_id),
        ])->findOrFail($resultado);
        $fonte = (string) $request->query('fonte', '');
        $snapshot = app(\App\Services\Consultas\RedeOficialPresenter::class)->snapshotDoLote($lote);
        $alvo = collect($snapshot['alvos'])->firstWhere('resultado_id', $row->id);
        $item = collect($alvo['fontes'] ?? [])->firstWhere('chave', $fonte);
        abort_unless($item && $item['disponivel'], 404);
        $registry = app(\App\Services\Consultas\FonteRegistry::class);
        $chaves = array_unique(array_merge([$fonte, $item['executada']], $registry->get($item['executada'])?->fornece() ?? []));
        $presenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);
        $blocos = array_values(array_filter($presenter->blocos($row), fn ($b) => in_array($b['chave'] ?? '', $chaves, true)));

        return response()->json(['success' => true, 'html' => view('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => $blocos, 'certidoes' => [], 'resumo' => null,
        ])->render()]);
    }

    /** Retorna status atual do lote e releituras autorizadas de respostas persistidas. */
    public function statusLote(Request $request, int $id): JsonResponse
    {
        if ($request->has('resposta_id')) {
            $request->validate(['resposta_id' => 'required|integer|min:1', 'fonte' => 'required|string|max:100']);

            return $this->respostaRede($request, $id, (int) $request->query('resposta_id'));
        }

        $lote = ConsultaLote::where('id', $id)->where('user_id', Auth::id())->first();

        if (! $lote) {
            return response()->json(['success' => false], 404);
        }

        if ($request->boolean('cnd_multiuf')) {
            $cndUfs = app(\App\Services\Consultas\CndEstadualMultiUfPresenter::class)->snapshot($lote);

            return response()->json([
                'success' => true, 'pendente' => $cndUfs['pendente'],
                'html' => view('autenticado.consulta.partials._cnd-multiuf-cards', compact('cndUfs'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        if ($request->boolean('espera_documentos')) {
            $esperaDocumentos = app(\App\Services\Consultas\EsperaDocumentoPresenter::class)->snapshot($lote);

            return response()->json([
                'success' => true,
                'espera_documentos' => $esperaDocumentos,
                'html' => view('autenticado.consulta.partials._espera-documentos', compact('esperaDocumentos'))->render(),
            ])->header('Cache-Control', 'private, no-store');
        }

        $totalResultados = $lote->resultados()->count();
        $redeOficial = app(\App\Services\Consultas\RedeOficialPresenter::class)->snapshot($lote);
        $cacheData = null;

        if (! empty($lote->tab_id)) {
            $cacheKey = "progresso:{$lote->user_id}:{$lote->tab_id}";
            $cached = Cache::get($cacheKey);

            if (is_array($cached)) {
                $cacheStatus = $cached['status'] ?? null;
                $loteStatus = $lote->status;

                $loteAberto = in_array($loteStatus, [ConsultaLote::STATUS_PROCESSANDO, ConsultaLote::STATUS_PENDENTE], true);
                $cacheIntermediario = in_array($cacheStatus, [ConsultaLote::STATUS_PROCESSANDO, ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_CONCLUIDO], true);
                $cacheTerminalCompativel = $cacheStatus === ConsultaLote::STATUS_ERRO
                    ? $loteStatus === ConsultaLote::STATUS_ERRO
                    : $cacheStatus === ConsultaLote::STATUS_FINALIZADO && $lote->isFinalizado();

                $shouldUseCache = ($cacheIntermediario && $loteAberto) || $cacheTerminalCompativel;

                if ($shouldUseCache) {
                    $cacheData = $cached;
                }
            }
        }

        if ($cacheData) {
            $ultimaEtapaConcluida = $cacheData['ultima_etapa_concluida']
                ?? $this->inferUltimaEtapaConcluidaFromStatusSnapshot($cacheData);

            return response()->json([
                'success' => true,
                'rede' => $redeOficial,
                'status' => $cacheData['status'] ?? $lote->status,
                'progresso' => (int) ($cacheData['progresso'] ?? 0),
                'mensagem' => $cacheData['mensagem'] ?? null,
                'etapa' => $cacheData['etapa'] ?? null,
                'total_etapas' => $cacheData['total_etapas'] ?? null,
                'etapa_label' => $cacheData['etapa_label'] ?? null,
                'etapas_puladas' => $cacheData['etapas_puladas'] ?? [],
                'trilha_etapas' => $cacheData['trilha_etapas'] ?? null,
                'ultima_etapa_concluida' => $ultimaEtapaConcluida,
                'consulta_lote_id' => $cacheData['consulta_lote_id'] ?? $lote->id,
                'updated_at' => $cacheData['updated_at'] ?? null,
                'total_participantes' => $lote->total_participantes,
                'total_resultados' => $totalResultados,
                'ui_error' => $cacheData['ui_error'] ?? null,
            ]);
        }

        $status = ConsultaLote::normalizeStatus($lote->status);
        $mensagem = in_array($status, [ConsultaLote::STATUS_PENDENTE, ConsultaLote::STATUS_PROCESSANDO], true)
            ? 'Aguardando atualização do provedor...'
            : ($status === ConsultaLote::STATUS_ERRO ? $lote->publicErrorMessage() : null);
        $progresso = ConsultaLote::isSuccessfulStatus($lote->status) ? 100 : 0;

        return response()->json([
            'success' => true,
            'rede' => $redeOficial,
            'status' => $status,
            'progresso' => $progresso,
            'mensagem' => $mensagem,
            'etapa' => null,
            'total_etapas' => null,
            'etapa_label' => null,
            'etapas_puladas' => [],
            'trilha_etapas' => null,
            'ultima_etapa_concluida' => null,
            'consulta_lote_id' => $lote->id,
            'total_participantes' => $lote->total_participantes,
            'total_resultados' => $totalResultados,
            'ui_error' => $status === ConsultaLote::STATUS_ERRO ? $lote->publicErrorUi() : null,
        ]);
    }

    /**
     * Retorna resultados individuais de um lote (para exibição inline).
     */
    public function resultadosLote(Request $request, int $id): JsonResponse
    {
        $lote = ConsultaLote::where('id', $id)
            ->where('user_id', Auth::id())
            ->first();

        if (! $lote) {
            return response()->json(['success' => false], 404);
        }

        $resultados = $lote->resultados()
            ->with('participante:id,documento,razao_social,uf,crt,regime_tributario')
            ->get();

        $parecerService = app(ParecerFiscalService::class);

        return response()->json([
            'success' => true,
            'lote_id' => $lote->id,
            'total' => $resultados->count(),
            'resultados' => $resultados->map(function ($r) use ($parecerService) {
                $parecerResumo = $r->isSucesso()
                    ? $parecerService->gerarResumo($r->getParecerFiscalPayload())
                    : [];

                $ehCpf = \App\Support\Documento::ehCpf($r->participante?->documento);

                return [
                    'participante' => [
                        'id' => $r->participante?->id,
                        'cnpj' => $r->participante?->documento,
                        'documento_formatado' => $r->participante?->cnpj_formatado ?: $r->participante?->documento,
                        'razao_social' => $r->participante?->razao_social,
                        'uf' => $r->participante?->uf,
                    ],
                    'is_cpf' => $ehCpf,
                    'status' => $r->status,
                    'error_message' => $r->publicErrorMessage(),
                    'mensagem_exibivel' => $r->getMensagemExibivel(),
                    'situacao_cadastral' => $r->getDado('situacao_cadastral'),
                    'regime_tributario' => $ehCpf ? null : $r->getRegimeTributarioLabel(),
                    'regime_tributario_nota' => $ehCpf ? null : $r->getDado('regime_tributario_nota'),
                    'simples_nacional' => $r->getDado('simples_nacional'),
                    'mei' => $r->getDado('mei'),
                    'cnd_federal' => $this->cndFederalComAnalise($r->getDado('cnd_federal')),
                    'crf_fgts' => $r->getDado('crf_fgts'),
                    'cndt' => $r->getDado('cndt'),
                    'cnd_estadual' => $r->getDado('cnd_estadual'),
                    'parecer' => $parecerResumo,
                ];
            }),
        ]);
    }

    /**
     * Anexa indeterminado/label/hex/motivo (CndFederal) ao payload de CND Federal.
     * Para status não-indeterminado retorna o valor original intacto.
     */
    private function cndFederalComAnalise(mixed $cnd): mixed
    {
        $analise = CndFederal::analisar($cnd);

        if (! $analise['indeterminado']) {
            return $cnd;
        }

        $base = is_array($cnd) ? $cnd : [];

        return array_merge($base, [
            'indeterminado' => true,
            'label' => $analise['label'],
            'hex' => $analise['hex'],
            'motivo' => $analise['motivo'],
        ]);
    }

    /**
     * Verifica se a requisição é AJAX (navegação SPA).
     */
    private function getConsultaLoteStatusMeta(?string $status): array
    {
        return match (ConsultaLote::normalizeStatus($status)) {
            ConsultaLote::STATUS_FINALIZADO => ['label' => 'Finalizado', 'hex' => '#047857'],
            ConsultaLote::STATUS_PROCESSANDO => ['label' => 'Processando', 'hex' => '#b45309'],
            ConsultaLote::STATUS_ERRO => ['label' => 'Erro', 'hex' => '#dc2626'],
            default => ['label' => 'Pendente', 'hex' => '#9ca3af'],
        };
    }

    /**
     * Cliente do lote para o resumo operacional.
     *
     * `consulta_lotes.cliente_id` só é preenchido quando a consulta foi disparada COM escopo de
     * cliente; na consulta à la carte (alvo digitado ou participante da carteira) ele fica null e o
     * KPI exibia "Não informado" mesmo quando todo alvo do lote pertence a um cliente cadastrado.
     * Aqui o vínculo é derivado dos alvos: `consulta_resultados.cliente_id` ou o `cliente_id` do
     * participante consultado.
     *
     * @return array{label: string, titulo: ?string, url: ?string, propria: bool}
     */
    private function clienteLoteLabel(ConsultaLote $lote): array
    {
        if ($lote->cliente) {
            return $this->clienteKpi($lote->cliente);
        }

        $alvos = ConsultaResultado::where('consulta_lote_id', $lote->id)
            ->get(['cliente_id', 'participante_id']);

        $clienteIds = $alvos->pluck('cliente_id')->filter();
        $participanteIds = $alvos->pluck('participante_id')->filter()->unique()->values();

        if ($participanteIds->isNotEmpty()) {
            $clienteIds = $clienteIds->merge(
                Participante::where('user_id', $lote->user_id)
                    ->whereIn('id', $participanteIds)
                    ->whereNotNull('cliente_id')
                    ->pluck('cliente_id')
            );
        }

        $clienteIds = $clienteIds->unique()->values();
        if ($clienteIds->isEmpty()) {
            return ['label' => 'Não informado', 'titulo' => null, 'url' => null, 'propria' => false];
        }

        // Lote multi-cliente não cabe num KPI de uma linha: mostra a contagem, sem link (não há
        // um cliente único para onde ir).
        if ($clienteIds->count() > 1) {
            return ['label' => $clienteIds->count().' clientes', 'titulo' => null, 'url' => null, 'propria' => false];
        }

        $cliente = Cliente::where('user_id', $lote->user_id)->find($clienteIds->first());

        return $cliente === null
            ? ['label' => 'Não informado', 'titulo' => null, 'url' => null, 'propria' => false]
            : $this->clienteKpi($cliente);
    }

    /**
     * KPI do cliente: nome ENCURTADO (razão social inteira estourava o tile e empurrava a grade),
     * nome completo no `title` e link para a ficha.
     *
     * 🔴 A EMPRESA PRÓPRIA vai marcada. Ela é um `Cliente` como qualquer outro no banco
     * (`EnsureEmpresaPropriaExists` cria a linha), então o tile exibia a razão social dela sem
     * dizer que a consulta era sobre o próprio negócio de quem olha — indistinguível de um cliente
     * da carteira com nome parecido. Quem paga precisa saber que gastou consultando a si mesmo.
     *
     * @return array{label: string, titulo: ?string, url: ?string, propria: bool}
     */
    private function clienteKpi(Cliente $cliente): array
    {
        $nome = trim((string) ($cliente->razao_social ?: $cliente->nome));
        $propria = (bool) $cliente->is_empresa_propria;

        if ($nome === '') {
            return [
                'label' => $propria ? 'Minha empresa' : 'Não informado',
                'titulo' => null,
                'url' => $propria ? route('app.cliente.detalhes', ['id' => $cliente->id]) : null,
                'propria' => $propria,
            ];
        }

        return [
            'label' => \Illuminate\Support\Str::limit($nome, 28),
            'titulo' => $nome,
            'url' => route('app.cliente.detalhes', ['id' => $cliente->id]),
            'propria' => $propria,
        ];
    }

    private function buildConsultaLoteResultadosDetalhe(ConsultaLote $lote, bool $agruparUfs = true): Collection
    {
        $grupo = $lote->resultado_resumo['cnd_multiuf']['grupo'] ?? null;
        if ($agruparUfs && $grupo) {
            $porAlvo = [];
            $relacionados = ConsultaLote::where('user_id', $lote->user_id)
                ->where('resultado_resumo->cnd_multiuf->grupo', $grupo)->orderBy('id')->get();
            foreach ($relacionados as $relacionado) {
                $uf = $relacionado->resultado_resumo['cnd_multiuf']['uf'];
                foreach ($this->buildConsultaLoteResultadosDetalhe($relacionado, false) as $resultado) {
                    $identidade = $resultado['cnpj'] ?: 'resultado:'.$resultado['colaboracao_resultado_id'];
                    foreach ($resultado['detalhe_blocos'] as &$bloco) {
                        if (in_array($bloco['chave'] ?? '', ['cnd_estadual', 'cnd_estadual_direta_mg'], true) && $uf !== 'outras') {
                            $bloco['titulo'] = 'CND Estadual · '.$uf.' · '.\App\Support\Uf::nome($uf);
                            $bloco['marca_institucional'] = \App\Support\Consultas\MarcaCnd::para('cnd_estadual', ['uf' => $uf]);
                        }
                    }
                    unset($bloco);
                    if (! isset($porAlvo[$identidade])) {
                        $porAlvo[$identidade] = $resultado;

                        continue;
                    }
                    $anterior = &$porAlvo[$identidade];
                    $anterior['detalhe_blocos'] = collect(array_merge($anterior['detalhe_blocos'], $resultado['detalhe_blocos']))
                        ->unique(fn ($bloco) => in_array($bloco['chave'] ?? '', ['cnd_estadual', 'cnd_estadual_direta_mg'], true)
                            ? $bloco['titulo'] : ($bloco['chave'] ?? $bloco['titulo']))->values()->all();
                    $anterior['parecer'] = array_merge($anterior['parecer'], $resultado['parecer']);
                    $anterior['parecer_count'] = count($anterior['parecer']);
                    $anterior['sem_resultado'] = $anterior['sem_resultado'] && $resultado['sem_resultado'];
                    $anterior['status_label'] = 'Confira o resultado de cada UF';
                    unset($anterior);
                }
            }

            return collect(array_values($porAlvo))->map(fn ($resultado) => $this->comCadastroSalvoCnd($resultado, $lote));
        }
        $parecerService = app(ParecerFiscalService::class);
        $detalhePresenter = app(\App\Services\Consultas\ResultadoDetalhePresenter::class);

        $resultados = $lote->resultados()
            ->with([
                'participante:id,documento,razao_social,uf,crt,regime_tributario',
                'participante.score',
                'cliente:id,documento,nome,razao_social,uf',
            ])
            ->orderByDesc('consultado_em')
            ->orderBy('id')
            ->get();

        $participanteIds = $resultados->pluck('participante_id')->filter()->unique()->values()->all();
        $clienteIds = $resultados->pluck('cliente_id')->filter()->unique()->values()->all();
        $fiscalResumos = app(\App\Services\Consultas\ParticipanteFiscalResumoService::class)
            ->paraParticipantes($lote->user_id, $participanteIds, comCfops: true, comProdutos: true, comNotas: true);
        $clienteResumos = app(\App\Services\Consultas\ClienteFiscalResumoService::class)
            ->paraClientes($lote->user_id, $clienteIds);

        // Fontes de regularidade que o plano deste lote inclui. Usado p/ marcar como "Falhou"
        // a certidão pedida mas que não retornou (code retry/fatal da InfoSimples → chave ausente)
        // em vez de exibi-la como "—" (indistinguível de fora do plano). No lote avulso as
        // esperadas vêm da seleção à la carte, não de plano.
        $esperadasCert = $lote->ehAvulsoPorFontes()
            ? $detalhePresenter->esperadasDoPlano((array) $lote->fontes_selecionadas)
            : $detalhePresenter->esperadasDoPlano($lote->plano?->consultas_incluidas);

        return $resultados->map(function (ConsultaResultado $resultado) use ($parecerService, $detalhePresenter, $fiscalResumos, $clienteResumos, $esperadasCert, $lote) {
            // A seleção pertence ao lote; cada alvo pode ter fontes excluídas. No resultado,
            // só pedimos placeholders para tentativas com erro, nunca para fontes não consultadas.
            // O presenter continua aceitando o catálogo completo nas telas de seleção.
            $dados = is_array($resultado->resultado_dados) ? $resultado->resultado_dados : [];
            $errosFonte = is_array($dados['_fontes_erro'] ?? null) ? $dados['_fontes_erro'] : [];
            $esperadasDoAlvo = array_values(array_filter(
                $esperadasCert,
                fn (string $chave) => ! empty($dados[$chave]) || isset($errosFonte[$chave]),
            ));

            $parecerResumo = $resultado->isSucesso()
                ? $parecerService->gerarResumo($resultado->getParecerFiscalPayload())
                : [];

            $semResultado = $resultado->temRespostaSemResultado();
            $statusMeta = match (true) {
                // Ausência é um desfecho válido da busca, não erro técnico. Slate neutro em vez de
                // verde (não houve achado) ou vermelho (nada quebrou).
                $semResultado => ['label' => 'Nenhum resultado', 'hex' => '#64748b'],
                // Etapa 1 aceita e cobrada, documento ainda na fila da origem. O `status` gravado
                // segue `sucesso` (é o que cobrança e estorno leem), mas a linha não pode dizer
                // "Sucesso" verde sobre uma certidão que ainda não existe.
                $resultado->isSucesso() && $resultado->temDocumentoEmEmissao() => ['label' => 'Em emissão', 'hex' => '#b45309'],
                $resultado->status === ConsultaResultado::STATUS_SUCESSO => ['label' => 'Sucesso', 'hex' => '#047857'],
                $resultado->status === ConsultaResultado::STATUS_TIMEOUT => ['label' => 'Tempo esgotado', 'hex' => '#b45309'],
                $resultado->status === ConsultaResultado::STATUS_ERRO => ['label' => 'Não concluída', 'hex' => '#b45309'],
                default => ['label' => 'Pendente', 'hex' => '#9ca3af'],
            };
            $cadastroPf = is_array($resultado->getDado('cadastro_pf'))
                ? $resultado->getDado('cadastro_pf')
                : [];
            $situacaoCadastral = trim((string) ($resultado->getSituacaoCadastralLabel() ?? ''));
            $regimeTributario = $resultado->getRegimeTributarioLabel();
            $cndFederal = $this->normalizeConsultaLoteRegularidadeBadge($resultado->getDado('cnd_federal'), true);
            $fgts = $this->normalizeConsultaLoteRegularidadeBadge($resultado->getDado('crf_fgts'), true);
            $cndt = $this->normalizeConsultaLoteRegularidadeBadge($resultado->getDado('cndt'), true);

            // O alvo pode ser participante OU cliente (escopo "clientes"). O Laravel não
            // atualiza esses cadastros, então caímos no que a própria consulta trouxe
            // (resultado_dados da minhareceita) quando o cadastro está sem nome/CNPJ.
            $participante = $resultado->participante;
            $cliente = $resultado->cliente;
            // Alvo avulso nunca vinculado a Participante/Cliente (digitado, resolvido só na
            // hora): documento/nome/UF vêm do `_alvo_contexto` gravado no próprio resultado.
            $contexto = ($participante === null && $cliente === null) ? $resultado->alvoContexto() : [];
            $enderecoConsulta = is_array($resultado->getDado('endereco')) ? $resultado->getDado('endereco') : [];
            $documento = $participante?->documento ?: ($cliente?->documento ?: ($resultado->alvo_documento ?: ($contexto['documento'] ?? null)));
            $ehCpf = \App\Support\Documento::ehCpf($documento);
            $razaoSocial = $participante?->razao_social
                ?: ($cliente?->razao_social
                ?: ($cliente?->nome
                ?: ($resultado->getDado('razao_social')
                ?: ($cadastroPf['nome'] ?? ($resultado->getDado('nome_fantasia') ?: ($contexto['nome'] ?? null))))));
            $uf = $participante?->uf ?: ($cliente?->uf ?: ($enderecoConsulta['uf'] ?? ($contexto['uf'] ?? null)));

            $fiscalResumo = $resultado->participante_id
                ? ($fiscalResumos[$resultado->participante_id] ?? null)
                : ($resultado->cliente_id ? ($clienteResumos[$resultado->cliente_id] ?? null) : null);

            if ($fiscalResumo !== null && $resultado->participante_id && $participante) {
                $fiscalResumo['credito_reforma'] = app(\App\Services\Reforma\CreditoReformaCardService::class)
                    ->montar($lote->user_id, $participante, $fiscalResumo, $resultado->resultado_dados ?? []);
            }

            $score = $participante?->score;

            return [
                'colaboracao_resultado_id' => $resultado->id,
                'participante_id' => $participante?->id,
                'cliente_id' => $cliente?->id,
                'is_cpf' => $ehCpf,
                'cnpj' => $documento,
                'documento_formatado' => $this->formatarDocumentoConsulta($documento),
                'razao_social' => $razaoSocial,
                // Atalho para a ficha do alvo. Alvo sem nome exibia "Sem razão social" como texto
                // morto: o usuário via o problema e não tinha para onde ir resolvê-lo — e o
                // documento sem nome reaparece em toda tela, no PDF e no e-mail de alerta.
                'perfil_url' => $participante
                    ? route('app.participante', ['id' => $participante->id])
                    : ($cliente ? route('app.cliente.detalhes', ['id' => $cliente->id]) : null),
                'uf' => $uf,
                'status' => $resultado->status,
                'status_label' => $statusMeta['label'],
                'status_hex' => $statusMeta['hex'],
                'sem_resultado' => $semResultado,
                'error_message' => $resultado->publicErrorMessage(),
                'mensagem_exibivel' => $resultado->getMensagemExibivel(),
                'consultado_em_label' => $resultado->consultado_em?->format('d/m/Y H:i') ?: '-',
                'situacao_cadastral' => $situacaoCadastral !== '' ? $situacaoCadastral : '-',
                'regime_tributario' => $ehCpf ? null : ($regimeTributario ?: '-'),
                'regime_tributario_nota' => $resultado->getDado('regime_tributario_nota'),
                'cnd_federal_badge' => $cndFederal,
                'fgts_badge' => $fgts,
                'cndt_badge' => $cndt,
                'certidoes' => $detalhePresenter->certidoes($resultado, $esperadasDoAlvo),
                'parecer' => $parecerResumo,
                'parecer_count' => count($parecerResumo),
                'detalhe_blocos' => $this->comEntradaPendente(
                    $detalhePresenter->blocos($resultado, $esperadasDoAlvo), $lote, $resultado, $participante, $cliente,
                ),
                'resumo_texto' => $resultado->isSucesso() ? $detalhePresenter->resumoTextual($resultado) : null,
                'fiscal_resumo' => $fiscalResumo,
                'score_total' => $score?->score_total,
                'score_label' => $score?->classificacao_label,
                'score_hex' => match ($score?->classificacao) {
                    'baixo' => '#047857',
                    'medio' => '#ca8a04',
                    'alto' => '#dc2626',
                    'critico' => '#b91c1c',
                    default => '#9ca3af',
                },
            ];
        })->map(fn ($resultado) => $agruparUfs ? $this->comCadastroSalvoCnd($resultado, $lote) : $resultado);
    }

    private function comCadastroSalvoCnd(array $resultado, ConsultaLote $lote): array
    {
        $temCnd = isset($lote->resultado_resumo['cnd_multiuf'])
            || in_array('cnd_estadual', $lote->fontes_selecionadas ?? [], true);
        if (! $temCnd || collect($resultado['detalhe_blocos'])->contains('chave', 'cadastro')) {
            return $resultado;
        }
        $salvo = app(\App\Services\Consultas\ResultadoDetalhePresenter::class)->cadastroSalvo(
            $lote->user_id, (string) ($resultado['cnpj'] ?? ''), $lote->created_at,
        );
        if ($salvo) {
            array_unshift($resultado['detalhe_blocos'], $salvo);
        }

        return $resultado;
    }

    /**
     * Explicação curta para lotes cujo único desfecho foi vazio ou falha.
     *
     * @param  Collection<int, array<string, mixed>>  $resultados
     * @return array{tipo:string,titulo:string,texto:string,valor_estornado:float}|null
     */
    private function resumoPublicoDoLote(Collection $resultados, float $valorEstornado): ?array
    {
        $total = $resultados->count();

        if ($total === 0) {
            return null;
        }

        $semResultado = $resultados->where('sem_resultado', true)->count();
        $naoConcluidos = $resultados->filter(
            fn (array $resultado) => ! ($resultado['sem_resultado'] ?? false)
                && in_array($resultado['status'] ?? null, [ConsultaResultado::STATUS_ERRO, ConsultaResultado::STATUS_TIMEOUT], true)
        )->count();

        if ($semResultado === $total) {
            return [
                'tipo' => 'vazio',
                'titulo' => 'Nenhuma correspondência encontrada',
                'texto' => 'A busca foi concluída normalmente, mas a fonte não localizou correspondências para os dados informados. Esse desfecho não é uma falha do sistema.',
                // Normalmente uma resposta vazia é cobrada. Se um lote legado já recebeu estorno,
                // porém, o extrato continua sendo a verdade e a tela precisa informar a devolução.
                'valor_estornado' => round($valorEstornado, 2),
            ];
        }

        if ($naoConcluidos === $total) {
            return [
                'tipo' => 'falha',
                'titulo' => 'Não foi possível concluir esta consulta',
                'texto' => 'A fonte consultada não entregou uma resposta válida. Isso é diferente de concluir a busca sem localizar correspondências.',
                'valor_estornado' => round($valorEstornado, 2),
            ];
        }

        return null;
    }

    /**
     * A quem este alvo está vinculado, pronto pra exibição na lista da consulta.
     *
     * 🔴 A empresa própria É o usuário — mesmo `user_id`, dois nomes. Quando o cadastro dela não
     * tem razão social (conta PF, ou registro criado pelo middleware sem `empresa`), a lista
     * mostrava o participante SEM cliente associado: em branco justamente no vínculo que nunca
     * falta, porque a carteira inteira pendura na própria conta. A cadeia cai no nome da empresa
     * do usuário e, no fim, no nome dele — nunca em vazio.
     *
     * @return array<string, mixed>
     */
    private function vinculoClienteAlvo(?Cliente $cliente, mixed $user): array
    {
        $nomeDoUsuario = trim((string) ($user->empresa ?? '')) ?: trim((string) ($user->name ?? '')) ?: 'Você';

        if ($cliente === null) {
            return [
                'id' => null,
                'razao_social' => $nomeDoUsuario,
                'label' => $nomeDoUsuario,
                'is_empresa_propria' => true,
            ];
        }

        $propria = (bool) $cliente->is_empresa_propria;
        $label = trim((string) $cliente->razao_social) ?: trim((string) $cliente->nome);
        if ($label === '') {
            $label = $propria ? $nomeDoUsuario : 'Cliente #'.$cliente->id;
        }

        return [
            'id' => $cliente->id,
            'razao_social' => $label,
            'label' => $label,
            'is_empresa_propria' => $propria,
        ];
    }

    /** Formata CNPJ (14) / CPF (11) p/ exibição; devolve o original se não bater. */
    private function formatarDocumentoConsulta(?string $documento): ?string
    {
        return \App\Support\Documento::formatar($documento);
    }

    /**
     * Versão compacta do resumo fiscal pra lista da Nova Consulta (chip + valor).
     *
     * @param  array<string, mixed>|null  $resumo
     * @return array<string, mixed>|null
     */
    private function formatarFiscalResumoLista(?array $resumo, ?string $rotuloFallback = null): ?array
    {
        if ($resumo === null) {
            return null;
        }

        $papelLabel = match ($resumo['papel']) {
            'fornecedor' => 'Fornecedor',
            'cliente' => 'Cliente',
            default => 'Fornecedor e cliente',
        };

        // Empresa sem nome no cadastro cai no rótulo de quem consulta (a empresa própria é o
        // próprio usuário) em vez de virar um travessão solto ao lado do valor movimentado.
        $empresaLabel = $resumo['empresas_count'] === 1
            ? (string) ($resumo['relacionamentos'][0]['empresa_nome'] ?? '')
            : $resumo['empresas_count'].' empresas';
        if ($empresaLabel === '' || $empresaLabel === '-') {
            $empresaLabel = $rotuloFallback ?: '-';
        }

        $total = $resumo['total_comprado'] + $resumo['total_vendido'];

        return [
            'papel' => $resumo['papel'],
            'papel_label' => $papelLabel,
            'empresa_label' => $empresaLabel,
            'total_movimentado' => round($total, 2),
            'total_formatado' => 'R$ '.number_format($total, 2, ',', '.'),
        ];
    }

    private function normalizeConsultaLoteRegularidadeBadge(mixed $valor, bool $aplicarIndeterminado = false): array
    {
        // Classificação canônica de certidão (Negativa/Positiva-com-efeitos = regular).
        // Fonte única compartilhada com o detalhe expansível (ResultadoDetalhePresenter).
        return CertidaoBadge::classificar($valor, $aplicarIndeterminado);
    }

    private function paginateConsultaLoteResultados(Collection $resultados, int $perPage, Request $request): LengthAwarePaginator
    {
        $total = $resultados->count();
        $lastPage = max((int) ceil(max($total, 1) / $perPage), 1);
        $currentPage = min(max(LengthAwarePaginator::resolveCurrentPage('page_resultados'), 1), $lastPage);
        $paginator = new LengthAwarePaginator(
            $resultados->forPage($currentPage, $perPage)->values(),
            $total,
            $perPage,
            $currentPage,
            [
                'path' => $request->url(),
                'pageName' => 'page_resultados',
            ]
        );

        return $paginator->appends($request->except('page_resultados'));
    }

    private function inferUltimaEtapaConcluidaFromStatusSnapshot(array $snapshot): ?int
    {
        $status = $snapshot['status'] ?? null;
        $etapa = isset($snapshot['etapa']) ? (int) $snapshot['etapa'] : null;
        $totalEtapas = isset($snapshot['total_etapas']) ? (int) $snapshot['total_etapas'] : null;

        if ($status === ConsultaLote::STATUS_CONCLUIDO && $etapa !== null) {
            return $this->normalizeConsultaSnapshotEtapa($etapa, $totalEtapas);
        }

        if (in_array($status, [ConsultaLote::STATUS_PROCESSANDO, ConsultaLote::STATUS_ERRO], true)) {
            return $this->resolveConsultaSnapshotEtapaAnterior($etapa, $totalEtapas);
        }

        if ($status === ConsultaLote::STATUS_FINALIZADO) {
            return $this->normalizeConsultaSnapshotEtapa($etapa ?? $totalEtapas, $totalEtapas);
        }

        return null;
    }

    private function resolveConsultaSnapshotEtapaAnterior(?int $etapa, ?int $totalEtapas): ?int
    {
        if ($etapa === null) {
            return null;
        }

        if ($etapa === 0) {
            $etapaAnterior = $totalEtapas !== null && $totalEtapas > 1
                ? $totalEtapas - 1
                : $totalEtapas;

            return $this->normalizeConsultaSnapshotEtapa($etapaAnterior, $totalEtapas);
        }

        if ($etapa <= 1) {
            return null;
        }

        return $etapa - 1;
    }

    private function normalizeConsultaSnapshotEtapa(?int $etapa, ?int $totalEtapas): ?int
    {
        if ($etapa === null || $etapa < 0) {
            return null;
        }

        if ($etapa > 0 && $totalEtapas !== null) {
            return min($etapa, $totalEtapas);
        }

        return $etapa;
    }

    /**
     * Redireciona para login preservando URL.
     */
    private function redirectToLogin(Request $request)
    {
        session(['url.intended' => $request->fullUrl()]);

        return redirect()->route('login');
    }
}
