<?php

namespace App\Services;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ClienteFiscalResumoService;
use App\Services\Consultas\ParticipanteFiscalResumoService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Reforma\CreditoReformaCardService;
use App\Support\CsvExport;
use App\Support\Documento;
use App\Support\HoraBr;
use Illuminate\Support\Collection;

class ConsultaReportService
{
    public function __construct(
        protected RiskScoreService $riskScoreService,
        protected ResultadoDetalhePresenter $detalhePresenter
    ) {}

    /** Cache do inverso de `consultas.fonte_nome` (rótulo → chave), montado sob demanda. */
    private ?array $mapaRotuloFonte = null;

    /**
     * Gera CSV a partir dos resultados do lote.
     */
    public function gerarCsv(ConsultaLote $lote, ?string $presetSlug = null): string
    {
        $resultados = $this->getResultadosFormatados($lote);

        if ($resultados->isEmpty()) {
            return '';
        }

        // Determinar colunas baseado nos dados disponíveis
        $colunas = $this->getColunasRelatorio($lote, $resultados, $presetSlug);

        $linhas = $resultados->map(fn ($r) => $this->formatarLinhaRelatorio($r, $colunas));

        return CsvExport::build($colunas, $linhas);
    }

    /**
     * Monta o payload completo do relatório (resumo + tabela + detalhamento por CNPJ).
     * Exposto para que view e testes consumam exatamente o mesmo conjunto de dados.
     *
     * `$presetSlug` escolhe o modelo de exportação (contador/advogado/imobiliária —
     * `RelatorioPresetRegistry`); `null` cai no primeiro slug de `User::VISOES`.
     */
    public function dadosRelatorio(ConsultaLote $lote, ?string $presetSlug = null): array
    {
        $resultados = $this->getResultadosFormatados($lote);
        $detalhes = $this->getDetalhes($lote);

        return [
            'lote' => $lote,
            'plano' => $lote->plano,
            'compra_label' => $this->compraLabel($lote),
            'capa' => $this->capaRelatorio($lote, $detalhes),
            'resultados' => $resultados,
            'resumo' => $this->calcularResumo($resultados),
            'detalhes' => $detalhes,
            'analise' => $this->detalhePresenter->analiseLote(
                $detalhes->map(fn ($d) => ['detalhe_blocos' => $d['blocos']])->all()
            ),
            'gerado_em' => HoraBr::agora(),
            'emitente' => $this->emitenteDoLote($lote),
            'preset' => \App\Support\Reports\RelatorioPresetRegistry::resolver($presetSlug),
        ];
    }

    /** Identificação e alcance da pesquisa, sem transformar fontes pendentes em consultas concluídas. */
    private function capaRelatorio(ConsultaLote $lote, Collection $detalhes): array
    {
        $temas = [
            'cadastrais' => 'Cadastros e registros',
            'certidoes_judiciais' => 'Certidões judiciais',
            'certidoes_federais' => 'Certidões federais e trabalhistas',
            'certidoes_estaduais' => 'Certidões estaduais e municipais',
            'processual' => 'Pesquisas processuais',
            'passivo' => 'Débitos e restrições',
            'integridade' => 'Sanções e integridade',
        ];
        $fontes = $detalhes->flatMap(fn (array $d) => $d['blocos'] ?? [])
            ->filter(fn (array $b) => ! empty($b['chave']) && ! empty($b['titulo']))
            ->mapWithKeys(fn (array $b) => [$b['chave'] => $b['titulo']]);
        // Lote com erro pode não ter blocos; o escopo contratado continua identificável.
        foreach ((array) ($lote->fontes_selecionadas ?? []) as $chave) {
            if (! $fontes->has($chave)) {
                $fontes->put($chave, $this->rotuloColunaFonte($chave));
            }
        }
        $grupos = [];
        foreach ($fontes as $chave => $titulo) {
            $tema = $temas[config('consultas.fonte_etapa.'.$chave)] ?? 'Outras fontes';
            $grupos[$tema][] = $titulo;
        }
        $datas = $lote->resultados()->whereNotNull('consultado_em')
            ->selectRaw('min(consultado_em) as inicio, max(consultado_em) as fim')->first();
        $inicio = HoraBr::de($datas?->inicio);
        $fim = HoraBr::de($datas?->fim);
        $cliente = $lote->cliente;

        return [
            'cliente' => $cliente?->razao_social ?: $cliente?->nome,
            'periodo_consulta' => $inicio === $fim ? $inicio : $inicio.' a '.$fim,
            'escopo' => $grupos,
        ];
    }

