<?php

namespace App\Support\Pdf;

use App\Models\BemEncontrado;
use App\Models\CalculoAtualizacao;
use App\Models\CalculoCustoProcesso;
use App\Models\ConsultaResultado;
use App\Models\Investigacao;
use App\Models\Processo;
use App\Models\User;
use App\Services\Consultas\Cartorio\DocumentoSemRequerente;
use App\Services\Correcao\CatalogoIndices;
use App\Services\Monitoramento\PolosProcesso;
use App\Services\Relatorios\LeitorResultados;
use App\Support\Bem;
use App\Support\Documento as Doc;
use App\Support\PdfReport;
use App\Support\Reports\AnexosPdf;
use App\Support\Reports\MarcaCliente;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Peça Jurídica: a memória de cálculo e o custo do processo, na porta do PR 1 (`Documento::render`).
 *
 * A P1 da memória é o modelo Simples inteiro e precisa caber numa folha. Quando não cabe, sai primeiro
 * a soma do quadro do total, depois os critérios descem; total, ressalva, demonstrativo e QR ficam.
 * Quem decide é a própria folha: cada variante é impressa sozinha e a que não estoura vence.
 * O motor de cálculo não muda: tudo aqui lê o que `MotorAtualizacaoJudicial` e `MotorCustoProcesso`
 * devolvem.
 */
final class Calculo
{
    /** Lançamentos e linhas de custo impressos. Acima disto, o PDF recorta e os totais seguem inteiros. */
    public const LIMITE = 150;

    /** Contas abertas no modelo Completo (uma caixa por lançamento): o resto segue a mesma regra. */
    public const CONTAS = 60;

    /** Acima disto, a P1 resume por tipo e a lista completa segue nas páginas seguintes. */
    private const LISTA_NA_P1 = 8;

    /** Largura de um caractere do IBM Plex Mono a 12 px: a coluna de número é medida por ela. */
    private const MONO = 7.2;

    /** Altura útil de uma página de continuação (margens 140 e 69 do fluxo). */
    private const ALTURA_CONTINUACAO = 914;

    private const TIPOS = ['debito' => 'Débito', 'credito' => 'Pagamento', 'custas' => 'Custas', 'despesas' => 'Despesas'];

    private const DE_QUEM = ['IBGE' => 'do IBGE', 'FGV' => 'da FGV', 'BCB' => 'do Banco Central', 'B3' => 'da B3'];

    private const MARCOS = [
        'Trânsito em Julgado' => '/tr[âa]nsit/iu',
        'Sentença' => '/senten[çc]a/iu',
        'Acórdão' => '/ac[óo]rd[ãa]o/iu',
        'Citação' => '/cita[çc][ãa]o/iu',
        'Intimação' => '/intima[çc][ãa]o/iu',
        'Distribuição' => '/distribu/iu',
    ];

