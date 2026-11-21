<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Support\CertidaoBadge;
use App\Support\Crt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RiskScoreService
{
    /**
     * Penalidade (subscore de risco) aplicada quando a fonte aponta IRREGULAR.
     * Regular = 0; INDETERMINADO / não consultado = null (não avaliado, fora do cálculo).
     */
    private array $penalidadeIrregular = [
        'cnd_federal' => 70,
        'cnd_estadual' => 70,
        'fgts' => 50,
        'trabalhista' => 40,
    ];

    /**
     * Gravidade de uma certidão de regularidade quando IRREGULAR (Positiva) — severidade do
     * alerta de certidão positiva (AlertaCentralService). O Score de Risco por eixos tem régua
     * própria (`App\Services\Risco\ClassificadorSinais`); esta constante sobrevive para os alertas.
     *
     * @var array<string, array{severidade: string, piso: string}>
     */
    public const GRAVIDADE_CERTIDAO = [
        'cnd_federal' => ['severidade' => 'alta', 'piso' => 'alto'],
        'cnd_estadual' => ['severidade' => 'alta', 'piso' => 'alto'],
        'fgts' => ['severidade' => 'media', 'piso' => 'medio'],
        'trabalhista' => ['severidade' => 'media', 'piso' => 'medio'],
    ];

    /**
     * Subscores LEGADOS das 5 certidões fiscais (colunas score_cnd_* etc.), ainda lidos pelos
     * alertas de certidão e pelos cruzamentos do BI. Não definem mais a classificação — quem
     * define é avaliar(). Cada valor é 0..100 (0 = ótimo, 100 = pior) OU null = não avaliado.
     *
     * @param  array  $dados  Conteúdo de consulta_resultados.resultado_dados
     * @return array<string, int|null>
     */
    public function calcularScores(array $dados): array
    {
        return [
            'cadastral' => $this->scoreCadastral($dados),
            'cnd_federal' => $this->subscoreCertidao($dados['cnd_federal'] ?? null, $this->penalidadeIrregular['cnd_federal']),
            'cnd_estadual' => $this->subscoreCertidao($dados['cnd_estadual'] ?? null, $this->penalidadeIrregular['cnd_estadual']),
            'fgts' => $this->subscoreCertidao($dados['crf_fgts'] ?? $dados['fgts'] ?? null, $this->penalidadeIrregular['fgts']),
            'trabalhista' => $this->subscoreCertidao($dados['cndt'] ?? null, $this->penalidadeIrregular['trabalhista']),
        ];
    }

    /**
     * Eixo CRÉDITO IBS/CBS (Reforma Tributária) — ortogonal ao score de conformidade.
     * Fração do imposto que o regime do fornecedor permite virar crédito para o comprador:
     * 1.0 = crédito integral (Regime Normal) | reduzido = Simples sem opção (config) |
     * 0.0 = MEI | null = regime não identificado.
     * Espelha a precedência de ConsultaResultado::getRegimeTributarioLabel().
     */
    public function fatorCreditoRegime(?Model $alvo, array $dados): ?float
    {
        return match ($this->categoriaRegime($dados, $alvo)) {
            'normal' => 1.0,
            'simples' => (float) config('reforma.fator_simples_sem_opcao'),
            'mei' => 0.0,
            default => null,
        };
    }

    /**
     * Sub-score de crédito IBS/CBS (0-100): 0 = gera crédito integral, 100 = não gera.
     * null = regime não identificado. Eixo separado — NÃO entra em calcularScoreTotal().
     */
    public function scoreCreditoReforma(array $dados, ?Model $alvo = null): ?int
    {
        $fator = $this->fatorCreditoRegime($alvo, $dados);

        return $fator === null ? null : (int) round((1 - $fator) * 100);
    }

    /** Categoria de regime do fornecedor: 'normal' | 'simples' | 'mei' | null. MEI sempre vence Simples. */
    private function categoriaRegime(array $dados, ?Model $alvo): ?string
    {
        $texto = $this->primeiroRegimeTexto([$dados['regime_tributario'] ?? null, $alvo?->regime_tributario]);

        if ($this->flagVerdadeira($dados['mei'] ?? null) || $this->regimeContem($texto, 'mei')) {
            return 'mei';
        }

        if ($this->flagVerdadeira($dados['simples_nacional'] ?? null) || $this->regimeContem($texto, 'simples')) {
            return 'simples';
        }

        $categoria = Crt::categoria($dados['crt'] ?? null) ?? Crt::categoria($alvo?->crt);
        if ($categoria !== null) {
            return $categoria;
        }

        if ($this->regimeContem($texto, 'normal', 'lucro', 'presumido', 'real')) {
            return 'normal';
        }

        return null;
    }

    private function primeiroRegimeTexto(array $candidatos): ?string
    {
        foreach ($candidatos as $candidato) {
            if (is_string($candidato) && trim($candidato) !== '') {
                return $candidato;
            }
        }

        return null;
    }

    private function regimeContem(?string $texto, string ...$agulhas): bool
    {
        if ($texto === null) {
            return false;
        }

        $texto = mb_strtolower($texto);

        foreach ($agulhas as $agulha) {
            if (str_contains($texto, $agulha)) {
                return true;
            }
        }

        return false;
    }

    private function flagVerdadeira(mixed $valor): bool
    {
        if (is_bool($valor)) {
            return $valor;
        }

        return in_array($valor, [1, '1', 'true', 'sim', 'S'], true);
    }

    /**
     * Retorna a cor CSS para a classificacao.
     */
    public function getCorClassificacao(string $classificacao): string
    {
        // Hexes da paleta do design system (espelham ReportTheme::riscoHex) — não palavras CSS
        // cruas: 'yellow' (#ffff00) ficava claro demais com texto branco, e nomes de cor
        // destoavam do restante dos relatórios/telas. Usado como cor inline em risk/show + metodologia.
        return match ($classificacao) {
            'baixo' => '#047857',
            'medio' => '#b45309',
            'alto' => '#dc2626',
            'critico' => '#b91c1c',
            default => '#9ca3af', // inconclusivo, nao_avaliado e desconhecidos
        };
    }

    /**
     * Retorna o label legivel para a classificacao.
     */
    public function getLabelClassificacao(string $classificacao): string
    {
        return match ($classificacao) {
            'baixo' => 'Baixo Risco',
            'medio' => 'Médio Risco',
            'alto' => 'Alto Risco',
            'critico' => 'Risco Crítico',
            'inconclusivo' => 'Sem apontamentos no que foi consultado',
            'nao_consultado' => 'Não consultado',
            default => 'Não Avaliado',
        };
    }

    /** Versão da metodologia gravada em participante_scores.metodologia_versao (2 = por eixos). */
    public const METODOLOGIA_VERSAO = 2;

    /**
     * Score de Risco por eixos a partir do `resultado_dados`. Ver
     * docs/produtos/score-risco/score-risco-eixos.md.
     *
     * @return array{eixos: array<string, array>, score_total: ?int, classificacao: string, cobertura: array, a_favor: list<string>}
     */
    public function avaliar(array $dados): array
    {
        $documento = preg_replace('/\D/', '', (string) ($dados['_alvo_contexto']['documento'] ?? ''));
        $ehCpf = strlen((string) $documento) === 11 || (is_array($dados['cadastro_pf'] ?? null) && ! isset($dados['situacao_cadastral']));

        return app(\App\Services\Risco\AvaliadorRisco::class)->avaliar(
            app(\App\Services\Risco\ClassificadorSinais::class)->sinais($dados),
            $ehCpf,
        );
    }

    /**
     * Linhas de exibição por eixo (web + PDF), na ordem da visão do ator. A visão só ordena —
     * o veredito é o mesmo para quem olha. Sem eixos (linha anterior ao recálculo) devolve os
     * seis eixos "Não consultado".
     *
     * @return array<string, array{label:string, classificacao:string, rotulo:string, hex:string, score:?int, avaliado:bool, coberto:bool, motivos:list<string>, cobertura_texto:string, desatualizado:bool}>
     */
    public function detalharEixos(?array $eixos, ?string $visao = null): array
    {
        $out = [];
        foreach (\App\Services\Risco\Eixo::ordemPara($visao) as $eixo) {
            $e = (array) ($eixos[$eixo] ?? []);
            $classificacao = (string) ($e['classificacao'] ?? 'nao_consultado');
            $avaliado = ($e['score'] ?? null) !== null;
            $semResposta = (int) ($e['fontes_sem_resposta'] ?? 0);
            $avaliadas = (int) ($e['fontes_avaliadas'] ?? 0);
            $desatualizado = (bool) ($e['desatualizado'] ?? false);

            $cobertura = match (true) {
                $avaliado => $avaliadas.' '.($avaliadas === 1 ? 'fonte consultada' : 'fontes consultadas')
                    .($semResposta > 0 ? ", {$semResposta} sem resposta" : ''),
                $semResposta > 0 => 'Sem resposta da origem',
                default => 'Não consultado',
            };
            if ($desatualizado) {
                $cobertura .= ' · desatualizado';
            }

            $out[$eixo] = [
                'label' => \App\Services\Risco\Eixo::label($eixo),
                'classificacao' => $classificacao,
                // Eixo limpo diz o fato ("Sem apontamentos"), não "Baixo Risco": o selo verde é do
                // global e só sai com cobertura; num dossiê crítico um "Baixo Risco" parcial confunde.
                'rotulo' => match (true) {
                    ! $avaliado => 'Não consultado',
                    $classificacao === 'baixo' => 'Sem apontamentos',
                    default => $this->getLabelClassificacao($classificacao),
                },
                'hex' => $this->getCorClassificacao($avaliado ? $classificacao : 'nao_avaliado'),
                'score' => $avaliado ? (int) $e['score'] : null,
                'avaliado' => $avaliado,
                'coberto' => (bool) ($e['coberto'] ?? false),
                'motivos' => array_values((array) ($e['motivos'] ?? [])),
                'cobertura_texto' => $cobertura,
                'desatualizado' => $desatualizado,
            ];
        }

        return $out;
    }

    /**
     * Motivos dos eixos adversos, do mais grave para o menos grave: primeiro o principal de cada
     * eixo (para o resumo curto citar eixos diferentes), depois os demais.
     *
     * @return list<string>
     */
    public function motivosOrdenados(?array $eixos): array
    {
        $rank = ['critico' => 3, 'alto' => 2, 'medio' => 1];
        $adversos = array_filter((array) $eixos, fn ($e) => is_array($e) && isset($rank[$e['classificacao'] ?? '']));
        uasort($adversos, fn (array $a, array $b) => $rank[$b['classificacao']] <=> $rank[$a['classificacao']]);

        $principais = [];
        $demais = [];
        foreach ($adversos as $e) {
            $motivos = array_values(array_map('strval', (array) ($e['motivos'] ?? [])));
            if ($motivos !== []) {
                $principais[] = array_shift($motivos);
                array_push($demais, ...$motivos);
            }
        }

        return array_values(array_unique([...$principais, ...$demais]));
    }

    /** detalharEixos() na ordem da visão de quem está logado (lente, não peso). */
    public function detalharParaAtor(?array $eixos): array
    {
        $user = auth()->user();

        return $this->detalharEixos($eixos, $user instanceof \App\Models\User ? $user->visaoNavegacao() : null);
    }

    /**
     * Metodologia do Score de Risco por eixos, para o PDF e o painel expansível.
     *
     * @return array{eixos: list<array{label:string, exemplos:string}>, faixas: list<array{label:string, faixa:string, hex:string}>, gravidades: list<array{fonte:string, regra:string}>, cobertura:string}
     */
    public function metodologiaEixos(): array
    {
        $exemplos = [
            'cadastral' => 'Situação na Receita (CNPJ ou CPF)',
            'fiscal' => 'CND Federal, CND Estadual, FGTS, CNDT, PGFN, CADIN e dívida ativa',
            'judicial' => 'Certidões de tribunais e MP, pesquisas processuais, falência e recuperação judicial',
            'credito' => 'Protestos e negativações em bureau',
            'integridade' => 'CEIS, CNEP, TCU, sanções internacionais, mandado de prisão, trabalho escravo',
            'ambiental' => 'IBAMA, CETESB e certidões ambientais',
            'imovel' => 'Ônus da matrícula lida por IA, restrições do GeoSampa (tombamento, desapropriação, área contaminada) e CND de obra',
        ];

        $eixos = [];
        foreach (\App\Services\Risco\Eixo::TODOS as $eixo) {
            $eixos[] = ['label' => \App\Services\Risco\Eixo::label($eixo), 'exemplos' => $exemplos[$eixo]];
        }

        return [
            'eixos' => $eixos,
            'faixas' => [
                ['label' => $this->getLabelClassificacao('baixo'), 'faixa' => 'nada adverso', 'hex' => $this->getCorClassificacao('baixo')],
                ['label' => $this->getLabelClassificacao('medio'), 'faixa' => '40–50', 'hex' => $this->getCorClassificacao('medio')],
                ['label' => $this->getLabelClassificacao('alto'), 'faixa' => '70–80', 'hex' => $this->getCorClassificacao('alto')],
                ['label' => $this->getLabelClassificacao('critico'), 'faixa' => '90–100', 'hex' => $this->getCorClassificacao('critico')],
            ],
            'gravidades' => [
                ['fonte' => 'Situação cadastral', 'regra' => 'Suspensa: alto · Inapta, baixada, nula, cancelada ou titular falecido: crítico'],
                ['fonte' => 'Recuperação judicial, falência ou liquidação', 'regra' => 'Crítico'],
                ['fonte' => 'CND Federal ou Estadual positiva; PGFN, CADIN, dívida ativa', 'regra' => 'Alto (dívida a partir de R$ 500 mil: crítico)'],
                ['fonte' => 'FGTS ou CNDT positiva', 'regra' => 'Médio'],
                ['fonte' => 'Protestos', 'regra' => 'A partir de R$ 500 mil ou 50 títulos: crítico · R$ 50 mil ou 5 títulos: alto · demais: médio'],
                ['fonte' => 'Negativações em bureau', 'regra' => 'A partir de R$ 1 milhão ou 20: crítico · R$ 50 mil ou 5: alto · demais: médio'],
                ['fonte' => 'Processos', 'regra' => 'Falência ou recuperação: crítico · execução ou ação penal em andamento contra o alvo: alto · demais: médio'],
                ['fonte' => 'Certidão judicial positiva', 'regra' => 'Criminal: alto · demais: médio'],
                ['fonte' => 'Sanções e integridade', 'regra' => 'Crítico'],
                ['fonte' => 'Ambiental', 'regra' => 'Embargo IBAMA ou área contaminada na CETESB: alto · demais: médio'],
                ['fonte' => 'Ônus da matrícula', 'regra' => 'Penhora, indisponibilidade, arresto, sequestro, ação averbada ou compromisso registrado: crítico · hipoteca ou alienação fiduciária: alto · demais: médio'],
                ['fonte' => 'Restrições do imóvel (GeoSampa)', 'regra' => 'Tombamento, desapropriação, área contaminada ou melhoramento viário: alto · demais: médio'],
            ],
            'cobertura' => 'O pior eixo define o risco; fonte não consultada nunca conta como limpa. "Baixo Risco" exige 2 eixos cobertos além do cadastral, sem nenhum apontamento; abaixo disso o resultado é "Sem apontamentos no que foi consultado". Valores a receber no Banco Central aparecem como achado a favor e não alteram o risco.',
        ];
    }

    /**
     * Atualiza ou cria o score de um participante (contraparte).
     */
    public function atualizarScore(Participante $participante, array $dados): ParticipanteScore
    {
        return $this->persistirScore(['participante_id' => $participante->id], $participante->user_id, $dados, $participante);
    }

    /**
     * Atualiza ou cria o score de um cliente (empresa gerida/própria).
     */
    public function atualizarScoreCliente(Cliente $cliente, array $dados): ParticipanteScore
    {
        return $this->persistirScore(['cliente_id' => $cliente->id], $cliente->user_id, $dados, $cliente);
    }

    /**
     * Persiste o score do alvo (participante OU cliente) — UPSERT pela chave do alvo.
     * NÃO toca em campos do alvo (situacao/regime/razao/ultima_consulta_em) — ver CLAUDE.md
     * "Laravel não atualiza participantes". A frescura vive em participante_scores.ultima_consulta_em.
     *
     * @param  array{participante_id?: int, cliente_id?: int}  $chaveAlvo
     */
    private function persistirScore(array $chaveAlvo, int $userId, array $dados, ?Model $alvo = null): ParticipanteScore
    {
        // Consulta parcial não pode apagar avaliação anterior: uma consulta só-cadastral
        // posterior zerava os subscores de certidão já persistidos e todo score virava
        // 'inconclusivo'. Mescla os dados novos sobre os já consultados — chave presente
        // na consulta nova prevalece; ausente mantém o dado anterior (a certidão antiga
        // segue datada: emissão/validade vivem dentro do próprio bloco).
        $existente = ParticipanteScore::where($chaveAlvo)->first();
        $dados = $this->mesclarDados($existente?->dados_consultados, $dados);

        // Subscores legados seguem gravados: alertas de certidão e cruzamentos do BI os leem.
        $scores = $this->calcularScores($dados);
        $avaliacao = $this->avaliar($dados);

        return ParticipanteScore::updateOrCreate(
            $chaveAlvo,
            [
                'user_id' => $userId,
                'score_cadastral' => $scores['cadastral'],
                'score_cnd_federal' => $scores['cnd_federal'],
                'score_cnd_estadual' => $scores['cnd_estadual'],
                'score_fgts' => $scores['fgts'],
                'score_trabalhista' => $scores['trabalhista'],
                'score_total' => $avaliacao['score_total'],
                'score_credito_reforma' => $this->scoreCreditoReforma($dados, $alvo),
                'classificacao' => $avaliacao['classificacao'],
                'eixos' => $avaliacao['eixos'],
                'cobertura' => $avaliacao['cobertura'] + ['a_favor' => $avaliacao['a_favor']],
                'metodologia_versao' => self::METODOLOGIA_VERSAO,
                'ultima_consulta_em' => now(),
                'dados_consultados' => $dados,
            ]
        );
    }

    /**
     * Anexa ao `resultado_dados` os ônus da leitura de matrícula por IA CONCLUÍDA desses
     * resultados (a mais recente), na chave `leitura_matricula` que o eixo Imóvel lê. Leitura
     * pendente, ilegível ou que falhou não entra: matrícula não lida não é matrícula limpa.
     *
     * @param  list<int>  $resultadoIds
     */
    public function comLeituraMatricula(array $dados, array $resultadoIds): array
    {
        $resultadoIds = array_values(array_filter($resultadoIds));
        if ($resultadoIds === []) {
            return $dados;
        }

        $leitura = \App\Models\MatriculaLeitura::whereIn('consulta_resultado_id', $resultadoIds)
            ->where('status', \App\Models\MatriculaLeitura::STATUS_CONCLUIDA)
            ->orderByDesc('id')
            ->value('leitura');

        if (is_array($leitura) && array_key_exists('onus_vigentes', $leitura)) {
            $dados['leitura_matricula'] = [
                'onus_vigentes' => array_values((array) $leitura['onus_vigentes']),
                'onus_cancelados' => array_values((array) ($leitura['onus_cancelados'] ?? [])),
            ];
        }

        return $dados;
    }

    /**
     * Leitura de matrícula concluída depois do fechamento do lote: recalcula o score persistido
     * do alvo daquele resultado com os ônus lidos. Chamado por `LeituraMatriculaService`.
     */
    public function aplicarLeituraMatricula(\App\Models\MatriculaLeitura $leitura): void
    {
        if (! $leitura->concluida() || $leitura->consulta_resultado_id === null) {
            return;
        }

        $resultado = ConsultaResultado::with(['participante', 'cliente'])->find($leitura->consulta_resultado_id);
        $dados = $this->comLeituraMatricula([], [(int) $leitura->consulta_resultado_id]);
        if ($resultado === null || $dados === []) {
            return;
        }

        if ($resultado->participante) {
            $this->atualizarScore($resultado->participante, $dados);
        } elseif ($resultado->cliente) {
            $this->atualizarScoreCliente($resultado->cliente, $dados);
        }
    }

    /**
     * Mescla uma consulta nova sobre os dados já consultados do alvo: chave presente na nova
     * prevalece; ausente mantém a anterior (a certidão antiga segue datada dentro do bloco).
     * Consulta parcial não pode apagar avaliação anterior.
     */
    public function mesclarDados(?array $existentes, array $novos): array
    {
        if (! is_array($existentes)) {
            return $novos;
        }

        $consultasRealizadas = array_values(array_unique(array_merge(
            (array) ($existentes['consultas_realizadas'] ?? []),
            (array) ($novos['consultas_realizadas'] ?? []),
        )));
        $dados = array_merge($existentes, $novos);
        if ($consultasRealizadas !== []) {
            $dados['consultas_realizadas'] = $consultasRealizadas;
        }

        return $dados;
    }

    /**
     * Obtem estatisticas de risco para um usuario. O $escopo opcional permite filtrar
     * (ex.: por cliente) — recebe o query builder de ParticipanteScore.
     */
    public function getEstatisticas(int $userId, ?\Closure $escopo = null): array
    {
        $query = ParticipanteScore::where('user_id', $userId);

        if ($escopo) {
            $escopo($query);
        }

        $totais = $query
            ->select(
                DB::raw('COUNT(CASE WHEN score_total IS NOT NULL THEN 1 END) as total'),
                DB::raw("COUNT(CASE WHEN classificacao = 'baixo' THEN 1 END) as baixo"),
                DB::raw("COUNT(CASE WHEN classificacao = 'medio' THEN 1 END) as medio"),
                DB::raw("COUNT(CASE WHEN classificacao = 'alto' THEN 1 END) as alto"),
                DB::raw("COUNT(CASE WHEN classificacao = 'critico' THEN 1 END) as critico"),
                DB::raw("COUNT(CASE WHEN classificacao = 'inconclusivo' THEN 1 END) as inconclusivo"),
                DB::raw("COUNT(CASE WHEN classificacao = 'nao_avaliado' OR score_total IS NULL THEN 1 END) as nao_avaliado"),
                DB::raw('AVG(score_total) as media_score')
            )
            ->first();

        return [
            'total_avaliados' => (int) ($totais->total ?? 0),
            'baixo_risco' => (int) ($totais->baixo ?? 0),
            'medio_risco' => (int) ($totais->medio ?? 0),
            'alto_risco' => (int) ($totais->alto ?? 0),
            'critico' => (int) ($totais->critico ?? 0),
            'inconclusivo' => (int) ($totais->inconclusivo ?? 0),
            'nao_avaliado' => (int) ($totais->nao_avaliado ?? 0),
            'media_score' => round((float) ($totais->media_score ?? 0), 1),
        ];
    }

    /**
     * Rótulos das categorias LEGADAS de calcularScores() (ParticipanteScore::scores_detalhados).
     *
     * @return array<string,string>
     */
    public static function categoriaLabels(): array
    {
        return [
            'cadastral' => 'Situação Cadastral',
            'cnd_federal' => 'CND Federal',
            'cnd_estadual' => 'CND Estadual',
            'fgts' => 'FGTS/CRF',
            'trabalhista' => 'CNDT (Trabalhista)',
        ];
    }

    // ============ Adapter: resultado_dados (aninhado) -> subscore por categoria ============

    /**
     * Situação cadastral → subscore. Ausente/desconhecida = null (não avaliado).
     * null nunca é tratado como irregular (ver Participante::classificarSituacao).
     */
    private function scoreCadastral(array $dados): ?int
    {
        $situacao = $dados['situacao_cadastral'] ?? null;

        if (empty($situacao)) {
            return null;
        }

        return match (mb_strtoupper((string) $situacao)) {
            'ATIVA' => 0,
            'SUSPENSA' => 50,
            'INAPTA', 'BAIXADA', 'NULA' => 100,
            default => null,
        };
    }

    /**
     * Certidão (CND/CRF/CNDT) → subscore, classificada pelo padrão canônico CertidaoBadge.
     * Regular → 0; Irregular → penalidade; INDETERMINADA/indisponível/ausente → null.
     */
    private function subscoreCertidao(mixed $valor, int $penalidade): ?int
    {
        if ($valor === null || $valor === '' || $valor === []) {
            return null;
        }

        $hex = CertidaoBadge::classificar($valor, aplicarIndeterminado: true)['hex'];

        return match ($hex) {
            CertidaoBadge::HEX_REGULAR => 0,
            CertidaoBadge::HEX_IRREGULAR => $penalidade,
            default => null, // indeterminado, neutro, não encontrada → não avaliado
        };
    }
}