    /**
     * O que o lote É, pra capa/cabeçalho do PDF: nome do plano quando existe, ou a lista de
     * fontes quando é à la carte (advocacia/imobiliária não têm plano — `$lote->plano` é sempre
     * null lá, e a capa mostrava "Plano: N/A" sem dizer o que o CNPJ foi consultado).
     */
    private function compraLabel(ConsultaLote $lote): string
    {
        if ($lote->plano) {
            return $lote->plano->nome;
        }

        $fontes = array_values(array_filter(array_map('strval', (array) ($lote->fontes_selecionadas ?? []))));
        if ($fontes === []) {
            return 'Consulta avulsa';
        }

        $rotulos = array_map(fn (string $chave) => $this->rotuloColunaFonte($chave), $fontes);

        return count($rotulos) <= 3
            ? 'À la carte — '.implode(', ', $rotulos)
            : 'À la carte — '.count($rotulos).' fontes';
    }

    /**
     * Gera PDF a partir dos resultados do lote.
     */
    public function gerarPdf(ConsultaLote $lote, ?string $presetSlug = null): \Barryvdh\DomPDF\PDF
    {
        $dados = $this->dadosRelatorio($lote, $presetSlug);
        $dados['comprovantesAnexos'] = app(\App\Services\Consultas\ComprovantesPdf::class)->anexos($lote);

        return \App\Support\PdfReport::render('reports.consulta-lote', $dados, 'portrait');
    }

    public function xlsxDisponivel(): bool
    {
        return \App\Support\Reports\XlsxReport::disponivel();
    }

    public function gerarXlsx(ConsultaLote $lote, ?string $presetSlug = null): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $dados = $this->dadosRelatorio($lote, $presetSlug);
        $colunas = $this->getColunasRelatorio($lote, $dados['resultados'], $presetSlug);

        $linhas = $dados['resultados']->map(fn ($r) => [
            'valores' => $this->formatarLinhaRelatorio($r, $colunas),
            'risco' => $r['classificacao'] ?? null,
        ])->all();