    /**
     * @param  array<string, mixed>  $form  Entrada efetiva (o request já com o payload do assistente)
     * @param  array<string, mixed>  $memoria  Saída de `MemoriaAtualizacao::deEntrada`
     */
    public static function memoria(
        array $form,
        array $memoria,
        string $modelo,
        User $ator,
        ?CalculoAtualizacao $salvo = null,
        ?Processo $processo = null,
        bool $incluirBens = true,
    ): string {
        $completo = $modelo === 'completo';
        $todas = array_values($memoria['linhas'] ?? []);
        $linhas = array_slice($todas, 0, self::LIMITE);
        $especie = self::especie($form, $processo);
        $final = self::data($form['data_correcao'] ?? null);
        $hash = $salvo ? PdfReport::hashDocumento('calculo', $salvo->user_id, $salvo->id)
            : PdfReport::hashDocumento('calculo', $ator->id, md5(json_encode($form)));
        [$marca, $assinatura] = self::marca($ator);
        $fases = self::fases($form, $memoria);
        $partes = self::partes($processo, $form, $especie['chave'], $ator->id);
        $marcos = self::marcos($processo, $linhas, $form);
        $bens = $incluirBens ? self::bens($ator->id, $processo) : null;
        $anexos = [];
        $copias = [];

        try {
            if ($bens) {
                [$bens, $anexos, $copias] = self::anexarCertidoes($bens);
            }

            $dados = [
                'estilos' => 'pdf.calculo._estilos',
                'titulo' => 'Memória de Cálculo',
                'numero' => 'OD-'.implode('-', str_split($hash, 4)),
                'lembrete' => self::lembrete($processo, $form, $partes),
                'especie' => $especie,
                'caixa' => [
                    'numero' => $processo?->numero_formatado ?: (($form['numero_processo'] ?? null) ?: null),
                    'orgao' => self::orgao($processo),
                    'partes' => $partes,
                ],
                'total' => self::total($form, $memoria, $especie['chave'], $todas, $final),
                'ressalvas' => self::ressalvas($form, $memoria, $fases, $final, count($todas), $completo),
                'criterios' => self::criterios($form, $memoria, $especie['chave'], $fases, $todas, $final, $bens),
                'linhaIndices' => self::linhaIndices($fases, $todas, $form, $memoria),
                'datas' => $completo && $especie['chave'] === 'cumprimento' ? self::datas($linhas, $marcos, $form) : [],
                'contas' => $completo ? self::contas(array_slice($linhas, 0, self::CONTAS), $form, $fases, $especie['chave']) : [],
                'regras' => $completo ? self::regras($todas) : [],
                'indices' => $completo ? self::fontesIndices($todas, $memoria) : [],
                'baseLegal' => trim(($memoria['base_legal'] ?? '').' '.match ($especie['chave']) {
                    'execucao' => 'Código de Processo Civil, art. 798.',
                    'cumprimento' => 'Código de Processo Civil, arts. 523 e 524.',
                    default => '',
                }),
                'bens' => $bens ? $bens + ['tabelas' => self::tabelasBens($bens)] : null,
                'quantidade' => count($todas),
                'pontos' => self::pontos(),
                'recorte' => count($todas) > self::LIMITE ? ['exibidos' => count($linhas), 'total' => count($todas)] : null,
                'recorteContas' => $completo && count($todas) > self::CONTAS ? ['exibidos' => self::CONTAS, 'total' => count($todas)] : null,
                'prova' => [
                    'sha256' => hash('sha256', json_encode([$form, $memoria])),
                    'tipo' => 'calc',
                    'hashDocumento' => $hash,
                    'rotuloSha' => 'Impressão Digital do Cálculo',
                    'camposProcedencia' => array_filter(['Calculado por' => $assinatura, 'Versão' => $salvo ? 'Versão '.$salvo->versao : null]),
                    'compacta' => true,
                ],
            ];

            // A P1 que cabe. A lista longa já nasce resumida; a curta só resume se nada mais couber.
            $resumir = count($todas) > self::LISTA_NA_P1;
            $p1 = null;
            foreach ([false, true] as $forcarResumo) {
                if ($forcarResumo && $resumir) {
                    break;
                }
                $resumo = $resumir || $forcarResumo;
                $dados['demonstrativo'] = self::demonstrativo($form, $memoria, $especie['chave'], $todas, $linhas, $resumo, $marcos);
                foreach (self::variantes($dados['total'], $dados['ressalvas'], count($partes)) as $variante) {
                    try {
                        $prova = Documento::render('pdf.calculo.memoria', $dados + ['paginas' => [['folha' => 'p1'] + $variante]], $marca);
                        $p1 = ['folha' => 'p1', 'resumo' => $resumo] + $variante;
                        break 2;
                    } catch (RuntimeException $e) {
                        if (! str_starts_with($e->getMessage(), 'Conteúdo excedeu')) {
                            throw $e;
                        }
                    }
                }
            }
            if ($p1 === null) {
                throw new RuntimeException('A primeira página da memória de cálculo não coube em nenhuma variante.');
            }

            $continuacao = ['folha' => 'continuacao', 'fluxo' => true, 'parte' => 'continuacao'];
            $dados['partesNaContinuacao'] = count($partes) > 6 || ! ($p1['partesNaP1'] ?? true);
            $dados['criteriosNaP1'] = $p1['comCriterios'];
            $dados['ressalvasNaP1'] = $p1['ressalvasNaP1'];
            $temContinuacao = $completo || $p1['resumo'] || ! $p1['comCriterios'] || $dados['partesNaContinuacao']
                || count($dados['ressalvas']) > $p1['ressalvasNaP1'];
            if (! $temContinuacao) {
                $dados['linhaIndices'] = null;
            }
            $dados['blocos'] = $p1['resumo'] ? self::blocos($form, $memoria, $especie['chave'], $todas, $linhas, $marcos, $dados, $p1) : [];

            // Só a P1: a folha que coube já é o documento, sem imprimir de novo.
            if (! $temContinuacao && ! $bens) {
                return $prova;
            }
            $paginas = [$p1];
            if ($temContinuacao) {
                $paginas[] = $continuacao;
            }
            if ($bens) {
                $paginas[] = ['folha' => 'bens', 'fluxo' => true, 'parte' => 'bens'];
            }

            return Documento::render('pdf.calculo.memoria', $dados + ['paginas' => $paginas], $marca, $anexos);
        } finally {
            foreach ($copias as [$copia, $original]) {
                DocumentoSemRequerente::descartar($copia, $original);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $memoria  Saída de `MotorCustoProcesso::calcular`
     */
    public static function custo(array $form, array $memoria, User $ator, ?CalculoCustoProcesso $salvo = null): string
    {
        $hash = $salvo ? PdfReport::hashDocumento('custo', $salvo->user_id, $salvo->id)
            : PdfReport::hashDocumento('custo', $ator->id, md5(json_encode($form)));
        [$marca, $assinatura] = self::marca($ator);
        $meses = (int) ($memoria['duracao_meses'] ?? 0);
        $periodo = $meses.' '.($meses === 1 ? 'Mês' : 'Meses');
        $todas = array_values($memoria['linhas'] ?? []);
        $linhas = array_slice($todas, 0, self::LIMITE);
        $reembolso = (int) ($memoria['total_reembolsavel_cents'] ?? 0);
        $titulo = self::titulo(TextoComprovante::nome(trim((string) ($form['titulo'] ?? '')))) ?: 'Estimativa de Custo';
        $categorias = $memoria['por_categoria'] ?? [];
        usort($categorias, fn ($a, $b) => $b['total_cents'] <=> $a['total_cents']);
        $maior = max(1, (int) ($categorias[0]['total_cents'] ?? 1));

        $dados = [
            'estilos' => 'pdf.calculo._estilos',
            'titulo' => 'Custo do Processo',
            'numero' => 'OD-'.implode('-', str_split($hash, 4)),
            'lembrete' => $titulo.(filled($form['numero_processo'] ?? null) ? ', Processo '.$form['numero_processo'] : ''),
            'caixa' => [
                'nome' => $titulo,
                'processo' => ($form['numero_processo'] ?? null) ?: null,
                'fichas' => [
                    'Período' => $periodo,
                    'Linhas' => number_format(count($todas), 0, ',', '.'),
                    'Horas de Equipe' => self::numero((float) ($memoria['horas_totais'] ?? 0), 1),
                    'Média por Mês' => self::reais((int) ($memoria['media_mensal_cents'] ?? 0)),
                ],
            ],
            'total' => $reembolso > 0 ? [
                'rotulo' => 'Custo Líquido em '.$periodo,
                'valor' => self::reais((int) $memoria['custo_liquido_cents']),
                'frase' => 'É o que sai do caixa do escritório e não volta: o custo total, menos as despesas que o cliente reembolsa.',
                'soma' => [
                    ['rotulo' => 'Custo Total', 'valor' => self::reais((int) $memoria['total_cents'])],
                    ['rotulo' => 'Reembolsável', 'valor' => self::reais($reembolso), 'operador' => '−'],
                    ['rotulo' => 'Custo Líquido', 'valor' => self::reais((int) $memoria['custo_liquido_cents']), 'operador' => '='],
                ],
            ] : [
                'rotulo' => 'Custo Total em '.$periodo,
                'valor' => self::reais((int) ($memoria['total_cents'] ?? 0)),
                'frase' => 'Nada reembolsável: o custo líquido é o próprio total.',
                'soma' => [],
            ],
            'categorias' => array_map(fn ($c) => [
                'rotulo' => self::titulo($c['label']),
                'pct' => self::numero((float) $c['pct'], 1).'%',
                'valor' => self::reais((int) $c['total_cents']),
                'largura' => max(1, (int) round(358 * $c['total_cents'] / $maior)),
            ], $categorias),
            'grafico' => self::grafico($memoria),
            'dadosPremissas' => [
                'Dias Úteis por Mês' => (string) (int) ($memoria['dias_uteis_mes'] ?? 0),
                'Semanas por Mês' => self::numero((float) ($memoria['semanas_mes'] ?? 0), 2),
                'Não Inclui' => 'Honorários e Sucumbência',
            ],
            'contas' => self::tabela(
                [['Custo', null, false], ['A Conta', 290, false], ['Volta', 56, false], ['Valor', 0, true]],
                array_merge(array_map(fn ($c) => ['celulas' => [
                    ['t' => $c['nome'], 'forte' => true, 'n' => $c['categoria'], 'abaixo' => true],
                    ['t' => $c['conta']],
                    ['t' => $c['volta']],
                    ['t' => $c['valor'], 'm' => true],
                ]], self::contasCusto($linhas, $meses, (int) ($memoria['dias_uteis_mes'] ?? 0), (float) ($memoria['semanas_mes'] ?? 0))), array_map(fn ($t) => ['celulas' => [
                    ['t' => $t[0], 'span' => 3], ['t' => $t[1], 'm' => true],
                ], 'classe' => $t[2]], array_values(array_filter([
                    ['Custo Total', self::reais((int) ($memoria['total_cents'] ?? 0), false), 'forte'],
                    $reembolso > 0 ? ['Reembolsável pelo Cliente', self::reais(-$reembolso, false), ''] : null,
                    $reembolso > 0 ? ['Custo Líquido', self::reais((int) $memoria['custo_liquido_cents'], false), 'total'] : null,
                ])))),
                null,
            ),
            'descricao' => trim((string) ($form['descricao'] ?? '')),
            'observacoes' => trim((string) ($form['observacoes'] ?? '')),
            'avisos' => array_values($memoria['avisos'] ?? []),
            'recorte' => count($todas) > self::LIMITE ? ['exibidos' => count($linhas), 'total' => count($todas)] : null,
            'prova' => [
                'sha256' => hash('sha256', json_encode([$form, $memoria])),
                'tipo' => 'custo',
                'hashDocumento' => $hash,
                'rotuloSha' => 'Impressão Digital da Estimativa',
                'camposProcedencia' => array_filter(['Calculado por' => $assinatura, 'Versão' => $salvo ? 'Versão '.$salvo->versao : null]),
                'compacta' => true,
            ],
        ];
        // A P1 que cabe: primeiro sem as premissas (descem para a página 2), depois sem o gráfico.
        $p1 = null;
        foreach ([['premissas' => true, 'comGrafico' => true], ['premissas' => false, 'comGrafico' => true], ['premissas' => false, 'comGrafico' => false]] as $variante) {
            try {
                Documento::render('pdf.calculo.custo', $dados + ['paginas' => [['folha' => 'p1'] + $variante]], $marca);
                $p1 = ['folha' => 'p1'] + $variante;
                $dados['premissasNaP1'] = $variante['premissas'];
                $dados['graficoNaP1'] = $variante['comGrafico'];
                break;
            } catch (RuntimeException $e) {
                if (! str_starts_with($e->getMessage(), 'Conteúdo excedeu')) {
                    throw $e;
                }
            }
        }
        if ($p1 === null) {
            throw new RuntimeException('A primeira página do custo do processo não coube em nenhuma variante.');
        }

        return Documento::render('pdf.calculo.custo', $dados + ['paginas' => [$p1, ['folha' => 'contas', 'fluxo' => true]]], $marca);
    }

    /**
     * Há caso do Estúdio para o executado e algo levantado nele? É o que a tela pergunta antes de
     * oferecer a caixa "Incluir Bens à Penhora".
     *
     * @return array<string, mixed>|null
     */
    public static function bens(int $userId, ?Processo $processo): ?array
    {
        if ($processo === null) {
            return null;
        }
        $polos = app(PolosProcesso::class);
        $documentos = [];
        foreach ($polos->legiveis($processo) as $parte) {
            if ($parte['polo'] === 'passivo' && ($doc = $polos->noCadastro($userId, $parte['nome'])['documento'] ?? null)) {
                $documentos[] = Doc::normalizar($doc);
            }
        }
        $documentos = array_values(array_unique(array_filter($documentos)));
        if ($documentos === []) {
            return null;
        }

        $nosCasos = DB::table('investigacao_pessoa')->join('pessoas', 'pessoas.id', '=', 'investigacao_pessoa.pessoa_id')
            ->where('investigacao_pessoa.user_id', $userId)->whereIn('pessoas.documento', $documentos)
            ->select('investigacao_pessoa.investigacao_id');
        $caso = Investigacao::where('user_id', $userId)
            ->where(fn ($q) => $q->whereIn('alvo_documento', $documentos)->orWhereIn('id', $nosCasos))
            ->latest('updated_at')->first();
        if ($caso === null) {
            return null;
        }

        $achados = BemEncontrado::doUsuario($userId)->whereIn('alvo_documento', $documentos)
            ->orderByDesc('consultado_em')->limit(60)->get();
        $emNome = [null, Bem::VINCULO_PROPRIETARIO, Bem::VINCULO_USUFRUTUARIO, Bem::VINCULO_TITULAR, Bem::VINCULO_DETENTOR];
        $imoveis = $veiculos = [];
        foreach ($achados as $bem) {
            if (! in_array($bem->vinculo, $emNome, true)) {
                continue;
            }
            $registro = $bem->registro() ?? [];
            if (Bem::ehImovel($bem->tipo)) {
                $matricula = $registro['matricula'] ?? (preg_match('/\d/', (string) $bem->identificador) ? $bem->identificador : null);
                $imoveis[] = [
                    'titulo' => $matricula ? 'Matrícula '.$matricula : $bem->rotuloTipo(),
                    'detalhe' => implode(', ', array_filter([$matricula ? $bem->rotuloTipo() : null, $bem->medidaFormatada()])),
                    'onde' => $registro['cartorio'] ?? implode(', ', array_filter([$bem->municipio, $bem->uf])),
                    'situacao' => $registro['situacao'] ?? null,
                    'chave' => self::chaveMatricula($matricula),
                ];
            } elseif ($bem->tipo === Bem::TIPO_VEICULO) {
                $restricoes = array_values(array_filter((array) data_get($bem->detalhes, 'restricoes', []), 'is_string'));
                $veiculos[] = [
                    'placa' => (string) $bem->identificador,
                    'detalhe' => trim((string) $bem->descricao),
                    'situacao' => $restricoes ? TextoComprovante::nome($restricoes[0]) : null,
                ];
            }
        }

        $certidoes = [];
        $fontes = ['registradores_certidao', 'registradores_certidao_direta', 'registradores_matricula', 'registradores_matricula_direta'];
        $resultados = ConsultaResultado::query()
            ->whereHas('lote', fn ($q) => $q->where('user_id', $userId))
            ->where(fn ($q) => $q->whereHas('participante', fn ($p) => $p->whereIn('documento', $documentos))
                ->orWhereHas('cliente', fn ($c) => $c->whereIn('documento', $documentos)))
            ->where(fn ($q) => $q->whereRaw('jsonb_exists_any(resultado_dados, ?)', ['{'.implode(',', $fontes).'}']))
            ->orderByDesc('consultado_em')->limit(30)->get();
        $leitor = app(LeitorResultados::class);
        foreach ($resultados as $resultado) {
            $dadosResultado = (array) $resultado->resultado_dados;
            foreach ($fontes as $fonte) {
                $relativo = isset($dadosResultado[$fonte]) ? $leitor->comprovante($dadosResultado, $fonte) : null;
                $matricula = data_get($dadosResultado, $fonte.'.identificadores.matricula') ?? data_get($dadosResultado, '_alvo_contexto.imovel_matricula');
                $chave = self::chaveMatricula($matricula);
                // Uma certidão por matrícula, a de fé pública primeiro (a lista vem do mais novo).
                if ($relativo === null || $chave === '' || isset($certidoes[$chave]) && $certidoes[$chave]['inteiro']) {
                    continue;
                }
                $inteiro = str_starts_with($fonte, 'registradores_certidao');
                $certidoes[$chave] = [
                    'rotulo' => 'Matrícula '.$matricula.', '.($inteiro ? 'Inteiro Teor' : 'Visualização'),
                    'detalhe' => implode(', ', array_filter([
                        data_get($dadosResultado, '_alvo_contexto.imovel_cartorio'),
                        data_get($dadosResultado, '_alvo_contexto.imovel_uf'),
                        'Emitida em '.$resultado->consultado_em?->format('d/m/Y'),
                    ])),
                    'relativo' => $relativo,
                    'fonte' => $fonte,
                    'inteiro' => $inteiro,
                    'chave' => $chave,
                ];
            }
        }

        if ($imoveis === [] && $veiculos === [] && $certidoes === []) {
            return null;
        }

        return [
            'userId' => $userId,
            'caso' => trim((string) $caso->nome) ?: 'Sem Nome',
            'desde' => $caso->created_at?->format('d/m/Y'),
            'imoveis' => array_slice($imoveis, 0, 20),
            'veiculos' => array_slice($veiculos, 0, 20),
            'certidoes' => array_slice(array_values($certidoes), 0, 10),
        ];
    }

    /**
     * Cópia sem o requerente de cada certidão, que vai anexada no fim do PDF. A que não sai limpa fica
     * fora: nenhum PDF de cartório sai com quem pediu.
     *
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<array{string, string}>}
     */
    private static function anexarCertidoes(array $bens): array
    {
        $anexos = $copias = $certidoes = [];
        $pagina = 0;
        foreach ($bens['certidoes'] as $certidao) {
            $original = AnexosPdf::caminho($certidao['relativo'], $bens['userId']);
            $copia = $original ? app(DocumentoSemRequerente::class)->paraEntrega($original, $certidao['fonte']) : null;
            $paginas = $copia ? AnexosPdf::paginas($copia) : null;
            if ($copia === null || ! $paginas) {
                if ($copia !== null) {
                    DocumentoSemRequerente::descartar($copia, (string) $original);
                }

                continue;
            }
            $copias[] = [$copia, $original];
            $anexos[] = $copia;
            $certidoes[] = $certidao + ['deslocamento' => $pagina, 'paginas' => $paginas, 'sha' => substr(hash_file('sha256', $copia), 0, 16)];
            $pagina += $paginas;
        }
        $bens['certidoes'] = $certidoes;

        return [$bens, $anexos, $copias];
    }

    /** @return array{chave: string, pilula: string} */
    private static function especie(array $form, ?Processo $processo): array
    {
        $classe = TextoComprovante::nome((string) ($processo?->classe ?? ''));
        if (preg_match('/execu[çc][ãa]o/iu', $classe) && ! preg_match('/cumprimento/iu', $classe)) {
            return ['chave' => 'execucao', 'pilula' => mb_strlen($classe) <= 40 ? self::titulo($classe) : 'Execução'];
        }
        if (($form['respostas_assistente']['fluxo'] ?? null) === 'sentenca' || preg_match('/cumprimento/iu', $classe)) {
            return ['chave' => 'cumprimento', 'pilula' => 'Cumprimento de Sentença'];
        }

        return ['chave' => 'atualizacao', 'pilula' => 'Atualização de Valor'];
    }

    /** @return array{MarcaCliente, string} */
    private static function marca(User $ator): array
    {
        $empresa = $ator->accountOwner()->empresaPropria();
        $nome = TextoComprovante::nome((string) ($empresa?->nome_fantasia ?: $empresa?->razao_social ?: $empresa?->nome ?: $ator->name));
        $oab = null;
        if (filled($ator->oab_numero)) {
            $digitos = preg_replace('/\D/', '', (string) $ator->oab_numero);
            $numero = $digitos === (string) $ator->oab_numero ? number_format((int) $digitos, 0, ',', '.') : (string) $ator->oab_numero;
            $oab = 'OAB/'.strtoupper((string) $ator->oab_uf).' '.$numero;
        }

        return [
            new MarcaCliente(['nome' => $nome, 'contato' => $oab]),
            implode(', ', array_filter([TextoComprovante::nome((string) $ator->name), $oab])),
        ];
    }

    /** @return list<array{papel: string, nome: string, documento: ?string, polo: string}> */
    private static function partes(?Processo $processo, array $form, string $especie, int $userId): array
    {
        $rotulos = $especie === 'atualizacao' ? ['ativo' => 'Parte Autora', 'passivo' => 'Parte Ré'] : ['ativo' => 'Exequente', 'passivo' => 'Executado'];
        $partes = [];
        if ($processo) {
            $polos = app(PolosProcesso::class);
            foreach ($polos->legiveis($processo) as $parte) {
                if ($parte['polo'] !== null && trim($parte['nome']) !== '') {
                    $doc = $polos->noCadastro($userId, $parte['nome'])['documento'] ?? null;
                    $partes[] = ['papel' => $rotulos[$parte['polo']], 'nome' => TextoComprovante::nome($parte['nome']), 'documento' => self::documento($doc), 'polo' => $parte['polo']];
                }
            }
            usort($partes, fn ($a, $b) => $a['polo'] <=> $b['polo']);
        }
        if ($partes === []) {
            foreach (['ativo' => 'parte_autora', 'passivo' => 'parte_re'] as $polo => $campo) {
                if (filled($form[$campo] ?? null)) {
                    $partes[] = ['papel' => $rotulos[$polo], 'nome' => TextoComprovante::nome((string) $form[$campo]), 'documento' => null, 'polo' => $polo];
                }
            }
        }

        return $partes;
    }

    private static function documento(?string $doc): ?string
    {
        $limpo = Doc::normalizar($doc);

        return $limpo === '' ? null : (strlen($limpo) === 11 ? 'CPF ' : 'CNPJ ').Doc::formatar($limpo);
    }

    private static function orgao(?Processo $processo): ?string
    {
        if ($processo === null) {
            return null;
        }
        $vara = TextoComprovante::nome((string) $processo->vara);
        $foro = TextoComprovante::nome((string) $processo->foro);

        return implode(', ', array_filter([$vara, $foro !== '' && ! str_contains(mb_strtolower($vara), mb_strtolower($foro)) ? $foro : null, $processo->tribunal])) ?: null;
    }

    private static function lembrete(?Processo $processo, array $form, array $partes): string
    {
        $numero = $processo?->numero_formatado ?: ($form['numero_processo'] ?? null);
        $curto = function (string $polo) use ($partes): ?string {
            $doPolo = array_values(array_filter($partes, fn ($p) => $p['polo'] === $polo));
            if ($doPolo === []) {
                return null;
            }
            $nome = $doPolo[0]['nome'];
            // Nome longo encurta na palavra, sem terminar em conectivo ("Vale do").
            if (mb_strlen($nome) > 40) {
                $palavras = [];
                foreach (explode(' ', $nome) as $palavra) {
                    if (mb_strlen(implode(' ', [...$palavras, $palavra])) > 40) {
                        break;
                    }
                    $palavras[] = $palavra;
                }
                while (count($palavras) > 1 && in_array(mb_strtolower(end($palavras)), ['de', 'da', 'do', 'das', 'dos', 'e'], true)) {
                    array_pop($palavras);
                }
                $nome = implode(' ', $palavras);
            }

            return $nome.(count($doPolo) > 1 ? ' e Outros '.(count($doPolo) - 1) : '');
        };
        $lados = array_filter([$curto('ativo'), $curto('passivo')]);

        return implode(', ', array_filter([$numero ? 'Processo '.$numero : null, $lados ? implode(' Contra ', $lados) : null])) ?: self::titulo(TextoComprovante::nome(trim((string) ($form['titulo'] ?? ''))));
    }

    /**
     * As fases que valeram no cálculo, para os critérios e a linha dos índices. O regime do modo avançado
     * não guarda fases: vira uma só, com o rótulo dele.
     *
     * @return list<array{inicio: ?string, indice: ?string, juros: string, composto: bool}>
     */
    private static function fases(array $form, array $memoria): array
    {
        $juros = function (array $fase): string {
            return match (true) {
                ($fase['juros_indice'] ?? null) === 'taxa_legal' => 'Taxa Legal',
                in_array($fase['juros_indice'] ?? null, ['poupanca', 'poupanca_juros'], true) => 'Juros da Poupança',
                ($fase['indice'] ?? null) === 'selic' && (float) ($fase['juros_taxa_mensal'] ?? 0) <= 0 => 'Embutidos na SELIC',
                (float) ($fase['juros_taxa_mensal'] ?? 0) > 0 => self::numero((float) $fase['juros_taxa_mensal'], 2).'% ao Mês',
                default => 'Sem Juros',
            };
        };
        $cruas = match ($form['regime'] ?? 'taxa_legal') {
            'personalizado' => array_values((array) ($form['fases'] ?? [])),
            'tema810' => [['indice' => 'ipcae', 'juros_taxa_mensal' => 1]],
            'selic_pura' => [['indice' => 'selic']],
            'ipca_puro' => [['indice' => 'ipca']],
            default => [['indice' => 'ipca', 'juros_indice' => 'taxa_legal']],
        };
        usort($cruas, fn ($a, $b) => (string) ($a['data_inicio'] ?? '') <=> (string) ($b['data_inicio'] ?? ''));

        return array_map(fn ($f) => [
            'inicio' => $f['data_inicio'] ?? null,
            'indice' => in_array($f['indice'] ?? null, [null, '', 'nenhum'], true) ? null : $f['indice'],
            'juros' => $juros($f),
            'composto' => (bool) ($f['juros_composto'] ?? false),
        ], $cruas);
    }

    private static function sigla(?string $indice): string
    {
        return $indice === null ? 'Sem Correção' : explode(' (', CatalogoIndices::rotulo($indice))[0];
    }

    /** @return array<string, mixed> */
    private static function total(array $form, array $memoria, string $especie, array $todas, string $final): array
    {
        $principal = (int) ($memoria['principal_atualizado_cents'] ?? 0);
        $juros = (int) ($memoria['juros_total_cents'] ?? 0);
        $custas = (int) ($memoria['total_custas_cents'] ?? 0);
        $sucumbencia = (int) ($memoria['sucumbenciais_cents'] ?? 0);
        $multa = (int) ($memoria['multa_cents'] ?? 0);
        $art523 = (int) ($memoria['cumprimento_cents'] ?? 0);
        $honorarios = self::rotuloHonorarios($form);

        $soma = $especie === 'cumprimento' ? [
            ['rotulo' => 'Condenação', 'centavos' => $principal],
            ['rotulo' => 'Honorários da Sentença', 'centavos' => $sucumbencia],
            ['rotulo' => 'Custas', 'centavos' => $custas],
            ['rotulo' => 'Multa e Honorários, 523', 'centavos' => $multa + $art523],
        ] : [
            ['rotulo' => 'Principal Corrigido', 'centavos' => $principal - $juros],
            ['rotulo' => 'Juros de Mora', 'centavos' => $juros],
            ['rotulo' => 'Custas', 'centavos' => $custas],
            ['rotulo' => 'Multa', 'centavos' => $multa],
            ['rotulo' => $honorarios, 'centavos' => $sucumbencia + $art523],
        ];
        $soma = array_values(array_filter($soma, fn ($item) => $item['centavos'] !== 0));
        foreach ($soma as $i => &$item) {
            $item['valor'] = self::reais($item['centavos']);
            $item['operador'] = $i > 0 ? '+' : null;
        }
        unset($item);
        // Cabe numa linha? Cada parcela ocupa o maior entre o rótulo (Archivo 12) e o valor (mono 14).
        $largura = array_sum(array_map(fn ($i) => max(mb_strlen($i['rotulo']) * 6.4, mb_strlen($i['valor']) * 8.4) + 8, $soma)) + 20 * max(0, count($soma) - 1);

        return [
            'rotulo' => 'Total Devido em '.$final,
            'valor' => self::reais((int) ($memoria['total_devido_cents'] ?? $memoria['total_geral_cents'] ?? 0)),
            'frase' => self::frase($form, $memoria, $especie, $todas),
            'soma' => count($soma) > 1 && $largura <= 642 ? $soma : [],
        ];
    }

    private static function rotuloHonorarios(array $form): string
    {
        $pct = (float) ($form['pct_sucumbenciais'] ?? 0);

        return ($form['tipo_sucumbenciais'] ?? 'percentual') === 'percentual' && $pct > 0 ? 'Honorários de '.self::numero($pct, 2).'%' : 'Honorários';
    }

    /** A frase do total, por regra: no máximo dois valores citados. */
    private static function frase(array $form, array $memoria, string $especie, array $todas): string
    {
        $mais = array_values(array_filter([
            (int) ($memoria['total_custas_cents'] ?? 0) !== 0 ? 'custas' : null,
            (int) ($memoria['sucumbenciais_cents'] ?? 0) !== 0 ? mb_strtolower(self::rotuloHonorarios($form)) : null,
            (int) ($memoria['multa_cents'] ?? 0) !== 0 && $especie !== 'cumprimento' ? 'multa' : null,
            (int) ($memoria['cumprimento_cents'] ?? 0) !== 0 || ($especie === 'cumprimento' && (int) ($memoria['multa_cents'] ?? 0) !== 0) ? 'o Art. 523' : null,
        ]));
        $mais = $mais === [] ? '' : ', mais '.(count($mais) > 1 ? implode(', ', array_slice($mais, 0, -1)).' e '.end($mais) : $mais[0]);
        $comJuros = (int) ($memoria['juros_total_cents'] ?? 0) !== 0;

        if ($especie === 'cumprimento') {
            $intimacao = $form['respostas_assistente']['respostas']['data_intimacao'] ?? null;

            return 'Condenação corrigida'.($comJuros ? ' e com juros' : '').$mais
                .($intimacao && (int) ($memoria['multa_cents'] ?? 0) !== 0 ? ', com intimação em '.self::data($intimacao) : '').'.';
        }

        $debitos = array_values(array_filter($todas, fn ($l) => $l['tipo'] === 'debito'));
        $creditos = array_values(array_filter($todas, fn ($l) => $l['tipo'] === 'credito'));
        $valores = array_unique(array_column($debitos, 'valor_original_cents'));
        $parcela = $debitos !== [] && collect($debitos)->every(fn ($l) => str_starts_with(mb_strtolower((string) $l['descricao']), 'parcela'));
        $base = match (true) {
            count($debitos) === 1 => 'Débito de '.self::reais((int) $debitos[0]['valor_original_cents']),
            count($debitos) > 1 && count($valores) === 1 => self::extenso(count($debitos)).' '.($parcela ? 'parcelas' : 'débitos').' de '.self::reais((int) reset($valores)),
            count($debitos) > 1 => self::extenso(count($debitos)).' '.($parcela ? 'parcelas' : 'débitos').' que somam '.self::reais((int) array_sum(array_column($debitos, 'valor_original_cents'))),
            default => 'Lançamentos',
        };
        $plural = count($debitos) !== 1;
        $credito = $creditos === [] ? '' : ', menos '.self::reais((int) array_sum(array_column($creditos, 'valor_original_cents'))).' '.(count($creditos) === 1 ? 'pago' : 'pagos');
        $indices = array_values(array_unique(array_filter(array_map(fn ($l) => $l['trechos'][0]['indice'] ?? null, $todas))));
        $corrigido = $plural ? ($parcela ? 'corrigidas' : 'corrigidos') : 'corrigido';
        $corrigido .= count($indices) === 1 ? ' pelo '.self::sigla($indices[0]) : '';

        return $base.$credito.', '.$corrigido.($comJuros ? ' e com juros' : '').$mais.'.';
    }

    private static function extenso(int $n): string
    {
        return [2 => 'Duas', 3 => 'Três', 4 => 'Quatro', 5 => 'Cinco', 6 => 'Seis', 7 => 'Sete', 8 => 'Oito', 9 => 'Nove', 10 => 'Dez'][$n]
            ?? number_format($n, 0, ',', '.');
    }

    /** @return list<array{rotulo: ?string, texto: string}> */
    private static function ressalvas(array $form, array $memoria, array $fases, string $final, int $quantas, bool $completo): array
    {
        $ressalvas = [];
        $contas = $completo && $quantas > self::CONTAS ? 'a conta aberta vai até o '.self::CONTAS.'º' : null;
        if ($quantas > self::LIMITE) {
            $ressalvas[] = ['rotulo' => 'Recortado:', 'texto' => 'a lista mostra '.self::LIMITE.' de '.number_format($quantas, 0, ',', '.').' lançamentos'.($contas ? ', e '.$contas : '').'. O total conta todos.'];
        } elseif ($contas) {
            $ressalvas[] = ['rotulo' => 'Recortado:', 'texto' => $contas.' de '.number_format($quantas, 0, ',', '.').' lançamentos. O total conta todos.'];
        }
        if (! empty($memoria['defasado'])) {
            $mes = filled($form['data_correcao'] ?? null) ? CarbonImmutable::parse($form['data_correcao'])->format('m/Y') : null;
            $ressalvas[] = [
                'rotulo' => 'O '.self::sigla(end($fases)['indice'] ?? null).($mes ? ' de '.$mes : '').' ainda não saiu:',
                'texto' => 'correção até '.($memoria['corrigido_ate'] ?? '-').', juros até '.$final.'.',
            ];
        }
        foreach (array_merge(array_values($memoria['avisos'] ?? []), array_filter([$memoria['erro'] ?? null])) as $aviso) {
            $ressalvas[] = ['rotulo' => null, 'texto' => str_replace([' · ', ' — '], ', ', (string) $aviso)];
        }

        return $ressalvas;
    }

    /** @return array{nota: ?string, itens: list<array{rotulo: string, inciso: ?string, valor: string}>} */
    private static function criterios(array $form, array $memoria, string $especie, array $fases, array $todas, string $final, ?array $bens): array
    {
        $juntar = fn (array $textos) => implode(', Depois ', array_values(array_unique($textos)));
        $indices = array_map(fn ($f) => self::sigla($f['indice']), $fases);
        $fonte = CatalogoIndices::todos()[$fases[0]['indice'] ?? '']['fonte'] ?? null;
        $indice = count(array_unique($indices)) === 1 && $fonte !== null ? $indices[0].', '.self::DE_QUEM[$fonte] : $juntar($indices);
        $juros = $juntar(array_map(fn ($f) => $f['juros'], $fases));
        if ($juros === 'Taxa Legal') {
            $juros = 'Taxa Legal, Selic Menos IPCA';
        }
        $creditos = array_values(array_filter($todas, fn ($l) => $l['tipo'] === 'credito'));
        $pago = (int) array_sum(array_column($creditos, 'valor_original_cents'));
        $descontos = match (count($creditos)) {
            0 => 'Nenhum Pagamento',
            1 => 'Pagamento de '.self::reais($pago),
            default => count($creditos).' Pagamentos, '.self::reais($pago),
        };
        $termos = (count($todas) > self::LISTA_NA_P1 ? 'Cada Lançamento' : ($especie === 'cumprimento' ? 'Na Tabela,' : 'Cada Data Base')).' Até '.$final;
        $capitalizacao = collect($fases)->contains('composto', true) ? 'Juros Compostos' : 'Não Há, Juros Simples';
        $penhora = 'Não Pesquisados';
        if ($bens) {
            $partes = array_filter([
                count($bens['imoveis']) ? count($bens['imoveis']).' '.(count($bens['imoveis']) === 1 ? 'Imóvel' : 'Imóveis') : null,
                count($bens['veiculos']) ? count($bens['veiculos']).' '.(count($bens['veiculos']) === 1 ? 'Veículo' : 'Veículos') : null,
            ]);
            $penhora = ($partes ? implode(' e ', $partes) : 'Certidões Anexadas').', Pág. {bens}';
        }

        if ($especie === 'cumprimento') {
            return ['nota' => 'Os Itens do Art. 524 do CPC', 'itens' => [
                ['rotulo' => 'Índice de Correção', 'inciso' => 'II', 'valor' => $indice],
                ['rotulo' => 'Juros e Taxas', 'inciso' => 'III', 'valor' => $juros],
                ['rotulo' => 'Termos Inicial e Final', 'inciso' => 'IV', 'valor' => $termos],
                ['rotulo' => 'Capitalização', 'inciso' => 'V', 'valor' => $capitalizacao],
                ['rotulo' => 'Descontos', 'inciso' => 'VI', 'valor' => $descontos],
                ['rotulo' => 'Bens à Penhora', 'inciso' => 'VII', 'valor' => $penhora],
            ]];
        }
        $itens = [
            ['rotulo' => 'Índice de Correção', 'inciso' => 'I', 'valor' => $indice],
            ['rotulo' => 'Taxa de Juros', 'inciso' => 'II', 'valor' => $juros],
            ['rotulo' => 'Termos Inicial e Final', 'inciso' => 'III', 'valor' => $termos],
            ['rotulo' => 'Capitalização', 'inciso' => 'IV', 'valor' => $capitalizacao],
            ['rotulo' => 'Descontos', 'inciso' => 'V', 'valor' => $descontos],
        ];
        if ($especie === 'execucao') {
            $itens[] = ['rotulo' => 'Bens à Penhora', 'inciso' => 'Art. 798, II, c', 'valor' => $penhora];

            return ['nota' => 'Os Itens do Art. 798 do CPC', 'itens' => $itens];
        }

        return ['nota' => null, 'itens' => array_map(fn ($i) => ['inciso' => null] + $i, $itens)];
    }

    /**
     * As variantes da P1, da mais cheia para a mais enxuta: sai a soma do quadro do total, depois
     * descem os critérios.
     *
     * Por último, os avisos do motor descem para a continuação; o recorte e o índice atrasado ficam.
     *
     * Se nem assim couber, a tabela das partes desce inteira e a P1 diz onde ela está.
     *
     * @return list<array{comSoma: bool, comCriterios: bool, ressalvasNaP1: int, partesNaP1?: bool}>
     */
    private static function variantes(array $total, array $ressalvas, int $partes): array
    {
        $naP1 = min(3, count($ressalvas));
        $fixas = count(array_filter($ressalvas, fn ($r) => $r['rotulo'] !== null));

        return array_values(array_filter([
            $total['soma'] ? ['comSoma' => true, 'comCriterios' => true, 'ressalvasNaP1' => $naP1] : null,
            ['comSoma' => false, 'comCriterios' => true, 'ressalvasNaP1' => $naP1],
            ['comSoma' => false, 'comCriterios' => false, 'ressalvasNaP1' => $naP1],
            $fixas < $naP1 ? ['comSoma' => false, 'comCriterios' => false, 'ressalvasNaP1' => $fixas] : null,
            $partes >= 3 && $partes <= 6 ? ['comSoma' => false, 'comCriterios' => false, 'ressalvasNaP1' => $fixas, 'partesNaP1' => false] : null,
        ]));
    }

    /**
     * O demonstrativo da P1: a lista (até 8 lançamentos) ou o resumo por tipo.
     *
     * @return array<string, mixed>
     */
    private static function demonstrativo(array $form, array $memoria, string $especie, array $todas, array $linhas, bool $resumo, array $marcos): array
    {
        $totais = self::linhasTotais($form, $memoria, $especie);
        if ($resumo) {
            $grupos = [];
            foreach ($todas as $l) {
                $grupo = match ($l['tipo']) {
                    'credito' => 'credito',
                    'custas', 'despesas' => 'custas',
                    default => 'debito',
                };
                $grupos[$grupo][] = $l;
            }
            $parcela = collect($grupos['debito'] ?? [])->every(fn ($l) => str_starts_with(mb_strtolower((string) $l['descricao']), 'parcela'));
            $nomes = ['debito' => $parcela ? ['Parcela', 'Parcelas'] : ['Débito', 'Débitos'], 'credito' => ['Pagamento', 'Pagamentos'], 'custas' => ['Custas e Despesas', 'Custas e Despesas']];
            $corpo = [];
            foreach (['debito', 'credito', 'custas'] as $grupo) {
                if (empty($grupos[$grupo])) {
                    continue;
                }
                $doGrupo = $grupos[$grupo];
                $datas = array_filter(array_column($doGrupo, 'data'));
                sort($datas);
                $periodo = $datas ? self::mesDe(reset($datas)).(count(array_unique(array_map([self::class, 'mesDe'], $datas))) > 1 ? ' a '.self::mesDe(end($datas)) : '') : null;
                $corpo[] = ['celulas' => [
                    ['t' => count($doGrupo).' '.$nomes[$grupo][count($doGrupo) === 1 ? 0 : 1], 'n' => $periodo, 'abaixo' => true],
                    ...self::valoresLinha(self::somar($doGrupo)),
                ], 'classe' => ''];
            }
            $corpo[] = ['celulas' => [['t' => 'Total Geral'], ...self::valoresLinha(self::somar($todas))], 'classe' => 'forte'];
            $colunas = [['Lançamentos', null, false], ['Original', 0, true], ['Corrigido', 0, true], ['Juros', 0, true], ['Atualizado', 0, true]];

            return self::tabela($colunas, array_merge($corpo, self::encaixar($totais, 5)), 'Resumo por Tipo, Lista Completa na Página {continuacao}');
        }

        if ($especie === 'cumprimento') {
            $corpo = [];
            foreach ($linhas as $l) {
                $sinal = $l['tipo'] === 'credito' ? -1 : 1;
                $corpo[] = ['celulas' => [
                    ['t' => self::descricao($l), 'forte' => true],
                    ['t' => self::reais($sinal * (int) $l['valor_original_cents'], false), 'm' => true],
                    self::dataComMarco($l['data'] ?? null, $marcos),
                    $l['juros_desde'] ? self::dataComMarco($l['juros_desde'], $marcos) : ['t' => 'Sem Juros', 'm' => true],
                    ['t' => self::reais($sinal * (int) $l['subtotal_cents'], false), 'm' => true],
                ], 'classe' => ''];
            }
            $colunas = [['Verba', null, false], ['Valor', 0, true], ['Correção Desde', 150, false], ['Juros Desde', 150, false], ['Atualizado', 0, true]];

            return self::tabela($colunas, array_merge($corpo, self::encaixar($totais, 5)), 'Valores em R$');
        }

        $corpo = [];
        foreach ($linhas as $i => $l) {
            [$titulo, $detalhe] = self::partirDescricao($l, 40);
            $corpo[] = ['celulas' => [
                ['t' => (string) ($i + 1), 'apoio' => true],
                ['t' => $titulo, 'forte' => true],
                ['t' => self::data($l['data'] ?? null), 'm' => true],
                ...self::valoresLinha(self::somar([$l])),
            ], 'classe' => '', 'detalhe' => $detalhe];
        }
        $corpo[] = ['celulas' => [['t' => ''], ['t' => 'Total Geral', 'span' => 2], ...self::valoresLinha(self::somar($linhas))], 'classe' => 'forte'];
        $colunas = [['Nº', 32, false], ['Lançamento', null, false], ['Data Base', 84, false], ['Original', 0, true], ['Corrigido', 0, true], ['Juros', 0, true], ['Atualizado', 0, true]];
        $pagamento = collect($linhas)->contains('tipo', 'credito');

        return self::tabela($colunas, array_merge($corpo, self::encaixar($totais, 7, 1)), 'Valores em R$'.($pagamento ? ', Pagamento com Sinal de Menos' : ''));
    }

    /**
     * Os blocos do demonstrativo completo, um por página, com "A Transportar" no pé e "Transportado"
     * no topo do seguinte. A altura de cada linha é estimada com folga: o bloco tem de caber na página
     * para o número da página de destino ser verdadeiro.
     *
     * @return list<array<string, mixed>>
     */
    private static function blocos(array $form, array $memoria, string $especie, array $todas, array $linhas, array $marcos, array $dados, array $p1): array
    {
        // Alturas medidas no PDF (px): seção 52, cabeçalho da tabela 32, linha 30 + 18 por linha a mais
        // do título + 22 por linha do detalhe, linha de transporte ou de total 36. Sobra uma folga de 24
        // por página: o bloco tem de caber, ou o número da página de destino mente.
        $pagina = self::ALTURA_CONTINUACAO - 24;
        $antes = 0;
        if ($dados['partesNaContinuacao']) {
            $antes += 52 + 32 + 40 * count($dados['caixa']['partes']);
        }
        if (! $p1['comCriterios']) {
            $antes += 52 + 2 * 62;
        }
        if (count($dados['ressalvas']) > $p1['ressalvasNaP1']) {
            $antes += 52 + 48 * (count($dados['ressalvas']) - $p1['ressalvasNaP1']);
        }
        if ($dados['linhaIndices']) {
            $ocultos = count(array_filter(array_merge($dados['linhaIndices']['correcao'], $dados['linhaIndices']['juros']), fn ($f) => ! $f['cabe']));
            $antes += 52 + 64 + 24 + 16 * $ocultos + 24;
        }
        // Páginas inteiras ocupadas antes da lista, e o que sobra na última delas.
        $saltadas = intdiv($antes, $pagina);
        $sobra = $pagina - $antes % $pagina - 52 - 32 - 36;
        $novaPagina = $sobra < 160;
        $colunas = [['Nº', 32, false], ['Lançamento', null, false], ['Data', 84, false], ['Original', 0, true], ['Corrigido', 0, true], ['Juros', 0, true], ['Atualizado', 0, true]];
        $valores = [];
        foreach (array_merge($linhas, [self::somar($todas)]) as $l) {
            foreach (self::valoresLinha(isset($l['soma']) ? $l : self::somar([$l])) as $j => $celula) {
                $valores[$j][] = $celula['t'];
            }
        }
        // O Total Devido mora na coluna Atualizado e pode ser o maior valor da tabela.
        $valores[3][] = self::reais((int) ($memoria['total_devido_cents'] ?? 0), false);
        $numeros = array_sum(array_map(fn ($v) => self::largura($v), $valores));
        // Coluna de texto estreita demais: a data desce para a linha de detalhe.
        $comData = 682 - 32 - 84 - $numeros >= 110;
        if (! $comData) {
            unset($colunas[2]);
            $colunas = array_values($colunas);
        }
        $texto = 682 - 32 - ($comData ? 84 : 0) - $numeros;
        // Archivo 13 px, peso 700: 7 px por letra no título; o detalhe (12 px) ocupa a largura toda menos o Nº.
        $porLinha = max(8, (int) floor(($texto - 16) / 7));
        $porLinhaDetalhe = (int) floor((682 - 32 - 16) / 6.4);

        $blocos = [];
        $atual = [];
        $altura = 0;
        $limite = $novaPagina ? $pagina - 52 - 32 - 36 : $sobra;
        $acumulado = [];
        foreach ($linhas as $i => $l) {
            [$titulo, $detalhe] = self::partirDescricao($l, $porLinha * 2);
            if (! $comData) {
                $detalhe = trim(self::data($l['data'] ?? null).($detalhe ? ', '.$detalhe : ''));
            }
            $h = 30 + 18 * (self::linhasDe($titulo, $porLinha) - 1) + ($detalhe ? 22 * self::linhasDe($detalhe, $porLinhaDetalhe) : 0);
            if ($atual !== [] && $altura + $h > $limite) {
                $blocos[] = $atual;
                $atual = [];
                $altura = 0;
                // Página seguinte: cabeçalho, "Transportado" no topo e "A Transportar" no pé.
                $limite = $pagina - 32 - 36 - 36;
            }
            $atual[] = ['celulas' => [
                ['t' => (string) ($i + 1), 'apoio' => true],
                ['t' => $titulo, 'forte' => true],
                ...($comData ? [['t' => self::data($l['data'] ?? null), 'm' => true]] : []),
                ...self::valoresLinha(self::somar([$l])),
            ], 'classe' => '', 'detalhe' => $detalhe, 'linha' => $l];
            $altura += $h;
        }
        $totais = self::linhasTotais($form, $memoria, $especie);
        // O total nunca fica sozinho: se não couber com o último bloco, as últimas linhas descem junto.
        $final = 36 * (count($totais) + 1) - 36;
        if ($atual !== [] && $altura + $final > $limite && count($atual) > 2) {
            $blocos[] = array_slice($atual, 0, -2);
            $atual = array_slice($atual, -2);
        }
        $blocos[] = $atual;

        $vagas = count($colunas) - 1;
        $saida = [];
        foreach ($blocos as $b => $bloco) {
            $corpo = [];
            if ($b > 0) {
                $corpo[] = ['celulas' => [['t' => 'Transportado', 'n' => 'da Pág. {pagina-1}', 'span' => $vagas - 3], ...self::valoresLinha(self::somar($acumulado))], 'classe' => 'transporte'];
            }
            foreach ($bloco as $linha) {
                $acumulado[] = $linha['linha'];
                unset($linha['linha']);
                $corpo[] = $linha;
            }
            if ($b < count($blocos) - 1) {
                $corpo[] = ['celulas' => [['t' => 'A Transportar', 'n' => 'para a Pág. {pagina+1}', 'span' => $vagas - 3], ...self::valoresLinha(self::somar($acumulado))], 'classe' => 'transporte'];
            } else {
                $corpo[] = ['celulas' => [['t' => ''], ['t' => 'Total Geral', 'span' => $vagas - 4], ...self::valoresLinha(self::somar($todas))], 'classe' => 'forte'];
                $corpo = array_merge($corpo, self::encaixar($totais, count($colunas), 1));
            }
            $tabela = self::tabela($colunas, $corpo, null);
            $tabela['primeiro'] = $b === 0;
            $tabela['pagina'] = $b + $saltadas + ($novaPagina ? 1 : 0);
            $tabela['novaPagina'] = $b > 0 || $novaPagina;
            $tabela['de'] = $bloco === [] ? 0 : (int) $bloco[0]['celulas'][0]['t'];
            $tabela['ate'] = $bloco === [] ? 0 : (int) end($bloco)['celulas'][0]['t'];
            $saida[] = $tabela;
        }
        // A mesma largura de coluna em todas as páginas da lista: a maior de cada uma, e o texto fica com o resto.
        $fixas = [];
        foreach (array_keys($colunas) as $j) {
            $fixas[$j] = $colunas[$j][1] === null ? 0 : max(array_map(fn ($t) => $t['colunas'][$j]['largura'], $saida));
        }
        $textoNa = array_search(0, $fixas, true);
        $fixas[$textoNa] = 682 - array_sum($fixas);
        foreach ($saida as $b => $tabela) {
            foreach ($fixas as $j => $largura) {
                $saida[$b]['colunas'][$j]['largura'] = $largura;
            }
        }

        return $saida;
    }

    /**
     * As linhas abaixo do Total Geral: multa, honorários, Art. 523 e o Total Devido.
     *
     * @return list<array{rotulo: string, nota: ?string, valor: string, classe: string}>
     */
    private static function linhasTotais(array $form, array $memoria, string $especie): array
    {
        $linhas = [];
        $multa = (int) ($memoria['multa_cents'] ?? 0);
        $sucumbencia = (int) ($memoria['sucumbenciais_cents'] ?? 0);
        $art523 = (int) ($memoria['cumprimento_cents'] ?? 0);
        $pct = fn (string $chave) => self::numero((float) ($form[$chave] ?? 0), 2).'%';
        if ($especie === 'cumprimento') {
            if ($sucumbencia) {
                $linhas[] = ['rotulo' => 'Honorários da Sentença', 'nota' => ($form['tipo_sucumbenciais'] ?? 'percentual') === 'percentual' ? $pct('pct_sucumbenciais').' da Condenação' : null, 'valor' => $sucumbencia, 'classe' => ''];
            }
            if ($multa || $art523) {
                $custasNaBase = ! empty($form['custas_na_base_523']);
                $linhas[] = ['rotulo' => 'Débito', 'nota' => 'Base do Art. 523'.($custasNaBase ? ', com as Custas' : ''), 'valor' => (int) $memoria['principal_atualizado_cents'] + ($custasNaBase ? (int) $memoria['total_custas_cents'] : 0), 'classe' => 'base'];
                $linhas[] = ['rotulo' => 'Multa, Art. 523, §1º', 'nota' => $pct('multa_pct').' do Débito', 'valor' => $multa, 'classe' => ''];
                $linhas[] = ['rotulo' => 'Honorários, Art. 523, §1º', 'nota' => $pct('pct_cumprimento').' do Débito', 'valor' => $art523, 'classe' => ''];
            }
        } else {
            if ($multa) {
                $linhas[] = ['rotulo' => 'Multa', 'nota' => (float) ($form['multa_pct'] ?? 0) > 0 ? $pct('multa_pct') : null, 'valor' => $multa, 'classe' => ''];
            }
            if ($sucumbencia) {
                $linhas[] = ['rotulo' => self::rotuloHonorarios($form), 'nota' => null, 'valor' => $sucumbencia, 'classe' => ''];
            }
            if ($art523) {
                $linhas[] = ['rotulo' => 'Honorários, Art. 523, §1º', 'nota' => $pct('pct_cumprimento'), 'valor' => $art523, 'classe' => ''];
            }
        }
        if ((int) ($memoria['contratados_cents'] ?? 0) !== 0) {
            $linhas[] = ['rotulo' => 'Honorários Contratados', 'nota' => 'A Cargo do Cliente, Fora do Total', 'valor' => (int) $memoria['contratados_cents'], 'classe' => 'fora'];
        }
        $linhas[] = ['rotulo' => 'Total Devido', 'nota' => null, 'valor' => (int) ($memoria['total_devido_cents'] ?? $memoria['total_geral_cents'] ?? 0), 'classe' => 'total'];

        return $linhas;
    }

    /** As linhas de total no formato da tabela: rótulo até a penúltima coluna, valor na última. */
    private static function encaixar(array $totais, int $colunas, int $pular = 0): array
    {
        return array_map(fn ($t) => ['celulas' => array_merge(
            $pular ? [['t' => '']] : [],
            [['t' => $t['rotulo'], 'n' => $t['nota'], 'span' => $colunas - 1 - $pular], ['t' => self::reais($t['valor'], false), 'm' => true]],
        ), 'classe' => $t['classe']], $totais);
    }

    /**
     * Colunas medidas: número pelo maior valor (mono 12 px + 16 de respiro), o texto fica com o resto.
     *
     * @param  list<array{string, ?int, bool}>  $colunas  rótulo, largura (null = texto, 0 = medir) e à direita
     */
    private static function tabela(array $colunas, array $linhas, ?string $nota): array
    {
        $larguras = [];
        foreach ($colunas as $j => [, $largura]) {
            if ($largura === 0) {
                $textos = [$colunas[$j][0]];
                foreach ($linhas as $linha) {
                    $k = 0;
                    foreach ($linha['celulas'] as $celula) {
                        if ($k === $j && ($celula['span'] ?? 1) === 1) {
                            $textos[] = $celula['t'];
                        }
                        $k += $celula['span'] ?? 1;
                    }
                }
                $largura = self::largura($textos);
            }
            $larguras[$j] = $largura;
        }
        $livre = 682 - array_sum(array_filter($larguras));
        $textos = count(array_filter($larguras, fn ($l) => $l === null));
        foreach ($larguras as $j => $largura) {
            $larguras[$j] = $largura ?? (int) floor($livre / max(1, $textos));
        }

        return ['nota' => $nota, 'colunas' => array_map(fn ($c, $l) => ['rotulo' => $c[0], 'largura' => $l, 'direita' => $c[2]], $colunas, $larguras), 'linhas' => $linhas];
    }

    /** @return list<array{t: string, m: bool}> */
    private static function valoresLinha(array $soma): array
    {
        return array_map(fn ($c) => ['t' => self::reais($c, false), 'm' => true], [$soma['original'], $soma['corrigido'], $soma['juros'], $soma['atualizado']]);
    }

    /** @return array{soma: true, original: int, corrigido: int, juros: int, atualizado: int} */
    private static function somar(array $linhas): array
    {
        $soma = ['soma' => true, 'original' => 0, 'corrigido' => 0, 'juros' => 0, 'atualizado' => 0];
        foreach ($linhas as $l) {
            $sinal = $l['tipo'] === 'credito' ? -1 : 1;
            $soma['original'] += $sinal * (int) $l['valor_original_cents'];
            $soma['corrigido'] += $sinal * (int) $l['valor_corrigido_cents'];
            $soma['juros'] += $sinal * (int) $l['juros_cents'];
            $soma['atualizado'] += $sinal * (int) $l['subtotal_cents'];
        }

        return $soma;
    }

    private static function descricao(array $linha): string
    {
        $texto = trim(str_replace([' · ', ' — ', '—'], [', ', ', ', ','], (string) ($linha['descricao'] ?? '')));

        // Título de linha da tabela: Title Case, como todo rótulo do PDF.
        return $texto === '' ? self::TIPOS[$linha['tipo']] ?? 'Lançamento' : self::titulo(TextoComprovante::nome($texto));
    }

    /**
     * Descrição longa vira linha de detalhe: o título fica com o trecho antes da primeira vírgula,
     * ou com o tipo do lançamento.
     *
     * @return array{string, ?string}
     */
    private static function partirDescricao(array $linha, int $maximo): array
    {
        $texto = self::descricao($linha);
        if (mb_strlen($texto) <= $maximo) {
            return [$texto, null];
        }
        $partes = explode(', ', $texto, 2);
        if (count($partes) === 2 && mb_strlen($partes[0]) >= 3 && mb_strlen($partes[0]) <= $maximo) {
            return [$partes[0], self::titulo($partes[1])];
        }

        return [self::TIPOS[$linha['tipo']] ?? 'Lançamento', $texto];
    }

    /**
     * O andamento de cada data usada na conta, quando o processo vinculado traz um no mesmo dia.
     *
     * @return array<string, string> 'Y-m-d' => rótulo
     */
    private static function marcos(?Processo $processo, array $linhas, array $form): array
    {
        $datas = array_values(array_unique(array_filter(array_merge(
            array_column($linhas, 'data'),
            array_column($linhas, 'juros_desde'),
            [$form['respostas_assistente']['respostas']['data_intimacao'] ?? null],
        ))));
        if ($processo === null || $datas === []) {
            return [];
        }
        $marcos = [];
        foreach ($processo->movimentacoes()->reorder('data')->whereIn('data', array_slice($datas, 0, 200))->get(['data', 'texto', 'rotulo']) as $mov) {
            $dia = $mov->data->toDateString();
            foreach (self::MARCOS as $rotulo => $padrao) {
                if (! isset($marcos[$dia]) && preg_match($padrao, $mov->rotulo.' '.$mov->texto)) {
                    $marcos[$dia] = $rotulo;
                }
            }
        }

        return $marcos;
    }

    /** Quantas linhas um texto ocupa, quebrando na palavra, com até $largura letras por linha. */
    private static function linhasDe(string $texto, int $largura): int
    {
        return max(1, substr_count(wordwrap($texto, max(1, $largura), "\n", true), "\n") + 1);
    }

    /** @return array{t: string, m: bool, n: ?string} */
    private static function dataComMarco(?string $data, array $marcos): array
    {
        return ['t' => self::data($data), 'm' => true, 'n' => $marcos[$data] ?? null];
    }

    /**
     * A linha das datas do processo (cumprimento, modelo completo): o que cada data começa.
     *
     * @return list<array{data: string, rotulo: string, andamento: bool, comeca: list<string>}>
     */
    private static function datas(array $linhas, array $marcos, array $form): array
    {
        $datas = [];
        foreach ($linhas as $l) {
            $nome = self::descricao($l);
            $moral = preg_match('/moral/iu', $nome) === 1;
            if ($l['data'] ?? null) {
                $datas[$l['data']][] = 'Correção '.self::de($nome).($moral ? ', Súmula 362' : '');
            }
            if ($l['juros_desde'] ?? null) {
                $antes = ($l['data'] ?? null) && $l['juros_desde'] < $l['data'];
                $datas[$l['juros_desde']][] = 'Juros '.self::de($nome).($antes ? ', Súmula 54' : '');
            }
        }
        $intimacao = $form['respostas_assistente']['respostas']['data_intimacao'] ?? null;
        if ($intimacao && ! empty($form['respostas_assistente']['respostas']['intimado_523'])) {
            $datas[$intimacao][] = 'Prazo de 15 Dias do Art. 523';
        }
        if (count($datas) > 12) {
            return [];
        }
        ksort($datas);
        $saida = [];
        foreach ($datas as $dia => $comeca) {
            $saida[] = [
                'data' => self::data($dia),
                'rotulo' => $marcos[$dia] ?? ($dia === $intimacao ? 'Intimação, Art. 523' : 'Informada'),
                'andamento' => isset($marcos[$dia]),
                'comeca' => array_values(array_unique($comeca)),
            ];
        }

        return $saida;
    }

    private static function de(string $nome): string
    {
        return (preg_match('/^(custas|despesas)/iu', $nome) ? 'das ' : 'do ').$nome;
    }

    /**
     * Cada lançamento como uma conta que o perito refaz.
     *
     * @return list<array<string, mixed>>
     */
    private static function contas(array $linhas, array $form, array $fases, string $especie): array
    {
        $final = self::data($form['data_correcao'] ?? null);
        $regraJuros = implode(', Depois ', array_values(array_unique(array_map(fn ($f) => $f['juros'], $fases))));
        $contas = [];
        foreach ($linhas as $i => $l) {
            $credito = $l['tipo'] === 'credito';
            $sinal = $credito ? -1 : 1;
            $original = (int) $l['valor_original_cents'];
            $corrigido = (int) $l['valor_corrigido_cents'];
            $juros = (int) $l['juros_cents'];
            $trechos = $l['trechos'] ?? [];
            $fator = $trechos ? array_product(array_column($trechos, 'fator')) : ($original ? $corrigido / $original : 1.0);
            $cabecalho = $especie === 'cumprimento'
                ? 'Correção Desde '.self::data($l['data'] ?? null).($l['juros_desde'] ? ', Juros Desde '.self::data($l['juros_desde']) : '')
                : 'Data Base '.self::data($l['data'] ?? null).($credito ? ', Abate do Total' : '');
            $contas[] = [
                'n' => $i + 1,
                'nome' => self::descricao($l),
                'cabecalho' => $cabecalho,
                'atualizado' => self::reais($sinal * (int) $l['subtotal_cents']),
                'correcao' => $trechos || $corrigido !== $original ? [
                    'conta' => self::reais($original).' × '.self::numero($fator, 8),
                    'como' => $trechos ? 'Fator = '.implode(' × ', array_map(fn ($t) => self::sigla($t['indice']).' '.self::mesAno($t['mes_ate']).' ('.self::indice((float) $t['indice_ate']).') ÷ '
                        .self::sigla($t['indice']).' '.self::mesAno($t['mes_de']).' ('.self::indice((float) $t['indice_de']).')', $trechos)) : null,
                    'valor' => self::reais($sinal * $corrigido),
                ] : ['conta' => 'Sem Correção no Período', 'como' => null, 'valor' => self::reais($sinal * $corrigido)],
                'juros' => $juros !== 0 ? [
                    'conta' => self::reais($corrigido).' × '.self::numero($corrigido ? 100 * $juros / $corrigido : 0, 4).'%',
                    'como' => $regraJuros.' de '.self::data($l['juros_desde'] ?? $l['data'] ?? null).' a '.$final,
                    'valor' => self::reais($sinal * $juros),
                ] : [
                    'conta' => in_array($l['tipo'], ['custas', 'despesas'], true) ? 'Custas Não Levam Juros de Mora' : 'Sem Juros de Mora',
                    'como' => null,
                    'valor' => self::reais(0),
                ],
            ];
        }

        return $contas;
    }

    /** @return array<string, string> */
    private static function regras(array $todas): array
    {
        return array_filter([
            'Fator' => '= Índice do Mês Final ÷ Índice do Mês Anterior à Data Base',
            'Corrigido' => '= Valor Original × Fator',
            'Juros' => '= Corrigido × Taxa de Juros Somada Mês a Mês, Desde o Início dos Juros',
            'Atualizado' => '= Corrigido + Juros',
            'Pagamento' => collect($todas)->contains('tipo', 'credito') ? '= Atualizado Até a Mesma Data Final, e Abatido do Total' : null,
        ]);
    }

    /** @return list<array{titulo: string, detalhe: string}> */
    private static function fontesIndices(array $todas, array $memoria): array
    {
        $citados = CatalogoIndices::citadosEm(array_merge(array_column($todas, 'indice_label'), [$memoria['regime_label'] ?? null, $memoria['base_legal'] ?? null]));
        $todos = CatalogoIndices::todos();

        return array_map(fn ($slug) => [
            'titulo' => $todos[$slug]['sigla'].', '.self::DE_QUEM[$todos[$slug]['fonte']],
            'detalhe' => $todos[$slug]['nome'].'. Série: '.$todos[$slug]['obtido'].'.',
        ], $citados);
    }

    /**
     * Qual regra vale em cada período, quando houve mais de uma ou o último índice ainda não saiu.
     *
     * @return array<string, mixed>|null
     */
    private static function linhaIndices(array $fases, array $todas, array $form, array $memoria): ?array
    {
        $datas = array_filter(array_merge(array_column($todas, 'data'), array_column($todas, 'juros_desde')));
        if ($datas === [] || blank($form['data_correcao'] ?? null)) {
            return null;
        }
        $inicio = CarbonImmutable::parse(min($datas))->startOfMonth();
        $fim = CarbonImmutable::parse($form['data_correcao']);
        $meses = max(1, (int) $inicio->diffInMonths($fim->startOfMonth()) + 1);
        $validas = [];
        foreach ($fases as $fase) {
            $de = $fase['inicio'] ? CarbonImmutable::parse($fase['inicio']) : $inicio;
            if ($de->lessThanOrEqualTo($fim)) {
                $validas[] = ['de' => $de->max($inicio)] + $fase;
            }
        }
        $defasado = ! empty($memoria['defasado']) && filled($memoria['corrigido_ate'] ?? null);
        if ($validas === [] || (count($validas) === 1 && ! $defasado)) {
            return null;
        }
        $x = fn (CarbonImmutable $d) => (int) round(560 * ((int) $inicio->diffInMonths($d->startOfMonth()) + ($d->day - 1) / 31) / $meses);
        $faixas = function (string $campo, ?CarbonImmutable $ultimo) use ($validas, $fim, $x) {
            $faixas = [];
            foreach ($validas as $k => $fase) {
                $texto = $campo === 'indice' ? self::sigla($fase['indice']) : $fase['juros'];
                $ate = isset($validas[$k + 1]) ? $validas[$k + 1]['de']->subDay() : ($ultimo ?? $fim);
                if ($faixas && end($faixas)['texto'] === $texto) {
                    $faixas[count($faixas) - 1]['ate'] = $ate;

                    continue;
                }
                $faixas[] = ['texto' => $texto, 'de' => $fase['de'], 'ate' => $ate];
            }
            $ultima = count($faixas) - 1;

            return array_map(function ($f, $i) use ($x, $ultima, $campo) {
                $periodo = $campo === 'indice' || $i < $ultima ? $f['de']->format('m/Y').' a '.$f['ate']->format('m/Y') : $f['de']->format('m/Y').' a '.$f['ate']->format('d/m/Y');
                $rotulo = $i === $ultima && $i > 0 ? $f['texto'].', Até '.($campo === 'indice' ? $f['ate']->format('m/Y') : $f['ate']->format('d/m/Y')) : $f['texto'].', de '.$periodo;
                $esquerda = $x($f['de']);

                return ['rotulo' => $rotulo, 'esquerda' => $esquerda, 'largura' => max(4, $x($f['ate']->addDay()) - $esquerda - 2), 'escura' => $i === 0, 'cabe' => mb_strlen($rotulo) * 6.6 + 16 <= max(4, $x($f['ate']->addDay()) - $esquerda - 2)];
            }, $faixas, array_keys($faixas));
        };
        $ultimoIndice = $defasado ? CarbonImmutable::createFromFormat('m/Y', $memoria['corrigido_ate'])->endOfMonth()->min($fim) : null;
        $anos = [];
        for ($ano = $inicio->year + 1; $ano <= $fim->year; $ano++) {
            $anos[] = ['ano' => $ano, 'esquerda' => $x(CarbonImmutable::create($ano, 1, 1))];
        }
        $passo = (int) ceil(count($anos) / 12);
        $mudancas = array_values(array_filter(array_map(fn ($f) => $f['inicio'] ? 'Mudança de regra em '.self::data($f['inicio']) : null, array_slice($validas, 1))));

        return [
            'correcao' => $faixas('indice', $ultimoIndice),
            'juros' => $faixas('juros', null),
            'hachura' => $ultimoIndice ? [
                'esquerda' => $x($ultimoIndice->addDay()),
                'largura' => $hachura = max(8, 560 - $x($ultimoIndice->addDay())),
                'svg' => self::hachura($hachura, 24),
                'amostra' => self::hachura(16, 12),
            ] : null,
            'anos' => array_values(array_filter($anos, fn ($a, $k) => $k % max(1, $passo) === 0, ARRAY_FILTER_USE_BOTH)),
            'legenda' => implode('. ', $mudancas),
        ];
    }

    /** O mês sem índice publicado: listras âmbar, a única cor fora do preto e cinza. */
    private static function hachura(int $largura, int $altura): string
    {
        $linhas = '';
        for ($x = -$altura; $x < $largura; $x += 6) {
            [$x1, $y1, $x2, $y2] = [$x, $altura, $x + $altura, 0];
            if ($x1 < 0) {
                [$x1, $y1] = [0, $altura + $x1];
            }
            if ($x2 > $largura) {
                [$x2, $y2] = [$largura, $x2 - $largura];
            }
            $linhas .= $x1 < $x2 ? "<line x1=\"{$x1}\" y1=\"{$y1}\" x2=\"{$x2}\" y2=\"{$y2}\" stroke=\"#efd08f\" stroke-width=\"2\"/>" : '';
        }

        return 'data:image/svg+xml;base64,'.base64_encode("<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$largura}\" height=\"{$altura}\">"
            ."<rect x=\"0\" y=\"0\" width=\"{$largura}\" height=\"{$altura}\" fill=\"#fff3d6\"/>{$linhas}</svg>");
    }

    /**
     * Os pontos da linha das datas, no tamanho em que são desenhados (o SVG do dompdf não escala pelo viewBox).
     *
     * @return array<string, list<string>> cheio/vazado => [com linha, sem linha, legenda]
     */
    private static function pontos(): array
    {
        $svg = fn (bool $cheio, int $largura, bool $linha) => 'data:image/svg+xml;base64,'.base64_encode(
            "<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"{$largura}\" height=\"14\">"
            .($linha ? "<line x1=\"12\" y1=\"7\" x2=\"{$largura}\" y2=\"7\" stroke=\"#dce2ea\" stroke-width=\"2\"/>" : '')
            .'<circle cx="7" cy="7" r="5" fill="'.($cheio ? '#0e1a2b' : '#ffffff').'" stroke="#0e1a2b" stroke-width="2"/></svg>');

        return [
            'cheio' => [$svg(true, 113, true), $svg(true, 113, false), $svg(true, 14, false)],
            'vazado' => [$svg(false, 113, true), $svg(false, 113, false), $svg(false, 14, false)],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function tabelasBens(array $bens): array
    {
        $pagina = array_column($bens['certidoes'], 'deslocamento', 'chave');
        $colunas = fn (string $primeira) => [[$primeira, null, false], ['Onde', 190, false], ['Situação', 120, false], ['Certidão', 104, true]];
        $tabelas = [];
        if ($bens['imoveis']) {
            $tabelas[] = ['titulo' => 'Imóveis em Nome do Executado', 'rodape' => null] + self::tabela($colunas('Bem'), array_map(fn ($i) => ['celulas' => [
                ['t' => $i['titulo'], 'forte' => true, 'n' => $i['detalhe'] ?: null, 'abaixo' => true],
                ['t' => $i['onde'] ?: '-'],
                ['t' => $i['situacao'] ?: '-'],
                isset($pagina[$i['chave']]) ? ['t' => 'Pág. {anexo:'.$pagina[$i['chave']].'}', 'm' => true] : ['t' => 'Sem Certidão', 'apoio' => true],
            ]], $bens['imoveis']), null);
        }
        if ($bens['veiculos']) {
            $tabelas[] = ['titulo' => 'Veículos em Nome do Executado', 'rodape' => 'Os veículos vêm de base comercial, sem certidão: confirmar e restringir pelo Renajud.']
                + self::tabela($colunas('Veículo'), array_map(fn ($v) => ['celulas' => [
                    ['t' => $v['placa'] ?: '-', 'm' => true, 'n' => $v['detalhe'] ?: null, 'abaixo' => true],
                    ['t' => 'Base Comercial'],
                    ['t' => $v['situacao'] ?: '-'],
                    ['t' => 'Sem Certidão', 'apoio' => true],
                ]], $bens['veiculos']), null);
        }
        if ($bens['certidoes']) {
            $tabelas[] = ['titulo' => 'Certidões Anexadas, a Partir da Página {anexo:0}', 'rodape' => null]
                + self::tabela([['Nº', 32, false], ['Certidão', null, false], ['Páginas', 96, false], ['SHA-256, Início', 152, false]], array_map(fn ($c, $k) => ['celulas' => [
                    ['t' => (string) ($k + 1), 'apoio' => true],
                    ['t' => $c['rotulo'], 'forte' => true, 'n' => $c['detalhe'], 'abaixo' => true],
                    ['t' => '{anexo:'.$c['deslocamento'].'-'.($c['deslocamento'] + $c['paginas'] - 1).'}', 'm' => true],
                    ['t' => $c['sha'], 'm' => true],
                ]], $bens['certidoes'], array_keys($bens['certidoes'])), null);
        }

        return $tabelas;
    }

    /** @return list<array<string, mixed>> */
    private static function contasCusto(array $linhas, int $duracao, int $diasUteis, float $semanas): array
    {
        $contas = [];
        foreach ($linhas as $l) {
            $um = (float) $l['quantidade'] === 1.0;
            $pessoas = self::numero((float) $l['quantidade'], 2).($um ? ' Pessoa' : ' Pessoas');
            $meses = (int) $l['meses_efetivos'];
            $mesesTexto = $meses.' '.($meses === 1 ? 'Mês' : 'Meses');
            $unitario = self::reais((int) $l['valor_unit_cents']);
            $horas = self::numero((float) $l['horas'], 2).' h';
            $totalHoras = ' = '.self::numero((float) $l['horas_totais'], 2).' h × '.$unitario;
            $conta = match (true) {
                $l['tipo'] === 'hora' && $l['frequencia'] === 'total' => $um ? $horas.' no Total × '.$unitario : $pessoas.' × '.$horas.' no Total'.$totalHoras,
                $l['tipo'] === 'hora' && $l['frequencia'] === 'dia' => $pessoas.' × '.$horas.' por Dia Útil × '.$diasUteis.' Dias Úteis × '.$mesesTexto.$totalHoras,
                $l['tipo'] === 'hora' && $l['frequencia'] === 'semana' => $pessoas.' × '.$horas.' por Semana × '.self::numero($semanas, 2).' Semanas × '.$mesesTexto.$totalHoras,
                $l['tipo'] === 'hora' => $pessoas.' × '.$horas.' por Mês × '.$mesesTexto.$totalHoras,
                $l['tipo'] === 'recorrente' => ($um ? '' : self::numero((float) $l['quantidade'], 2).' × ').$unitario.' por Mês × '.$mesesTexto,
                default => self::numero((float) $l['quantidade'], 2).' × '.$unitario,
            };
            if ($l['tipo'] === 'avulso' || $l['frequencia'] === 'total') {
                $conta .= $l['mes_inicio'] > 1 ? ', no Mês '.$l['mes_inicio'] : '';
            } elseif ($l['mes_inicio'] > 1 || $meses < $duracao) {
                $conta .= ', do Mês '.$l['mes_inicio'].' ao '.($l['mes_inicio'] + $meses - 1);
            }
            if ((float) $l['alocacao_pct'] < 100) {
                $conta .= ' × '.self::numero((float) $l['alocacao_pct'], 2).'% Deste Processo';
            }
            $contas[] = [
                'nome' => self::titulo($l['descricao'] !== '' ? TextoComprovante::nome($l['descricao']) : $l['categoria_label']),
                'categoria' => self::titulo($l['categoria_label']),
                'conta' => $conta,
                'volta' => $l['reembolsavel'] ? 'Sim' : '',
                'valor' => self::reais((int) $l['total_cents'], false),
            ];
        }

        return $contas;
    }

    /**
     * Colunas do fluxo: por mês até 24 meses, por trimestre até 60, por ano acima. Os dois maiores
     * picos levam o valor e a maior despesa avulsa do período.
     *
     * @return array<string, mixed>|null
     */
    private static function grafico(array $memoria): ?array
    {
        $fluxo = array_values($memoria['fluxo_mensal'] ?? []);
        $n = count($fluxo);
        if ($n === 0 || (int) ($memoria['total_cents'] ?? 0) === 0) {
            return null;
        }
        $passo = $n > 60 ? 12 : ($n > 24 ? 3 : 1);
        $periodos = [];
        foreach (array_chunk($fluxo, $passo) as $k => $grupo) {
            $periodos[] = ['k' => $k, 'de' => $grupo[0]['mes'], 'ate' => end($grupo)['mes'], 'valor' => (int) array_sum(array_column($grupo, 'total_cents'))];
        }
        $maximo = max(1, max(array_column($periodos, 'valor')));
        $valores = array_column($periodos, 'valor');
        sort($valores);
        $mediana = $valores[intdiv(count($valores), 2)];
        $ordem = $periodos;
        usort($ordem, fn ($a, $b) => $b['valor'] <=> $a['valor']);
        $picos = array_column(array_filter(array_slice($ordem, 0, 2), fn ($p) => count($periodos) > 3 && $p['valor'] > $mediana * 1.3), 'k');
        $largura = 682 / count($periodos);
        $avulsas = array_filter($memoria['linhas'] ?? [], fn ($l) => $l['tipo'] === 'avulso' || $l['frequencia'] === 'total');
        $unidade = [1 => ['Mês', 'Meses'], 3 => ['Trimestre', 'Trimestres'], 12 => ['Ano', 'Anos']][$passo];

        $colunas = array_map(function ($p) use ($maximo, $largura, $picos, $avulsas, $passo) {
            $altura = $p['valor'] > 0 ? max(2, (int) round(96 * $p['valor'] / $maximo)) : 0;
            $pico = in_array($p['k'], $picos, true);
            $destaque = null;
            if ($pico) {
                $doPeriodo = array_filter($avulsas, fn ($l) => $l['mes_inicio'] >= $p['de'] && $l['mes_inicio'] <= $p['ate']);
                usort($doPeriodo, fn ($a, $b) => $b['total_cents'] <=> $a['total_cents']);
                $destaque = $doPeriodo ? self::titulo(TextoComprovante::nome((string) $doPeriodo[0]['descricao'])) : null;
            }

            return [
                'esquerda' => (int) round($p['k'] * $largura + $largura * 0.15),
                'largura' => max(3, (int) floor($largura * 0.7)),
                'altura' => $altura,
                'pico' => $pico ? ['valor' => self::reais($p['valor']), 'destaque' => $destaque] : null,
                'eixo' => match ($passo) {
                    1 => (string) $p['de'],
                    3 => $p['k'] % 4 === 0 ? 'Ano '.(intdiv($p['k'], 4) + 1) : '',
                    default => (string) ($p['k'] + 1),
                },
            ];
        }, $periodos);
        if ($passo === 12 && count($colunas) > 15) {
            $salto = (int) ceil(count($colunas) / 15);
            foreach ($colunas as $k => &$coluna) {
                $coluna['eixo'] = $k % $salto === 0 ? $coluna['eixo'] : '';
            }
            unset($coluna);
        }
        $outros = array_column(array_filter($periodos, fn ($p) => ! in_array($p['k'], $picos, true)), 'valor');
        $faixa = $outros === [] ? null : (min($outros) === max($outros) ? self::reais(min($outros)) : 'de '.self::reais(min($outros)).' a '.self::reais(max($outros)));

        return [
            'colunas' => $colunas,
            'nota' => [1 => 'Custo de Cada Mês', 3 => 'Por Trimestre: Acima de 24 Meses, uma Barra por Mês Fica Fina Demais', 12 => 'Por Ano: Acima de 60 Meses'][$passo],
            'eixo' => $unidade[0].' do Processo',
            'faixa' => $faixa && $picos ? 'Nos Outros '.$unidade[1].', '.$faixa : null,
        ];
    }

    private static function reais(int $centavos, bool $simbolo = true): string
    {
        return ($centavos < 0 ? '− ' : '').($simbolo ? 'R$ ' : '').number_format(abs($centavos) / 100, 2, ',', '.');
    }

    private static function numero(float $valor, int $casas): string
    {
        $texto = number_format($valor, $casas, ',', '.');

        return str_contains($texto, ',') ? rtrim(rtrim($texto, '0'), ',') : $texto;
    }

    /** Número-índice com as casas que a série tem: o perito refaz a conta com o número impresso. */
    private static function indice(float $valor): string
    {
        $texto = self::numero($valor, 6);
        $casas = str_contains($texto, ',') ? strlen(substr($texto, strpos($texto, ',') + 1)) : 0;

        return $casas >= 2 ? $texto : number_format($valor, 2, ',', '.');
    }

    private static function data(?string $iso): string
    {
        return blank($iso) ? '-' : CarbonImmutable::parse($iso)->format('d/m/Y');
    }

    private static function mesDe(?string $iso): string
    {
        return blank($iso) ? '-' : CarbonImmutable::parse($iso)->format('m/Y');
    }

    private static function mesAno(string $ym): string
    {
        return substr($ym, 5, 2).'/'.substr($ym, 0, 4);
    }

    /** Rótulo em Title Case, sem mexer em sigla nem nas preposições. */
    private static function titulo(string $texto): string
    {
        return (string) preg_replace_callback('/(^|\s)(\pL)(\pL*)/u', function ($m) {
            $palavra = $m[2].$m[3];
            if (in_array(mb_strtolower($palavra), ['de', 'da', 'do', 'das', 'dos', 'e', 'a', 'o', 'em', 'no', 'na', 'por', 'para', 'com'], true) && $m[1] !== '') {
                return $m[1].mb_strtolower($palavra);
            }

            return $m[1].mb_strtoupper($m[2]).$m[3];
        }, $texto);
    }

    private static function chaveMatricula(mixed $matricula): string
    {
        return mb_strtoupper(preg_replace('/[^\pL\pN]/u', '', (string) $matricula) ?? '');
    }

    /** Largura da coluna de número: o maior texto em mono 12 px, mais 16 px de respiro. */
    private static function largura(array $textos): int
    {
        return (int) ceil(max(array_map('mb_strlen', $textos ?: [''])) * self::MONO) + 16;
    }
}
