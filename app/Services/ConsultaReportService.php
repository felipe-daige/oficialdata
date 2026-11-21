<?php

namespace App\Services;

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Services\Consultas\ClienteFiscalResumoService;
use App\Services\Consultas\ParticipanteFiscalResumoService;
use App\Services\Consultas\ResultadoDetalhePresenter;
use App\Services\Reforma\CreditoReformaCardService;
use App\Support\Documento;
use App\Support\HoraBr;
use Illuminate\Support\Collection;

class ConsultaReportService
{
    public function __construct(
        protected RiskScoreService $riskScoreService,
        protected ResultadoDetalhePresenter $detalhePresenter
    ) {}

    /**
     * Monta o payload completo do relatório (resumo + tabela + detalhamento por CNPJ).
     * Exposto para que view e testes consumam exatamente o mesmo conjunto de dados.
     *
     * `$presetSlug` escolhe o modelo de exportação (contador/advogado/imobiliária —
     * `RelatorioPresetRegistry`); `null` usa a visão do usuário autenticado.
     */
    public function dadosRelatorio(ConsultaLote $lote, ?string $presetSlug = null): array
    {
        $preset = \App\Support\Reports\RelatorioPresetRegistry::resolver(
            $presetSlug ?? \App\Support\Reports\RelatorioPresetRegistry::padraoParaUsuario(auth()->user())
        );
        $resultados = $this->getResultadosFormatados($lote);
        $detalhes = $this->getDetalhes($lote, $preset->comFiscal);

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
            'preset' => $preset,
        ];
    }

    /** Identificação e alcance da pesquisa, sem transformar fontes pendentes em consultas concluídas. */
    private function capaRelatorio(ConsultaLote $lote, Collection $detalhes): array
    {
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
            $grupos[$this->temaDaFonte((string) $chave)][] = $titulo;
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
     * Assunto sob o qual a fonte aparece no relatório. Fonte de processo por tribunal (e-SAJ, eproc,
     * PJe, Projudi) quase nunca está em `consultas.fonte_etapa`: quem a identifica é o contrato
     * `FonteProcessual`. Sem isso, o lote 1135 listava 1 fonte em "Pesquisas processuais" e as
     * outras 30, também processuais, em "Outras fontes".
     */
    public function temaDaFonte(string $chave): string
    {
        $temas = [
            'cadastrais' => 'Cadastros e registros',
            'certidoes_judiciais' => 'Certidões judiciais',
            'certidoes_federais' => 'Certidões federais e trabalhistas',
            'certidoes_estaduais' => 'Certidões estaduais e municipais',
            'processual' => 'Pesquisas processuais',
            'passivo' => 'Débitos e restrições',
            'passivos' => 'Débitos e restrições',
            'patrimonio' => 'Patrimônio e participações',
            'imoveis' => 'Imóveis',
            'ambiental' => 'Meio ambiente',
            'credito' => 'Crédito e restrições (bureau)',
            'integridade' => 'Sanções e integridade',
        ];
        // Antes do mapa de etapas: lá estas buscas dividem a etapa "cadastrais" do strip de progresso.
        if (in_array($chave, ['busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular', 'investigativa_cpf'], true)) {
            return 'Localização e titularidade';
        }
        $etapa = config('consultas.fonte_etapa.'.$chave);
        if (isset($temas[$etapa])) {
            return $temas[$etapa];
        }
        if ($chave !== '' && app(\App\Services\Consultas\FonteRegistry::class)->get($chave) instanceof \App\Services\Consultas\Contracts\FonteProcessual) {
            return $temas['processual'];
        }

        // Certidão de tribunal fora do mapa de etapas (TJGO manual, licitação etc.).
        if (preg_match('/^(certidao_(tj|trf|trt|stj|stf|tst|mp)|ceat_)/', $chave)) {
            return $temas['certidoes_judiciais'];
        }

        return 'Outras consultas';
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
        $imagens = app(\App\Services\Mapas\ImagensLocalizacaoComprovante::class);
        $dados['detalhes'] = $dados['detalhes']->map(function (array $detalhe) use ($imagens, $dados): array {
            // O comprovante novo já contém as fotos. Complementar apenas o que o arquivo antigo
            // não ilustra, evitando repetir páginas e comprar de novo as mesmas imagens.
            $ilustrados = collect($dados['comprovantesAnexos'])
                ->where('resultado_id', $detalhe['resultado_id'])->where('fonte', 'investigativa_cpf')
                ->flatMap(fn (array $anexo) => $anexo['enderecos_ilustrados'] ?? [])->all();

            return $detalhe + ['localizacoes_investigativas' => $imagens->paraEnderecos(
                array_values(array_diff($detalhe['enderecos_investigativos'] ?? [], $ilustrados)),
            )];
        });

        return \App\Support\PdfReport::render('reports.consulta-lote', $dados, 'portrait');
    }

    /**
     * Detalhamento completo por CNPJ — TODOS os dados, descrições e links de comprovante
     * (PDF das certidões emitidas) de cada fonte consultada. Reusa o mesmo presenter da
     * tela web (ResultadoDetalhePresenter) para garantir paridade visual/dados.
     */
    public function getDetalhes(ConsultaLote $lote, bool $comFiscal = true): Collection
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

        $fiscalResumos = $comFiscal ? app(ParticipanteFiscalResumoService::class)
            ->paraParticipantes($lote->user_id, $participanteIds, comCfops: true, comProdutos: true, comNotas: true) : [];
        $clienteResumos = $comFiscal ? app(ClienteFiscalResumoService::class)
            ->paraClientes($lote->user_id, $clienteIds) : [];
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

            $blocos = $resultado->status === ConsultaResultado::STATUS_SUCESSO
                ? $this->detalhePresenter->blocos($resultado, $esperadasCert)
                : [];

            return [
                'resultado_id' => $resultado->id,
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
                'enderecos_investigativos' => $resultado->status === ConsultaResultado::STATUS_SUCESSO
                    && empty($dados['investigativa_cpf']['comprovante_excluido_em'])
                    ? (array) ($dados['investigativa_cpf']['enderecos'] ?? []) : [],
                'error_message' => $resultado->publicErrorMessage(),
                // Horário de Brasília, o mesmo da capa: o format() cru devolvia UTC e o miolo do PDF
                // mostrava a consulta 3 h depois do que a capa dizia (lote 1135).
                'consultado_em' => $resultado->consultado_em ? HoraBr::de($resultado->consultado_em) : null,
                'resumo' => $resultado->status === ConsultaResultado::STATUS_SUCESSO
                    ? $this->detalhePresenter->resumoTextual($resultado)
                    : null,
                'blocos' => $blocos,
                // Busca por telefone, placa, e-mail ou nome: o relatório abre pelo termo pesquisado.
                'busca' => $resultado->status === ConsultaResultado::STATUS_SUCESSO
                    ? \App\Support\Consultas\BuscaReversa::de($lote->fontes_selecionadas, $dados) : null,
                // Mesmos blocos, organizados para leitura: uma linha por fonte, destaque no topo.
                'quadro' => \App\Support\Reports\QuadroFontesPdf::de($blocos, fn (string $chave) => $this->temaDaFonte($chave)),
                'qsa' => $dados['qsa'] ?? null,
                'fiscal_resumo' => $fiscalResumo,
                'score_total' => $scoreData['score_total'],
                'classificacao' => $scoreData['classificacao'],
                'score_detalhamento' => $this->riskScoreService->detalharParaAtor($scoreData['eixos'] ?: null),
                'score_cobertura' => $scoreData['cobertura'],
                'score_a_favor' => $scoreData['a_favor'],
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

    private function rotuloColunaFonte(string $chave): string
    {
        return \App\Support\NomeFonte::de($chave);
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