        return app(\App\Services\Consultas\Export\ConsultaXlsxBuilder::class)
            ->download($dados, $colunas, $linhas, "consulta_lote_{$lote->id}.xlsx");
    }

    /**
     * Detalhamento completo por CNPJ — TODOS os dados, descrições e links de comprovante
     * (PDF das certidões emitidas) de cada fonte consultada. Reusa o mesmo presenter da
     * tela web (ResultadoDetalhePresenter) para garantir paridade visual/dados.
     */
    public function getDetalhes(ConsultaLote $lote): Collection
    {
        // Mesmo critério da tela web: fonte pedida (pelo plano OU, no lote à la carte, por
        // `fontes_selecionadas`) mas sem retorno vira card "Falhou"/"Não consultada" no
        // detalhamento em vez de sumir. Lote à la carte não tem plano — sem este fallback,
        // `esperadasCert` saía SEMPRE vazio pra advocacia/imobiliária e uma fonte paga que
        // falhasse desaparecia do PDF sem deixar rastro.
        $esperadasCert = $this->detalhePresenter->esperadasDoPlano(
            $lote->plano?->consultas_incluidas ?? (array) ($lote->fontes_selecionadas ?? [])
        );

        $resultados = $lote->resultados()
            ->with(['participante', 'participante.score', 'cliente'])
            ->get();

        $participanteIds = $resultados->pluck('participante_id')->filter()->unique()->values()->all();
        $clienteIds = $resultados->pluck('cliente_id')->filter()->unique()->values()->all();

        $fiscalResumos = app(ParticipanteFiscalResumoService::class)
            ->paraParticipantes($lote->user_id, $participanteIds, comCfops: true, comProdutos: true, comNotas: true);
        $clienteResumos = app(ClienteFiscalResumoService::class)
            ->paraClientes($lote->user_id, $clienteIds);
        $creditoService = app(CreditoReformaCardService::class);

        return $resultados->map(function (ConsultaResultado $resultado) use ($esperadasCert, $fiscalResumos, $clienteResumos, $creditoService, $lote) {
            $alvo = $resultado->participante ?? $resultado->cliente;
            // Alvo avulso nunca vinculado a Participante/Cliente (digitado, resolvido só na
            // hora): documento/nome vêm do `_alvo_contexto` gravado no próprio resultado.
            $contexto = $alvo === null ? $resultado->alvoContexto() : [];
            $dados = $resultado->resultado_dados ?? [];
            $documento = $alvo?->documento ?: $contexto['documento'];

            $fiscalResumo = $resultado->participante_id
                ? ($fiscalResumos[$resultado->participante_id] ?? null)
                : ($resultado->cliente_id ? ($clienteResumos[$resultado->cliente_id] ?? null) : null);

            if ($fiscalResumo !== null && $resultado->participante_id && $resultado->participante) {
                $fiscalResumo['credito_reforma'] = $creditoService
                    ->montar($lote->user_id, $resultado->participante, $fiscalResumo, $dados);
            }

            // CPF (pessoa física) não tem "regime tributário" — o campo é PJ-only por natureza,
            // não uma consulta que faltou fazer. `situacao_cadastral`/`razao_social` continuam
            // válidos pro CPF, só que a fonte nativa (cadastro_pf) grava dentro do próprio bloco.
            $ehCpf = \App\Support\Documento::ehCpf($documento);
            $situacao = trim((string) ($resultado->getSituacaoCadastralLabel() ?? ''));
            $scoreData = $resultado->calcularScore();

            return [
                'participante_id' => $resultado->participante_id,
                'cliente_id' => $resultado->cliente_id,
                'is_cpf' => $ehCpf,
                'documento' => $this->formatarDocumento($documento),
                // `Cliente` guarda nome de PF em `nome`, não em `razao_social` (esse fica só pra
                // PJ) — `Participante` não tem `nome`, então o encadeamento é seguro pros dois.
                'razao_social' => $dados['razao_social'] ?? ($dados['cadastro_pf']['nome'] ?? null) ?? $alvo?->razao_social ?? $alvo?->nome ?? $contexto['nome'] ?? null,
                'nome_fantasia' => $dados['nome_fantasia'] ?? $alvo?->nome_fantasia,
                'uf' => $alvo?->uf ?: ($dados['endereco']['uf'] ?? null) ?: ($contexto['uf'] ?? null),
                'situacao_cadastral' => $situacao !== '' ? $situacao : '—',
                'regime_tributario' => $ehCpf ? null : ($resultado->getRegimeTributarioLabel() ?: '—'),
                'status' => $resultado->status,
                'status_consulta' => $resultado->status,
                'error_message' => $resultado->publicErrorMessage(),
                'consultado_em' => $resultado->consultado_em?->format('d/m/Y H:i'),
                'resumo' => $resultado->status === ConsultaResultado::STATUS_SUCESSO
                    ? $this->detalhePresenter->resumoTextual($resultado)
                    : null,
                'blocos' => $resultado->status === ConsultaResultado::STATUS_SUCESSO
                    ? $this->detalhePresenter->blocos($resultado, $esperadasCert)
                    : [],
                'fiscal_resumo' => $fiscalResumo,
                'score_total' => $scoreData['score_total'],
                'classificacao' => $scoreData['classificacao'],
                'score_detalhamento' => $this->riskScoreService->detalhar($scoreData['scores']),
            ];
        });
    }

    /**
     * Retorna os resultados formatados para relatório.
     */
    public function getResultadosFormatados(ConsultaLote $lote): Collection
    {
        $resultados = $lote->resultados()
            ->with('participante')
            ->get();

        return $resultados->map(function (ConsultaResultado $resultado) {
            // Resultado pode ser de escopo participante OU cliente (participante nulo).
            // Sem este fallback, o acesso a ->documento/->uf de um participante nulo
            // emitia warnings que vazavam pro stream e corrompiam o CSV/PDF baixado.
            $alvo = $resultado->participante ?? $resultado->cliente;
            // Alvo avulso nunca vinculado a Participante/Cliente: documento/nome vêm do
            // `_alvo_contexto` gravado no próprio resultado.
            $contexto = $alvo === null ? $resultado->alvoContexto() : [];
            $dados = $resultado->resultado_dados ?? [];
            $scoreData = $resultado->calcularScore();
            $documento = $alvo?->documento ?: $contexto['documento'];
            $ehCpf = \App\Support\Documento::ehCpf($documento);

            return [
                'participante_id' => $alvo?->id,
                'is_cpf' => $ehCpf,
                'documento' => $this->formatarDocumento($documento),
                // `Cliente` guarda nome de PF em `nome`, não em `razao_social` (esse fica só pra
                // PJ) — `Participante` não tem `nome`, então o encadeamento é seguro pros dois.
                'razao_social' => $dados['razao_social'] ?? ($dados['cadastro_pf']['nome'] ?? null) ?? $alvo?->razao_social ?? $alvo?->nome ?? $contexto['nome'] ?? null,
                'nome_fantasia' => $dados['nome_fantasia'] ?? $alvo?->nome_fantasia,
                'uf' => $dados['uf'] ?? $alvo?->uf ?? $contexto['uf'] ?? null,
                'status_consulta' => $resultado->status,
                'error_message' => $resultado->publicErrorMessage(),
                'consultado_em' => $resultado->consultado_em?->format('d/m/Y H:i'),

                // Dados básicos — CPF não tem regime tributário (PJ-only); situação cadastral
                // usa a mesma régua com fallback pra cadastro_pf (getSituacaoCadastralLabel).
                'situacao_cadastral' => $resultado->getSituacaoCadastralLabel(),
                'simples_nacional' => $this->formatarBoolean($dados['simples_nacional'] ?? null),
                'mei' => $this->formatarBoolean($dados['mei'] ?? null),
                'regime_tributario' => $ehCpf ? '' : ($resultado->getRegimeTributarioLabel() ?? ''),
                'cnae_principal' => $this->formatarCnaePrincipal($dados['cnaes'] ?? null),
                'cnaes' => $dados['cnaes'] ?? null,
                'qsa' => $dados['qsa'] ?? null,
                // Bloco cru: as colunas de fonte avulsa (à la carte) leem daqui, sem precisar de
                // um campo formatado por fonte — o vertical ganha fonte nova toda semana.
                '_dados' => $dados,

                // SINTEGRA (chave normalizada = inscricao_estadual, não "ie")
                'sintegra_ie' => $dados['sintegra']['inscricao_estadual'] ?? null,
                'sintegra_situacao' => $dados['sintegra']['situacao'] ?? null,

                // CNDs (chave normalizada de validade = data_validade, não "validade")
                'cnd_federal_status' => $this->statusCertidaoExport($dados['cnd_federal'] ?? null),
                'cnd_federal_validade' => $dados['cnd_federal']['data_validade'] ?? null,
                'cnd_estadual_status' => $this->statusCertidaoExport($dados['cnd_estadual'] ?? null),
                'cnd_estadual_validade' => $dados['cnd_estadual']['data_validade'] ?? null,

                // FGTS/Trabalhista
                'crf_fgts_status' => $this->statusCertidaoExport($dados['crf_fgts'] ?? null),
                'cndt_status' => $this->statusCertidaoExport($dados['cndt'] ?? null),
                'cndt_validade' => $dados['cndt']['data_validade'] ?? null,

                // Score calculado
                'score_total' => $scoreData['score_total'],
                'classificacao' => $scoreData['classificacao'],
                'scores_detalhados' => $scoreData['scores'],

                // Dados brutos para referência
                'dados_completos' => $dados,
            ];
        });
    }

    /**
     * Status de certidão para planilha: quando a fonte não emitiu nada (regra canônica
     * CndFederal::analisar), o `status` derivado ("Positiva") engana — exporta o fato real.
     */
    private function statusCertidaoExport(mixed $cnd): ?string
    {
        if (! is_array($cnd)) {
            return null;
        }

        if (\App\Support\CndFederal::analisar($cnd)['indeterminado']) {
            return 'Sem emissão (indeterminada)';
        }

        return $cnd['status'] ?? null;
    }

    /** Emitente do relatório: razão social da empresa própria (CNPJ 14 díg) ou nome do usuário. */
    private function emitenteDoLote(ConsultaLote $lote): string
    {
        $empresa = \App\Models\Cliente::where('user_id', $lote->user_id)
            ->empresaPropria()
            ->whereRaw(Documento::sqlEhCnpj('documento'))
            ->value('razao_social');

        return $empresa ?: ($lote->user?->name ?? 'OficialData');
    }

    /**
     * Calcula resumo estatístico dos resultados.
     */
    public function calcularResumo(Collection $resultados): array
    {
        $total = $resultados->count();
        $sucesso = $resultados->where('status_consulta', 'sucesso')->count();
        $erro = $resultados->whereIn('status_consulta', ['erro', 'timeout'])->count();

        // Contagem por classificação de risco
        $porClassificacao = [
            'baixo' => 0,
            'medio' => 0,
            'alto' => 0,
            'critico' => 0,
            'inconclusivo' => 0,
        ];

        foreach ($resultados->where('status_consulta', 'sucesso') as $r) {
            $classificacao = $r['classificacao'] ?? 'medio';
            if (isset($porClassificacao[$classificacao])) {
                $porClassificacao[$classificacao]++;
            }
        }

        // Contagem por situação cadastral
        $porSituacao = $resultados
            ->where('status_consulta', 'sucesso')
            ->groupBy('situacao_cadastral')
            ->map->count()
            ->toArray();

        // Contagem CNDs — classificação canônica (CertidaoBadge): cobre caixa mista
        // ("Negativa"), "Positiva com efeitos de negativa" (= regular) e ignora
        // "Sem emissão (indeterminada)". O whereIn literal em caixa alta nunca batia.
        $cndFederalNegativa = $resultados
            ->where('status_consulta', 'sucesso')
            ->filter(fn ($r) => \App\Support\CertidaoBadge::classificar($r['cnd_federal_status'] ?? null)['label'] === 'Regular')
            ->count();

        $cndFederalPositiva = $resultados
            ->where('status_consulta', 'sucesso')
            ->filter(fn ($r) => \App\Support\CertidaoBadge::classificar($r['cnd_federal_status'] ?? null)['label'] === 'Irregular')
            ->count();

        // Score médio
        $scoresMedio = $resultados
            ->where('status_consulta', 'sucesso')
            ->avg('score_total') ?? 0;

        return [
            'total' => $total,
            'sucesso' => $sucesso,
            'erro' => $erro,
            'por_classificacao' => $porClassificacao,
            'por_situacao' => $porSituacao,
            'cnd_federal' => [
                'negativa' => $cndFederalNegativa,
                'positiva' => $cndFederalPositiva,
            ],
            'score_medio' => round($scoresMedio, 1),
        ];
    }

    /**
     * Define colunas do relatório baseado no plano.
     */
    public function getColunasRelatorio(ConsultaLote $lote, Collection $resultados, ?string $presetSlug = null): array
    {
        $preset = \App\Support\Reports\RelatorioPresetRegistry::resolver($presetSlug);

        $colunas = [
            'CNPJ',
            'Razao Social',
            'Nome Fantasia',
            'UF',
            'Status da Consulta',
            'Consultado em',
            'Situacao Cadastral',
            'Regime Tributario',
            'Simples Nacional',
            'MEI',
            'CNAE Principal',
        ];

        $plano = $lote->plano;
        $consultasIncluidas = $plano?->consultas_incluidas ?? [];

        // Adicionar colunas baseado nas consultas incluídas
        if (in_array('sintegra', $consultasIncluidas)) {
            $colunas[] = 'SINTEGRA IE';
            $colunas[] = 'SINTEGRA Situacao';
        }

        if (in_array('cnd_federal', $consultasIncluidas)) {
            $colunas[] = 'CND Federal Status';
            $colunas[] = 'CND Federal Validade';
        }

        if (in_array('cnd_estadual', $consultasIncluidas)) {
            $colunas[] = 'CND Estadual Status';
            $colunas[] = 'CND Estadual Validade';
        }

        if (in_array('crf_fgts', $consultasIncluidas)) {
            $colunas[] = 'CRF FGTS Status';
        }

        if (in_array('cndt', $consultasIncluidas)) {
            $colunas[] = 'CNDT Status';
            $colunas[] = 'CNDT Validade';
        }

        // Lote à la carte (vertical advocacia) não tem plano — as fontes vêm de
        // `fontes_selecionadas`. Sem este bloco a planilha saía SEM NENHUMA fonte: o usuário
        // pagava por TJSP/CEIS/CNDT avulsos e exportava só cadastro e score.
        foreach ($this->fontesAvulsasDoLote($lote, $consultasIncluidas) as $chave) {
            $colunas[] = $this->rotuloColunaFonte($chave);
        }

        // Score/Classificação = RiskScoreService, só pondera categoria fiscal (situação
        // cadastral, CND Federal/Estadual, FGTS, CNDT) — fora do modelo contador a coluna
        // saía sempre "0 · Inconclusivo", igual ao que já foi corrigido no PDF.
        if ($preset->comFiscal) {
            $colunas[] = 'Score Risco';
            $colunas[] = 'Classificacao';
        }

        return $colunas;
    }

    /**
     * Fontes compradas no lote avulso que ainda não têm coluna dedicada acima.
     *
     * @return list<string>
     */
    private function fontesAvulsasDoLote(ConsultaLote $lote, array $consultasIncluidas = []): array
    {
        if ($lote->plano_id !== null) {
            return [];
        }

        // As colunas dedicadas (CND Federal, CNDT...) só são criadas quando o PLANO as inclui —
        // num lote à la carte elas não existem. Excluir a fonte aqui pela chave fixa fazia a CNDT
        // comprada avulsa sumir da planilha inteira. Só se exclui o que já virou coluna.
        $jaCobertas = array_merge(
            ['cadastro', 'analise_fiscal'],
            array_intersect(
                ['sintegra', 'cnd_federal', 'cnd_estadual', 'crf_fgts', 'cndt'],
                array_map('strval', $consultasIncluidas),
            ),
        );

        return array_values(array_filter(
            array_map('strval', (array) ($lote->fontes_selecionadas ?? [])),
            fn (string $chave) => ! in_array($chave, $jaCobertas, true),
        ));
    }

    private function rotuloColunaFonte(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
    }

    /**
     * Rótulo de coluna → chave da fonte (inverso de `consultas.fonte_nome`).
     *
     * ⚠️ O inverso NÃO é injetivo: o caminho direto e o pago do mesmo produto dividem o rótulo
     * (`tjsp_primeiro_grau` e `tjsp_esaj_primeiro_grau` são ambos "TJSP/SAJ — Processos do 1º
     * grau"). Um `array_flip` guardava só a última chave, e a coluna de quem comprou pela outra
     * saía vazia. Por isso vence a chave que de fato está no resultado.
     */
    private function chaveDoRotuloFonte(string $rotulo, array $dados = []): ?string
    {
        if ($this->mapaRotuloFonte === null) {
            $this->mapaRotuloFonte = [];
            foreach ((array) config('consultas.fonte_nome', []) as $chave => $nome) {
                $this->mapaRotuloFonte[(string) $nome][] = (string) $chave;
            }
        }

        $candidatas = $this->mapaRotuloFonte[$rotulo] ?? [];
        foreach ($candidatas as $chave) {
            if (isset($dados[$chave]) || isset($dados['_fontes_erro'][$chave])) {
                return $chave;
            }
        }

        return $candidatas[0] ?? null;
    }

    /**
     * Valor da fonte numa célula: veredito + o que qualifica esse veredito (quantos registros,
     * validade, se a relação está parcial). Uma planilha que diz só "Positiva" para 140 processos
     * esconde o tamanho do problema.
     */
    private function valorFonteExport(array $dados, string $chave): string
    {
        $bloco = $dados[$chave] ?? null;
        if (! is_array($bloco)) {
            $erro = $dados['_fontes_erro'][$chave] ?? null;

            return is_array($erro) ? 'Falha ('.($erro['codigo'] ?? 'erro').')' : '';
        }

        $status = trim((string) ($bloco['status'] ?? $bloco['status_consulta'] ?? ''));
        if ($status === '') {
            return '';
        }

        $partes = [];

        if (is_numeric($bloco['total_registros'] ?? null)) {
            $total = (int) $bloco['total_registros'];
            $partes[] = $total.($total === 1 ? ' registro' : ' registros');
        }

        $totalPaginas = (int) ($bloco['total_paginas'] ?? 1);
        if ($totalPaginas > 1) {
            $coletadas = is_array($bloco['paginas_coletadas'] ?? null)
                ? count($bloco['paginas_coletadas'])
                : 1;
            $partes[] = "{$coletadas} de {$totalPaginas} páginas";
        }

        if (! empty($bloco['data_validade'])) {
            $partes[] = 'validade '.$bloco['data_validade'];
        }

        return $partes === [] ? $status : $status.' ('.implode(', ', $partes).')';
    }

    /**
     * Formata linha para relatório.
     */
    public function formatarLinhaRelatorio(array $resultado, array $colunas): array
    {
        $linha = [];

        foreach ($colunas as $coluna) {
            $linha[] = match ($coluna) {
                'CNPJ' => $resultado['documento'],
                'Razao Social' => $resultado['razao_social'],
                'Nome Fantasia' => $resultado['nome_fantasia'],
                'UF' => $resultado['uf'],
                'Status da Consulta' => $this->formatarStatusConsulta($resultado['status_consulta']),
                'Consultado em' => $resultado['consultado_em'],
                'Situacao Cadastral' => $resultado['situacao_cadastral'],
                'Regime Tributario' => $resultado['regime_tributario'],
                'Simples Nacional' => $resultado['simples_nacional'],
                'MEI' => $resultado['mei'],
                'CNAE Principal' => $resultado['cnae_principal'],
                'SINTEGRA IE' => $resultado['sintegra_ie'],
                'SINTEGRA Situacao' => $resultado['sintegra_situacao'],
                'CND Federal Status' => $resultado['cnd_federal_status'],
                'CND Federal Validade' => $resultado['cnd_federal_validade'],
                'CND Estadual Status' => $resultado['cnd_estadual_status'],
                'CND Estadual Validade' => $resultado['cnd_estadual_validade'],
                'CRF FGTS Status' => $resultado['crf_fgts_status'],
                'CNDT Status' => $resultado['cndt_status'],
                'CNDT Validade' => $resultado['cndt_validade'],
                // CPF não tem as 5 categorias do RiskScoreService (todas PJ-only) — célula fica
                // vazia em vez de "0"/"Não Avaliado", que pareceria uma consulta pendente.
                'Score Risco' => ($resultado['is_cpf'] ?? false) ? '' : $resultado['score_total'],
                'Classificacao' => ($resultado['is_cpf'] ?? false) ? '' : $this->getLabelClassificacao($resultado['classificacao']),
                // Coluna de fonte avulsa: resolvida pelo rótulo (`consultas.fonte_nome`).
                default => ($chaveFonte = $this->chaveDoRotuloFonte($coluna, (array) ($resultado['_dados'] ?? []))) !== null
                    ? $this->valorFonteExport((array) ($resultado['_dados'] ?? []), $chaveFonte)
                    : '',
            };
        }

        return $linha;
    }

    private function formatarStatusConsulta(?string $status): string
    {
        return match ($status) {
            'sucesso' => 'Sucesso',
            'erro' => 'Erro',
            'timeout' => 'Timeout',
            'pendente' => 'Pendente',
            default => (string) $status,
        };
    }

    /**
     * Formata CPF ou CNPJ com máscara (o alvo consultado pode ser qualquer um dos dois —
     * `App\Support\Documento` é a fonte única do formato por tipo de documento).
     */
    private function formatarDocumento(?string $documento): string
    {
        return \App\Support\Documento::formatar($documento) ?? '';
    }

    /**
     * Formata boolean para string.
     */
    private function formatarBoolean(?bool $value): string
    {
        if ($value === null) {
            return '';
        }

        return $value ? 'Sim' : 'Nao';
    }

    /**
     * Retorna label para classificação.
     */
    private function getLabelClassificacao(string $classificacao): string
    {
        return match ($classificacao) {
            'baixo' => 'Baixo Risco',
            'medio' => 'Medio Risco',
            'alto' => 'Alto Risco',
            'critico' => 'Risco Critico',
            default => 'Nao Avaliado',
        };
    }

    /**
     * Extrai e formata CNAE principal.
     */
    private function formatarCnaePrincipal(?array $cnaes): string
    {
        if (empty($cnaes)) {
            return '';
        }

        // Pode vir como {'principal': {...}} ou como array direto
        $principal = $cnaes['principal'] ?? ($cnaes[0] ?? null);

        if (empty($principal)) {
            return '';
        }

        // Pode ser string ou objeto com código/descrição
        if (is_string($principal)) {
            return $principal;
        }

        $codigo = $principal['codigo'] ?? $principal['code'] ?? '';
        $descricao = $principal['descricao'] ?? $principal['description'] ?? '';

        if ($codigo && $descricao) {
            return "{$codigo} - {$descricao}";
        }

        return $codigo ?: $descricao;
    }
}
