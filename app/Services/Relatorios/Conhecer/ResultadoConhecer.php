<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\Contracts\FontePaginada;
use App\Services\Consultas\FonteRegistry;
use App\Services\Investigacao\ProcessosDaPessoa;
use App\Services\Relatorios\CreditoRelatorio;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\NomeFonte;
use App\Support\Pdf\ResultadoFonte;
use App\Support\Pdf\TextoComprovante;
use App\Support\Reports\LaudoPessoa;
use Illuminate\Support\Str;

/**
 * Os dados do resultado do Conhecer, os mesmos para a tela e o PDF. Só lê o que os lotes e as buscas
 * locais gravaram no pedido. O tom de cada parte sai dos motivos da {@see RespostaConhecer}: parte e
 * resposta não têm como discordar.
 */
class ResultadoConhecer
{
    /** Também as linhas da figura na gaveta do pedido. */
    public const PERGUNTAS = [
        'PJ' => ['identidade' => 'A Empresa Existe?', 'vinculos' => 'Quem Manda Nela?', 'dividas' => 'Deve Para Alguém?',
            'processos' => 'Está Sendo Processada?', 'trabalhista' => 'Deve a Funcionários?', 'integridade' => 'Tem Sanção ou Político?'],
        'PF' => ['identidade' => 'O CPF Está Regular?', 'vinculos' => 'Tem Empresas?', 'dividas' => 'Deve Para Alguém?',
            'processos' => 'Está Sendo Processada?', 'trabalhista' => 'Deve a Funcionários?', 'integridade' => 'Tem Sanção ou É Político?'],
    ];

    /** Tom do sistema (motivos, achados e fontes) => tom da parte, do pior para o melhor. */
    private const TOM_DA_PARTE = ['restricao' => 'parar', 'alerta' => 'conferir', 'neutro' => 'sem', 'ok' => 'ok'];

    /** Parte dos motivos que não são de uma fonte. */
    private const PARTE_DO_MOTIVO = ['cadastro' => 'identidade', 'razao' => 'identidade', 'cadeia' => 'vinculos', 'falencia' => 'processos', 'socios' => 'integridade',
        'processos' => 'processos', 'tribunais' => 'processos'];

    /** Buscas que toda análise promete: sem nenhuma fonte, entram como não consultadas. */
    private const BUSCAS = ['dividas' => 'Busca de Dívidas', 'processos' => 'Busca de Processos nos Tribunais', 'trabalhista' => 'Busca de Dívida Trabalhista'];

    /** Base privada: só serve para chegar à Receita, não responde pergunta nenhuma. */
    private const INSTRUMENTOS = ['investigativa_cpf', 'busca_cpf_por_nome'];

    private const SO_PARTE = 'A busca do tribunal alcança só parte dos processos; pode haver outros.';

    private const RESPONDEU = [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA];

    /** O título do próximo passo de cada tipo de achado. */
    private const TAREFAS = [
        'cadastro' => 'Ver o Cadastro',
        'cadeia' => 'Pedir o Contrato Social',
        'divida' => 'Pedir o Comprovante da Dívida',
        'trabalhista' => 'Pedir a Quitação Trabalhista',
        'processo' => 'Ver o Processo',
        'nome' => 'Comparar o Nome',
        'cargo' => 'Confirmar o Cargo Público',
        'sancao' => 'Ver a Sanção',
    ];

    public function __construct(
        private LeitorResultados $leitor,
        private ComposicaoConhecer $composicao,
        private RespostaConhecer $regra,
        private AchadosConhecer $achados,
        private FonteRegistry $registry,
        private CreditoRelatorio $credito,
    ) {}

    /** @return array{codigo: string, rotulo: string, motivos: list<array{chave: string, tom: string, texto: string}>, semaforo: string} */
    public function resposta(RelatorioPedido $pedido): array
    {
        return $this->limpar($this->ler($pedido)['resposta'], $pedido);
    }

    /** @return array<string, mixed> ver "Dados do resultado" em docs/produtos/relatorios/r1-pessoa-empresa.md */
    public function montar(RelatorioPedido $pedido, ?array $lotes = null, bool $gavetaProcesso = false): array
    {
        $l = $this->ler($pedido, $lotes);
        // Só aqui: na regra a falha da cadeia e dos sócios já entrou pelo contexto.
        $l['linhas'] += $this->cargosDosSocios($l) + $this->buscasDosSocios($l);
        $achados = $this->achados->montar($pedido, $l, $this->respostaDoCadastro($pedido, $l));
        $abriveis = $gavetaProcesso ? array_column(array_filter($l['processos'], self::tribunalDoRegistro(...)), 'chave', 'chave') : [];
        $resposta = $l['resposta'];
        $completo = isset($pedido->composicao['preco']['credito_por_alvo']);
        $comCredito = $completo || (bool) data_get($pedido->composicao, 'opcoes.credito', false);
        ['fontes' => $fontes, 'nomes' => $nomes] = $this->fontes($pedido, $l);

        return $this->limpar([
            'pergunta' => $pedido->pergunta(),
            'alvo' => ['nome' => $l['nome'], 'documento' => $pedido->documentoFormatado(), 'tipo_pessoa' => $pedido->tipo_pessoa, 'resumo' => $this->resumo($pedido, $l)],
            'resposta' => ['codigo' => $resposta['codigo'], 'rotulo' => $resposta['rotulo'], 'frase' => $this->frase($resposta, $l), 'motivos' => $resposta['motivos']],
            'partes' => $this->partes($pedido, $l, $achados),
            'tarefas' => $this->tarefas($l, $achados),
            'achados' => array_map(fn (array $a) => array_diff_key($a, ['motivos' => 0, 'tarefa' => 0])
                + (isset($abriveis[$a['chave']]) ? ['processo' => true] : []), $achados),
            'fontes' => $fontes,
            'tribunais' => self::nacional($pedido) ? $this->tribunais($pedido, $fontes) : null,
            'nomes' => $nomes,
            'cadeia' => $pedido->tipo_pessoa === 'PJ' ? $this->cadeia($l['cadeia']) : null,
            'empresas' => $pedido->tipo_pessoa === 'PF' ? $this->empresas($l['dados']) : [],
            'linha_do_tempo' => $this->linhaDoTempo($pedido, $l, $achados),
            'credito' => $comCredito ? $this->credito->ler($l['dados'], $pedido->tipo_pessoa, $completo ? CreditoRelatorio::fontes($pedido->tipo_pessoa) : [])
                + ['devolvido' => data_get($pedido->composicao, 'estornos_parciais.credito')] : null,
            // Nome de sócio achado na lista não é resposta dela sobre o alvo.
            'totais' => ['responderam' => count(array_filter($fontes, fn (array $f) => self::respondeu($f) && self::respondeu($f['do_alvo']))), 'total' => count($fontes)],
        ], $pedido);
    }

    public function itemProcesso(RelatorioPedido $pedido, string $chave, ProcessosDaPessoa $leitor): ?array
    {
        $l = $this->ler($pedido);
        foreach ($l['processos'] as $processo) {
            if ($processo['chave'] === $chave && ($tribunal = self::tribunalDoRegistro($processo)) !== null) {
                return $this->limpar($leitor->doRelatorio($processo, $l['nome'], strtoupper($tribunal), (int) $pedido->user_id), $pedido);
            }
        }

        return null;
    }

    private static function tribunalDoRegistro(array $processo): ?string
    {
        return array_is_list($processo['r']) ? null : ComposicaoConhecer::tribunal($processo['fonte']);
    }

    /**
     * As fontes que o resultado vai ter, pela mesma conta dele: é o total da espera. Até a cadeia ser lida, a
     * empresa conta com a lista de cargos dos sócios.
     *
     * @return array<string, string> fonte => pergunta
     */
    public function previstas(RelatorioPedido $pedido, array $lotes): array
    {
        $l = $this->ler($pedido, $lotes);
        $comp = (array) $pedido->composicao;
        $linhas = $l['linhas'] + match (true) {
            $pedido->tipo_pessoa !== 'PJ' => [],
            isset($comp['cadeia'], $comp['listas_socios']) => $this->cargosDosSocios($l) + $this->buscasDosSocios($l),
            default => ['pep_cgu' => ['parte' => 'integridade']],
        };

        return array_map(fn (array $x) => $x['parte'], $linhas);
    }

    /** Procurou no Brasil todo? Pedido antigo procurou num estado só. */
    public static function nacional(RelatorioPedido $pedido): bool
    {
        return isset($pedido->composicao['processos'][ComposicaoConhecer::BRASIL]);
    }

    /**
     * Cada tribunal com o pior das fontes dele, na ordem do pedido, e o que a busca não alcança.
     *
     * @return array{total: int, responderam: int, lista: list<array{sigla: string, tom: string}>, fora: list<string>}
     */
    private function tribunais(RelatorioPedido $pedido, array $fontes): array
    {
        $porChave = array_column($fontes, null, 'chave');
        $porTribunal = [];
        foreach ($pedido->composicao['processos'][ComposicaoConhecer::BRASIL] as $chave) {
            if (isset($porChave[$chave])) {
                $porTribunal[ComposicaoConhecer::tribunal($chave) ?? $chave][] = $porChave[$chave];
            }
        }
        $lista = [];
        foreach ($porTribunal as $sigla => $dele) {
            $lista[] = ['sigla' => mb_strtoupper($sigla), 'tom' => match (true) {
                array_filter($dele, fn (array $f) => self::respondeu($f) && $f['tom'] !== 'ok') !== [] => 'conferir',
                array_filter($dele, fn (array $f) => ! self::respondeu($f)) !== [] => 'sem',
                default => 'ok',
            }];
        }
        $responderam = array_filter($porTribunal, fn (array $dele) => array_filter($dele, fn (array $f) => ! self::respondeu($f)) === []);

        return ['total' => count($lista), 'responderam' => count($responderam), 'lista' => $lista, 'fora' => array_values((array) data_get($pedido->composicao, 'fora_do_alcance', []))];
    }

    // ── Leitura ─────────────────────────────────────────────────────────────────────────────────

    private function ler(RelatorioPedido $pedido, ?array $lotes = null): array
    {
        $pj = $pedido->tipo_pessoa === 'PJ';
        $comp = (array) $pedido->composicao;
        $ident = (array) $pedido->dados_identificacao;
        $dados = $lotes ?? GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        foreach ((array) ($comp['listas'] ?? []) as $chave => $valor) {
            $dados[$chave] = str_starts_with((string) $chave, '_') ? array_replace((array) ($dados[$chave] ?? []), (array) $valor) : $valor;
        }

        $receita = $pj ? $dados : ($this->leitor->bloco($dados, 'cadastro_pf') ?? []);
        $situacao = $ident['situacao'] ?? $receita['situacao_cadastral'] ?? ($pj ? null : ($receita['status'] ?? null));
        $falecido = (bool) ($ident['falecido'] ?? $receita['falecido'] ?? false);
        $cadastro = RespostaConhecer::cadastro($pedido->tipo_pessoa, is_scalar($situacao) ? (string) $situacao : null);
        // A Receita procura o CPF junto com a data: recusa (608, no provedor) é o par que não bateu, não o CPF que não existe.
        if (! $pj && ($cadastro === 'nao_encontrado' || ($cadastro === 'sem_resposta' && ($this->leitor->erroDe($dados, 'cadastro_pf')['codigo'] ?? null) === 608))) {
            $cadastro = 'nao_confirmado';
        }
        $creditoComRegistros = data_get($comp, 'opcoes.credito')
            && $this->leitor->situacao($dados, $pj ? 'credito_score_pj' : 'credito_score_pf') === LeitorResultados::POSITIVA;
        if (isset($comp['preco']['credito_por_alvo'])) {
            $reunido = $this->credito->reunir($dados, $pedido->tipo_pessoa, CreditoRelatorio::fontes($pedido->tipo_pessoa));
            $creditoComRegistros = $creditoComRegistros || max(array_column($reunido['bases'], 'quantidade')) > 0 || ($reunido['protestos']['quantidade'] ?? 0) > 0;
        }
        $nome = (string) ($ident['nome'] ?? $dados['razao_social'] ?? $pedido->nome_informado ?? '');

        $linhas = $this->linhas($pedido, $dados, $falecido ? 'irregular' : $cadastro);
        $processos = $this->processos($linhas, $dados, $nome);
        // A cadeia e os sócios só existem para empresa; busca que não ficou gravada não é cadeia fechada.
        $cadeia = $pj ? (array) ($comp['cadeia'] ?? []) + ['falhou' => ! isset($comp['cadeia']), 'pessoas' => [], 'empresas' => [],
            'completa' => false, 'motivo' => null, 'cortada' => false, 'consultado_em' => null] : null;
        $socios = $pj ? (array) ($comp['listas_socios'] ?? []) + ['achados' => [], 'sem_resposta' => isset($comp['listas_socios']) ? [] : ['todas'], 'nao_procurados' => []]
            : ['achados' => [], 'sem_resposta' => [], 'nao_procurados' => []];

        $resposta = $this->regra->avaliar(array_values($linhas), [
            'cadastro' => $cadastro,
            'falecido' => $falecido,
            'razao' => $pj ? $nome : '',
            'cadeia_completa' => $pj ? (bool) $cadeia['completa'] : null,
            'achados_socios' => count($socios['achados']),
            'socios_sem_busca' => $pj && ($cadeia['falhou'] || $socios['sem_resposta'] !== [] || $socios['nao_procurados'] !== []),
            'processo_falencia' => in_array(true, array_column($processos, 'falencia'), true),
            'credito_com_registros' => $creditoComRegistros,
        ]);

        return compact('dados', 'receita', 'situacao', 'falecido', 'cadastro', 'nome', 'linhas', 'processos', 'cadeia', 'socios', 'resposta', 'creditoComRegistros');
    }

    /** Uma linha por fonte do pedido, com o que ela respondeu. */
    private function linhas(RelatorioPedido $pedido, array $dados, string $cadastro): array
    {
        $comp = (array) $pedido->composicao;
        $foraDoAr = (array) ($comp['indisponiveis'] ?? []);
        $pedidas = array_merge(
            $pedido->tipo_pessoa === 'PJ' ? ['cadastro'] : ['cadastro_pf', 'participacao_societaria'],
            ...array_values((array) ($comp['principal'] ?? [])),
            ...array_values((array) ($comp['processos'] ?? [])),
        );
        $linhas = [];

        foreach (array_diff(array_unique([...$pedidas, ...ComposicaoConhecer::BASE_LOCAL[$pedido->tipo_pessoa], ...$foraDoAr]), self::INSTRUMENTOS) as $chave) {
            $bloco = $this->leitor->bloco($dados, $chave) ?? [];
            $situacao = $this->leitor->situacao($dados, $chave);
            $grupo = $this->leitor->grupoDe($chave);
            $motivo = $this->leitor->motivoExclusao($dados, $chave);

            if ($situacao === LeitorResultados::NAO_RESPONDEU && $this->leitor->erroDe($dados, $chave) === null) {
                $motivo = match (true) {
                    in_array($chave, $foraDoAr, true) => 'A fonte estava fora do ar no momento do pedido.',
                    // Sem confirmação pedida: ou não havia data, ou a Receita estava fora do ar.
                    $chave === 'cadastro_pf' && empty($pedido->dados_identificacao['confirmacoes']) => empty($pedido->dados_identificacao['nascimento_iso'])
                        ? 'Falta a data de nascimento para consultar a Receita.' : 'A fonte estava fora do ar no momento do pedido.',
                    default => null,
                };
                $situacao = $motivo !== null ? LeitorResultados::NAO_CONSULTADA : $situacao;
            }
            if (in_array($chave, ['cadastro', 'cadastro_pf'], true)) {
                $situacao = match (true) {
                    $cadastro === 'regular' => $situacao === LeitorResultados::POSITIVA ? LeitorResultados::NEGATIVA : $situacao,
                    $cadastro !== 'sem_resposta' => LeitorResultados::POSITIVA,
                    self::respondeu(['situacao' => $situacao]) => LeitorResultados::INDETERMINADA,
                    default => $situacao,
                };
            }
            $parcial = $grupo === 'processos' ? $this->parcial($chave, $bloco, $pedido) : null;
            $incompleta = $parcial['pesa'] ?? false;
            // Nada achado em parte da lista não é nada consta.
            $situacao = $incompleta && $situacao === LeitorResultados::NEGATIVA ? LeitorResultados::INDETERMINADA : $situacao;

            $linhas[$chave] = ['chave' => $chave, 'rotulo' => NomeFonte::curto($chave), 'grupo' => $grupo,
                'parte' => $this->composicao->parteDe($chave), 'situacao' => $situacao, 'confirmado' => RespostaConhecer::confirmado($chave, $bloco),
                'bloco' => $chave === 'cadastro' ? [] : $bloco, 'motivo' => $motivo ?? $parcial['texto'] ?? null, 'parcial' => $incompleta ? $parcial : null];
        }

        foreach (self::BUSCAS as $parte => $rotulo) {
            // A certidão do TCU e o crédito não substituem a busca nos tribunais e nas dívidas.
            $tem = array_filter($linhas, fn (array $x) => $x['parte'] === $parte && $x['grupo'] !== 'outros');
            // Na prévia, os tribunais ainda estão respondendo: não é busca que faltou.
            if ($tem === [] && ! ($parte === 'processos' && ! empty($comp['previa']))) {
                $linhas['busca_'.$parte] = ['chave' => 'busca_'.$parte, 'rotulo' => $rotulo, 'grupo' => $parte, 'parte' => $parte,
                    'situacao' => LeitorResultados::NAO_CONSULTADA, 'confirmado' => false, 'bloco' => [],
                    'motivo' => 'Nenhuma fonte desta busca estava no ar no momento do pedido.'];
            }
        }

        return $linhas;
    }

    /**
     * Por que a lista de processos está incompleta: o que o R1 avisa, a origem que declara mais processos do
     * que a lista traz e o que a fonte marcou como busca parcial. Com `pesa` falso é só aviso: a lista vale
     * como completa. `total` é o número da origem, e `piso` diz que nem ele fecha a conta.
     *
     * O TRF4 marca toda busca por documento no 1º grau, porque no PR e em SC só alcança processos antigos.
     * No RS ela alcança o eproc inteiro, provado só com CNPJ (docs/provedores/trf4/consulta.md): lá, para
     * empresa, a marca sozinha não pesa. Na busca do Brasil todo ela também não pesa: o limite vale para qualquer
     * alvo e já é dito na lista do que a busca não alcança. Processo de numeração antiga que o tribunal listou e o acervo não
     * guarda pesa em qualquer estado.
     *
     * @return array{texto: string, pesa: bool, total: ?int, piso: bool}|null
     */
    private function parcial(string $chave, array $bloco, RelatorioPedido $pedido): ?array
    {
        $fonte = $this->registry->get($chave);
        $porPagina = $fonte instanceof FontePaginada ? $fonte->paginasPorChamada() : null;
        $texto = $this->leitor->parcial($chave, $bloco, (array) data_get($pedido->composicao, 'paginacao', []), $porPagina)['texto'] ?? null;

        $lidos = count($this->leitor->registros([$chave => $bloco], $chave));
        $total = (int) ($bloco['total_registros'] ?? 0);
        $piso = ! empty($bloco['varredura_cortada']) || ! empty($bloco['relacao_limitada']);
        // Com todas as páginas lidas, a diferença é processo repetido entre elas.
        $paginas = array_unique(array_map('intval', [$bloco['pagina_atual'] ?? 1, ...(array) ($bloco['paginas_coletadas'] ?? [])]));
        $faltaNaLista = $total > $lidos && ((int) ($bloco['total_paginas'] ?? 1) <= 1 || count($paginas) < (int) $bloco['total_paginas']);

        $motivo = match (true) {
            $texto !== null => $texto,
            $faltaNaLista => 'O tribunal tem '.($piso ? 'pelo menos ' : '').number_format($total, 0, ',', '.').' processos e a lista traz '.number_format($lidos, 0, ',', '.').'.',
            ! empty($bloco['indice_truncado']), ! empty($bloco['varredura_cortada']), ! empty($bloco['relacao_parcial']) => self::SO_PARTE,
            default => null,
        };
        if ($motivo === null) {
            return null;
        }
        $nacional = self::nacional($pedido);
        $soAviso = $motivo === self::SO_PARTE && $chave === 'trf4_processos_primeiro_grau' && ($nacional || ($pedido->tipo_pessoa === 'PJ' && data_get($pedido->ufs, 0) === 'RS'))
            && empty($bloco['indice_truncado']) && ! str_contains((string) ($bloco['mensagem'] ?? ''), 'numeração antiga');

        if ($soAviso && $nacional) {
            return null;
        }

        return ['texto' => $soAviso ? 'No Paraná e em Santa Catarina, esta busca só alcança processos antigos.' : $motivo, 'pesa' => ! $soAviso,
            'total' => $faltaNaLista && $lidos > 0 ? $total : null, 'piso' => $piso];
    }

    /** A cadeia e a procura dos sócios só viram linha quando falham: quem respondeu aparece na cadeia e nos achados. */
    private function buscasDosSocios(array $l): array
    {
        if ($l['cadeia'] === null) {
            return [];
        }
        $linha = fn (string $chave, string $rotulo, string $parte, string $situacao, string $motivo) => [$chave => ['chave' => $chave, 'rotulo' => $rotulo,
            'grupo' => $parte, 'parte' => $parte, 'situacao' => $situacao, 'confirmado' => false, 'bloco' => [], 'motivo' => $motivo]];
        $socios = $l['socios'];

        return ($l['cadeia']['falhou'] ? $linha('busca_cadeia', 'Busca dos Sócios', 'vinculos', LeitorResultados::NAO_RESPONDEU, 'A busca dos sócios não respondeu.') : [])
            + match (true) {
                (bool) $l['cadeia']['falhou'] => $linha('busca_socios', 'Sócios nas Listas', 'integridade', LeitorResultados::NAO_CONSULTADA, 'Sem os sócios não há quem procurar nas listas.'),
                $socios['sem_resposta'] !== [] => $linha('busca_socios', 'Sócios nas Listas', 'integridade', LeitorResultados::NAO_RESPONDEU, 'Nem todas as listas responderam sobre os sócios.'),
                $socios['nao_procurados'] !== [] => $linha('busca_socios', 'Sócios nas Listas', 'integridade', LeitorResultados::INDETERMINADA, 'Faltam dados de algum sócio para procurar nas listas.'),
                default => [],
            };
    }

    /** Na empresa, a lista de cargos públicos só vale para os sócios: é mais uma lista consultada, com linha própria. */
    private function cargosDosSocios(array $l): array
    {
        $pessoas = $l['cadeia'] === null || $l['cadeia']['falhou'] ? [] : array_filter($l['cadeia']['pessoas'], fn (array $p) => ($p['tipo'] ?? 'PF') !== 'PJ');
        if ($pessoas === []) {
            return [];
        }
        $daLista = fn (string $grupo) => array_filter($l['socios'][$grupo], fn (array $a) => $a['lista'] === 'pep');
        $faltam = count(array_unique(array_column($daLista('nao_procurados'), 'nome')));

        return ['pep_cgu' => ['chave' => 'pep_cgu', 'rotulo' => 'Cargos Públicos, Sócios', 'grupo' => 'socios', 'parte' => 'integridade', 'confirmado' => false, 'bloco' => [], 'motivo' => null,
            'situacao' => match (true) {
                $daLista('achados') !== [] => LeitorResultados::POSITIVA,
                array_intersect(['pep', 'todas'], $l['socios']['sem_resposta']) !== [] => LeitorResultados::NAO_RESPONDEU,
                $faltam === 0 => LeitorResultados::NEGATIVA,
                default => $faltam < count($pessoas) ? LeitorResultados::INDETERMINADA : LeitorResultados::NAO_CONSULTADA,
            }]];
    }

    /**
     * Os processos achados, com o lado que o tribunal escreveu. O mesmo número em dois sistemas é um
     * processo só, e lados diferentes não dizem nenhum.
     *
     * Falência ou recuperação: pela classe do processo. Quem pede a falência de outro não conta; na
     * recuperação judicial quem pede é a própria empresa, então conta de qualquer lado.
     */
    private function processos(array $linhas, array $dados, string $nome): array
    {
        $saida = $lados = [];
        foreach ($linhas as $chave => $linha) {
            if ($linha['grupo'] !== 'processos' || $linha['situacao'] === LeitorResultados::NEGATIVA) {
                continue;
            }
            $registros = $this->leitor->registros($dados, $chave);
            if ($registros === [] && $linha['situacao'] === LeitorResultados::POSITIVA) {
                $registros = [[]];
            }
            foreach ($registros as $i => $r) {
                $r = (array) $r;
                $numero = AchadosConhecer::texto($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? $r['numero_cnj'] ?? null);
                $id = preg_replace('/\D/', '', (string) $numero) ?: "{$chave}:{$i}";
                $recurso = preg_match('/segundo_grau|_g2$|_(stj|tst|tse|stf)$/', $chave) === 1;
                $lado = LaudoPessoa::papel($r, $nome, $recurso)
                    // Fonte que traz o polo da pessoa em campo próprio, sem o nome ao lado.
                    ?? LaudoPessoa::papel(['classe' => $r['classe'] ?? '', 'parte_consultada' => ResultadoFonte::papel($r).':'], $nome, $recurso);
                if ($lado !== null) {
                    $lados[$id][$lado] = true;
                }
                $saida[] = ['chave' => "{$chave}:{$i}", 'fonte' => $chave, 'id' => $id, 'numero' => $numero, 'r' => $r];
            }
        }

        return array_map(function (array $p) use ($lados) {
            $lado = count($lados[$p['id']] ?? []) === 1 ? array_key_first($lados[$p['id']]) : null;
            $classe = Str::ascii((string) AchadosConhecer::texto($p['r']['classe'] ?? null));

            return $p + ['lado' => $lado, 'falencia' => preg_match($lado === 'autora' ? '/recuperacao\s+(extra)?judicial/i' : '/falenc|recuperacao\s+(extra)?judicial/i', $classe) === 1];
        }, $saida);
    }

    public static function respondeu(array $linha): bool
    {
        return in_array($linha['situacao'], self::RESPONDEU, true);
    }

    // ── Partes, tarefas e fontes ────────────────────────────────────────────────────────────────

    private function partes(RelatorioPedido $pedido, array $l, array $achados): array
    {
        $tons = [];
        foreach ($l['resposta']['motivos'] as $m) {
            if ($m['chave'] !== 'credito') {
                $tons[$this->parteDoMotivo($m['chave'], $l)] ??= self::TOM_DA_PARTE[$m['tom']];
            }
        }
        $soNoCredito = $l['creditoComRegistros'] && ! isset($tons['dividas']);
        $partes = [];
        foreach (self::PERGUNTAS[$pedido->tipo_pessoa] as $parte => $pergunta) {
            $linhas = array_filter($l['linhas'], fn (array $x) => $x['parte'] === $parte);
            $tom = $parte === 'vinculos' && ($l['cadeia']['falhou'] ?? false) ? 'sem' : ($tons[$parte] ?? 'ok');
            // Dívida no crédito: a parte nunca sai mais leve que a resposta, mesmo com o texto de fonte que faltou.
            $tomFinal = $parte === 'dividas' && $l['creditoComRegistros'] ? 'conferir' : $tom;
            $partes[] = ['chave' => $parte, 'pergunta' => $pergunta, 'tom' => $tomFinal, 'fontes' => array_keys($linhas),
                'resposta' => $tom === 'sem' ? $this->semResposta($parte, $linhas) : match ($parte) {
                    // Cadastro regular com motivo: o que pesa é o nome da empresa.
                    'identidade' => $tom !== 'ok' && $l['cadastro'] === 'regular' && ! $l['falecido'] ? 'Ativa, Confira o Nome' : $this->respostaDoCadastro($pedido, $l),
                    'vinculos' => $this->respostaDosVinculos($pedido, $l),
                    'dividas' => match (true) {
                        $soNoCredito => 'Nada Público, Veja o Crédito',
                        $tom === 'ok' => 'Nada Consta',
                        default => $this->respostaDasDividas($l),
                    },
                    'processos' => $tom === 'ok' ? 'Nenhum Processo Encontrado' : $this->respostaDosProcessos($l['processos'], array_values(array_filter(array_column($linhas, 'parcial')))),
                    'trabalhista' => $tom === 'ok' ? 'Nada Consta' : 'Sim, Consta Dívida',
                    'integridade' => $tom === 'ok' ? 'Nada Consta' : $this->respostaDaIntegridade($tom, $achados),
                }];
        }

        return $partes;
    }

    private function parteDoMotivo(string $chave, array $l): string
    {
        return self::PARTE_DO_MOTIVO[$chave] ?? $l['linhas'][$chave]['parte'] ?? 'identidade';
    }

    private function semResposta(string $parte, array $linhas): string
    {
        // A certidão do TCU sozinha não responde pelos tribunais.
        $doTema = array_filter($linhas, fn (array $x) => $x['grupo'] !== 'socios' && ($parte !== 'processos' || $x['chave'] !== 'tcu_cnp')) ?: $linhas;
        $abertas = array_filter($doTema, fn (array $x) => ! self::respondeu($x));
        $n = count($abertas);
        // De dezenas de tribunais, o que interessa é quantos faltam, não quantos sistemas.
        $tribunais = $parte === 'processos' ? array_unique(array_filter(array_map(ComposicaoConhecer::tribunal(...), array_keys($abertas)))) : [];

        return match (true) {
            count($tribunais) > 2 && $n < count($doTema) => 'Faltam '.count($tribunais).' Tribunais',
            $parte === 'vinculos' && $linhas === [] => 'Sem Resposta',
            array_keys($abertas) === ['busca_socios'] => 'Falta Procurar os Sócios',
            $n < count($doTema) => $n === 1 ? 'Falta 1 Resposta' : "Faltam {$n} Respostas",
            array_filter($abertas, fn (array $x) => $x['situacao'] !== LeitorResultados::NAO_CONSULTADA) === [] => 'Não Consultado',
            default => 'Sem Resposta',
        };
    }

    private function respostaDoCadastro(RelatorioPedido $pedido, array $l): string
    {
        $abertura = TextoComprovante::data($l['dados']['data_inicio_atividade'] ?? $pedido->dados_identificacao['data_inicio_atividade'] ?? null);
        $anos = $abertura !== null ? (int) \Carbon\Carbon::createFromFormat('!d/m/Y', $abertura)->diffInYears(now()) : 0;

        return match (true) {
            $l['falecido'] => 'Óbito Registrado',
            $l['cadastro'] === 'nao_confirmado' => 'Não Confirmado',
            $l['cadastro'] === 'nao_encontrado' => 'Não Encontrado',
            $l['cadastro'] !== 'regular' => TextoComprovante::nome((string) $l['situacao']),
            $pedido->tipo_pessoa === 'PF' => 'Regular',
            default => 'Ativa'.($anos > 0 ? " Há {$anos} ".($anos === 1 ? 'Ano' : 'Anos') : ''),
        };
    }

    private function respostaDosVinculos(RelatorioPedido $pedido, array $l): string
    {
        if ($pedido->tipo_pessoa === 'PF') {
            $n = count(array_filter($this->empresas($l['dados']), fn (array $e) => ! $e['encerrada']));

            return $n > 0 ? 'Sim, '.self::plural($n, 'Empresa', 'Empresas') : 'Nenhuma Atual';
        }
        $n = count($l['cadeia']['pessoas']);
        $pessoas = $l['cadeia']['cortada'] ? "Mais de {$n} Pessoas" : self::plural($n, 'Pessoa', 'Pessoas');

        return $l['cadeia']['completa'] ? $pessoas : ($n > 0 ? $pessoas.', ' : '').'Falta Confirmar';
    }

    /** O maior total entre as bases: a PGFN e o CADIN listam as mesmas dívidas, somar contaria duas vezes. */
    private function respostaDasDividas(array $l): string
    {
        $maior = max(0, ...array_map(fn (array $x) => $x['situacao'] === LeitorResultados::POSITIVA
            ? (int) TextoComprovante::centavos(AchadosConhecer::texto($x['bloco']['total_divida'] ?? $x['bloco']['valor_total'] ?? null)) : 0,
            array_values(array_intersect_key($l['linhas'], ['pgfn_devedores' => 0, 'cadin_nacional' => 0]))));

        return $maior > 0 ? 'Sim, '.TextoComprovante::reais($maior / 100) : 'Sim, Consta Dívida';
    }

    /**
     * Com lista cortada o número é do que foi lido, nunca de tudo. O total da origem entra quando ela o diz, e só
     * sai sem "Pelo Menos" se for a única fonte com processo e a única lista cortada.
     *
     * @param  list<array{total: ?int, piso: bool}>  $parciais
     */
    private function respostaDosProcessos(array $processos, array $parciais): string
    {
        $contra = count(array_unique(array_column(array_filter($processos, fn (array $p) => $p['lado'] === 'cobrada'), 'id')));
        $todos = count(array_unique(array_column($processos, 'id')));

        $parcial = $parciais !== [];
        $total = $parcial ? (int) max(array_column($parciais, 'total')) : 0;
        $exato = count($parciais) === 1 && ! $parciais[0]['piso'] && count(array_unique(array_column($processos, 'fonte'))) === 1;

        return match (true) {
            $total > $todos => ($exato ? '' : 'Pelo Menos ').number_format($total, 0, ',', '.').' Processos, '.self::plural($todos, 'Lido', 'Lidos'),
            $contra > 0 => 'Sim, '.($parcial ? 'Pelo Menos ' : '').self::plural($contra, 'Vez', 'Vezes'),
            $todos > 0 && $parcial => 'Pelo Menos '.self::plural($todos, 'Processo', 'Processos'),
            $todos > 0 => self::plural($todos, 'Processo Encontrado', 'Processos Encontrados'),
            default => 'Consta no TCU',
        };
    }

    private function respostaDaIntegridade(string $tom, array $achados): string
    {
        $tarefas = array_count_values(array_column($achados, 'tarefa'));

        return match (true) {
            $tom === 'parar' => 'Sim, Há Sanção',
            isset($tarefas['sancao']) => 'Há Registro Para Conferir',
            isset($tarefas['nome']) => self::plural($tarefas['nome'], 'Nome Parecido', 'Nomes Parecidos').(isset($tarefas['cargo']) ? ' e Possível Cargo' : ''),
            default => 'Possível Cargo Público',
        };
    }

    /**
     * Os próximos passos. `texto` é o que o relatório já achou; `acao`, só o que depende de quem lê, quando algo
     * depende. `achados` são as chaves do que o passo resume: a página ou o link de cada um é de quem mostra.
     */
    private function tarefas(array $l, array $achados): array
    {
        $motivos = $l['resposta']['motivos'];
        $faltam = array_values(array_filter($motivos, fn (array $m) => $m['tom'] === 'neutro'));
        $tarefas = [];
        foreach ($motivos as $m) {
            if ($m['chave'] === 'credito') {
                $tarefas[] = ['chave' => 'credito', 'titulo' => 'Pedir o Comprovante da Dívida', 'texto' => $m['texto'],
                    'acao' => 'Se já foi paga ou parcelada, peça o recibo ou o acordo.', 'alvo' => null, 'achados' => []];
            }
            $dele = array_values(array_filter($achados, fn (array $a) => array_intersect($m['fontes'] ?? [$m['chave']], $a['motivos']) !== []));
            // Dois motivos no mesmo achado (a fonte e a falência) são uma tarefa só. O motivo que junta tribunais só
            // se repete quando não traz nada além do que já foi dito.
            $jaDito = isset($m['fontes']) ? array_diff(array_column($dele, 'chave'), ...array_column($tarefas, 'achados')) === []
                : $dele !== [] && in_array($dele[0]['chave'], array_column($tarefas, 'alvo'), true);
            if ($m['tom'] === 'neutro' || $dele === [] || $jaDito) {
                continue;
            }
            $tarefas[] = ['chave' => $m['chave'], 'titulo' => isset($m['fontes']) ? 'Ver os Processos' : self::TAREFAS[$dele[0]['tarefa']], 'texto' => $this->achamos($m, $dele, $l),
                'acao' => $this->acao($m, $dele, $l), 'alvo' => $dele[0]['chave'], 'achados' => array_column($dele, 'chave')];
        }
        if ($faltam !== []) {
            $n = count($faltam);
            $falta = ['chave' => 'falta', 'titulo' => 'Ver o Que Faltou', 'texto' => $faltam[0]['texto'].($n > 1 ? ', e mais '.self::plural($n - 1, 'ponto', 'pontos') : ''),
                'acao' => 'Sem resposta não quer dizer nada consta.', 'alvo' => null, 'achados' => []];
            // Lugar garantido entre as cinco: a falta de resposta não some atrás dos achados.
            $tarefas = [...array_slice($tarefas, 0, 4), $falta];
        }

        return array_slice($tarefas, 0, 5);
    }

    /** O que o relatório já sabe do motivo, com a quantidade. */
    private function achamos(array $motivo, array $dele, array $l): string
    {
        $chave = $motivo['chave'];
        $n = count($dele);
        $onde = $l['linhas'][$chave]['rotulo'] ?? '';

        if ($chave === 'socios') {
            $por = array_count_values(array_column($dele, 'tarefa'));

            return implode(' e ', array_filter([isset($por['nome']) ? self::plural($por['nome'], 'nome parecido', 'nomes parecidos') : null,
                isset($por['cargo']) ? self::plural($por['cargo'], 'possível cargo público', 'possíveis cargos públicos') : null])).' entre sócios e administradores';
        }
        if ($chave === 'cadastro' && $l['cadastro'] === 'irregular' && ! $l['falecido']) {
            return "{$motivo['texto']}: {$dele[0]['titulo']}";
        }
        if (isset($motivo['fontes'])) {
            $lidos = count(array_unique(array_column($l['processos'], 'id')));
            $parcial = array_filter(array_intersect_key($l['linhas'], array_flip($motivo['fontes'])), fn (array $x) => $x['parcial'] !== null) !== [];

            return ($parcial ? 'Pelo menos ' : '').self::plural($lidos, 'processo', 'processos').str_replace('Há processo', '', $motivo['texto']);
        }
        if (($l['linhas'][$chave]['grupo'] ?? null) === 'processos') {
            $ids = array_unique(array_column(array_filter($l['processos'], fn (array $p) => $p['fonte'] === $chave), 'id'));
            // A fonte disse que há processo sem listar nenhum: não dá para contar.
            if ($ids === ["{$chave}:0"]) {
                return $motivo['texto'];
            }
            $lidos = count($ids);
            $parcial = $l['linhas'][$chave]['parcial'];
            $total = max($lidos, (int) ($parcial['total'] ?? 0));
            $piso = $parcial !== null && ($parcial['piso'] || $parcial['total'] === null) ? 'Pelo menos ' : '';

            return $piso.number_format($total, 0, ',', '.').($total === 1 ? ' processo' : ' processos')." em {$onde}".($total > $lidos ? ', '.self::plural($lidos, 'lido', 'lidos') : '');
        }

        if ($chave === 'protestos' && $n > 1) {
            return "{$n} protestos em cartório";
        }

        return $dele[0]['tarefa'] === 'divida' && $n > 1 ? self::plural($n, 'dívida', 'dívidas')." em {$onde}" : $motivo['texto'];
    }

    /** Só o que o relatório não tem como saber: o recibo da outra parte, a data de nascimento de quem está na lista. */
    private function acao(array $motivo, array $dele, array $l): ?string
    {
        $tarefas = array_unique(array_column($dele, 'tarefa'));
        $todos = fn (string $campo) => array_filter($dele, fn (array $a) => (array_column($a['campos'], 1, 0)[$campo] ?? AchadosConhecer::VAZIO) === AchadosConhecer::VAZIO) === [];

        return match ($tarefas[0]) {
            'cadastro' => match (true) {
                $motivo['chave'] !== 'cadastro' => null,
                $l['cadastro'] === 'nao_confirmado' => 'Confirme a data de nascimento com a pessoa.',
                $l['cadastro'] === 'nao_encontrado' => 'Confirme o número do documento com quem informou.',
                default => null,
            },
            'cadeia' => 'O contrato social diz quem são os donos e a parte de cada um.',
            'divida' => 'Se já foi paga ou parcelada, peça o recibo ou o acordo.',
            'trabalhista' => 'Se já foi paga, peça o recibo e uma certidão nova.',
            'nome' => match (true) {
                count($tarefas) > 1 => 'Confirme com cada um se o nome da lista e o cargo são dele.',
                $todos('Nascimento') => 'Compare a data de nascimento com um documento da pessoa.',
                $todos('País') => 'Pergunte o país de origem para saber se é o mesmo nome.',
                default => 'Pergunte a quem tem o nome se é o mesmo da lista.',
            },
            'cargo' => 'Pergunte se o cargo é mesmo da pessoa.',
            default => null,
        };
    }

    /**
     * Uma linha por fonte. A lista fala do alvo e dos sócios: `situacao`, `rotulo` e `tom` são o pior dos dois, e
     * `do_alvo` guarda a resposta só do alvo. `nomes` traz cada nome procurado e o que cada lista disse dele.
     *
     * @return array{fontes: list<array<string, mixed>>, nomes: list<array<string, mixed>>}
     */
    private function fontes(RelatorioPedido $pedido, array $l): array
    {
        $tons = [];
        foreach (array_reverse($l['resposta']['motivos']) as $m) {
            $tons = array_replace($tons, array_fill_keys($m['fontes'] ?? [$m['chave']], $m['tom']));
        }
        $versoes = (array) data_get($pedido->composicao, 'listas_versoes', []);
        $fontes = [];
        foreach ($l['linhas'] as $chave => $x) {
            $cadastral = in_array($chave, ['cadastro', 'cadastro_pf'], true);
            $lista = array_search($chave, AchadosConhecer::LISTAS, true);
            $site = config('listas_publicas.sites.'.($chave === 'sit_trabalho_escravo' ? 'mte_escravo' : $lista));
            // Dívida no crédito já faz a resposta pedir conferência: a fonte não pode parecer limpa.
            $comDivida = str_starts_with($chave, 'credito_score') && $l['creditoComRegistros'];
            $meta = $this->leitor->metaDe($l['dados'], $chave);
            $nossa = $lista !== false || $chave === 'sit_trabalho_escravo' ? $this->achados->naBaseLocal($chave, $meta['provedor'] ?? null) : false;
            $fontes[$chave] = [
                'chave' => $chave,
                'nome' => $x['rotulo'],
                'parte' => $x['parte'],
                'situacao' => $x['situacao'],
                'rotulo' => match (true) {
                    $x['situacao'] === LeitorResultados::NAO_CONSULTADA => 'Não Consultado',
                    $x['situacao'] === LeitorResultados::NAO_RESPONDEU => 'Sem Resposta',
                    ! self::respondeu($x) => 'Sem Conclusão',
                    $cadastral => $this->respostaDoCadastro($pedido, $l),
                    $x['situacao'] === LeitorResultados::NEGATIVA => 'Nada Consta',
                    $chave === 'pep_cgu' => 'Possível Cargo',
                    $lista !== false => 'Nome Parecido',
                    isset($tons[$chave]), $comDivida => 'Consta',
                    default => 'Respondeu',
                },
                'tom' => match (true) {
                    ! self::respondeu($x), $chave === 'pep_cgu' && $x['situacao'] === LeitorResultados::POSITIVA => 'neutro',
                    $comDivida => 'alerta',
                    default => $tons[$cadastral ? 'cadastro' : $chave] ?? 'ok',
                },
                'em' => $meta['em'] ?? null,
                // Fomos nós que procuramos o alvo na lista do órgão? Só então o registro da busca fala dele.
                'nossa_base' => $nossa,
                'versao' => AchadosConhecer::versaoLegivel($this->achados->versao($chave, $x['bloco'], $versoes, $nossa)),
                'site' => is_string($site) ? $site : null,
                'comprovante' => $this->leitor->comprovante($l['dados'], $chave) !== null,
                'motivo' => $x['motivo'],
            ];
        }
        $nomes = $this->nomes($pedido, $l, $fontes);
        $fontes = array_map(fn (array $f) => $this->comOsSocios($f, $nomes), array_values($fontes));
        usort($fontes, fn (array $a, array $b) => self::respondeu($a) <=> self::respondeu($b));

        return ['fontes' => $fontes, 'nomes' => $nomes];
    }

    private function comOsSocios(array $f, array $nomes): array
    {
        $doAlvo = array_intersect_key($f, ['situacao' => 0, 'rotulo' => 0, 'tom' => 0]);
        $lista = array_search($f['chave'], self::listas(), true);
        $dosSocios = array_values(array_filter(array_map(fn (array $n) => $n['alvo'] ? null : ($n['listas'][$lista] ?? null), $nomes)));
        $pior = $doAlvo;
        if ($dosSocios !== []) {
            // Na empresa, a linha dos cargos públicos já é dos sócios: no empate vale o texto deles.
            $soDosSocios = $f['chave'] === 'pep_cgu';
            $pior = self::pior($soDosSocios ? [...$dosSocios, $doAlvo] : [$doAlvo, ...$dosSocios]);
            if (! self::respondeu($pior) && ($soDosSocios || self::respondeu($doAlvo))) {
                $f['motivo'] ??= $pior['situacao'] === LeitorResultados::NAO_CONSULTADA ? 'Faltam dados de algum sócio para procurar nesta lista.' : 'A lista não respondeu sobre os sócios.';
            }
        }

        return $pior + $f + ['do_alvo' => $doAlvo];
    }

    /** @return array<string, string> lista => fonte */
    public static function listas(): array
    {
        return AchadosConhecer::LISTAS + ['mte_escravo' => 'sit_trabalho_escravo'];
    }

    /**
     * A resposta mais grave: restrição, depois o que pede conferência, depois o que não respondeu.
     *
     * @param  non-empty-list<array{situacao: string, rotulo: string, tom: string}>  $respostas
     */
    public static function pior(array $respostas): array
    {
        $peso = fn (array $x) => match (true) {
            ! self::respondeu($x) => 2,
            $x['tom'] === 'restricao' => 0,
            $x['tom'] !== 'ok' => 1,
            default => 3,
        };
        usort($respostas, fn (array $a, array $b) => $peso($a) <=> $peso($b));

        return $respostas[0];
    }

    /**
     * O alvo primeiro; depois, na empresa, sócios, administradores e as empresas do caminho. Lista que não vale
     * para o nome não entra.
     *
     * @param  array<string, array<string, mixed>>  $fontes  por chave, ainda só com a resposta do alvo
     * @return list<array{nome: string, papel: string, tipo: string, alvo: bool, mascara: ?string, listas: array<string, array{situacao: string, rotulo: string, tom: string}>}>
     */
    private function nomes(RelatorioPedido $pedido, array $l, array $fontes): array
    {
        $listas = [];
        foreach (self::listas() as $lista => $chave) {
            // Empresa não entra na lista de cargos públicos: a linha dela no resultado é dos sócios.
            if (isset($fontes[$chave]) && ($lista !== 'pep' || $pedido->tipo_pessoa === 'PF')) {
                $listas[$lista] = array_intersect_key($fontes[$chave], ['situacao' => 0, 'rotulo' => 0, 'tom' => 0]);
            }
        }
        $nomes = [['nome' => $l['nome'], 'papel' => $pedido->tipo_pessoa === 'PJ' ? 'Empresa Consultada' : 'Pessoa Consultada', 'tipo' => $pedido->tipo_pessoa,
            'alvo' => true, 'mascara' => null, 'listas' => $listas]];
        if ($l['cadeia'] === null || $l['cadeia']['falhou']) {
            return $nomes;
        }

        $achados = $naoProcurados = [];
        foreach ($l['socios']['achados'] as $a) {
            $achados[$a['nome']][$a['lista']] = true;
        }
        foreach ($l['socios']['nao_procurados'] as $a) {
            $naoProcurados[$a['nome']][$a['lista']] = true;
        }
        $todos = [
            ...array_map(fn (array $p) => [$p['nome'], $p['qualificacao'] ?? 'Sócio', $p['tipo'] ?? 'PF', self::mascara($p['mascara'] ?? null)], $l['cadeia']['pessoas']),
            ...array_map(fn (array $e) => [$e['nome'], 'Empresa Sócia', 'PJ', null], $l['cadeia']['empresas']),
        ];
        foreach ($todos as [$nome, $papel, $tipo, $mascara]) {
            $listas = [];
            foreach (['ofac', 'onu', 'ue', 'uk', 'pep'] as $lista) {
                if ($lista === 'pep' && $tipo === 'PJ') {
                    continue;
                }
                $listas[$lista] = match (true) {
                    // A busca usou o nome sem espaço nas pontas.
                    isset($achados[trim($nome)][$lista]) => ['situacao' => LeitorResultados::POSITIVA, 'rotulo' => $lista === 'pep' ? 'Possível Cargo' : 'Nome Parecido', 'tom' => $lista === 'pep' ? 'neutro' : 'alerta'],
                    isset($naoProcurados[trim($nome)][$lista]) => ['situacao' => LeitorResultados::NAO_CONSULTADA, 'rotulo' => 'Não Procurado', 'tom' => 'neutro'],
                    array_intersect([$lista, 'todas'], $l['socios']['sem_resposta']) !== [] => ['situacao' => LeitorResultados::NAO_RESPONDEU, 'rotulo' => 'Sem Resposta', 'tom' => 'neutro'],
                    default => ['situacao' => LeitorResultados::NEGATIVA, 'rotulo' => 'Nada Consta', 'tom' => 'ok'],
                };
            }
            $nomes[] = ['nome' => $nome, 'papel' => $papel, 'tipo' => $tipo, 'alvo' => false, 'mascara' => $mascara, 'listas' => $listas];
        }

        return $nomes;
    }

    // ── Alvo, cadeia e tempo ────────────────────────────────────────────────────────────────────

    private function resumo(RelatorioPedido $pedido, array $l): string
    {
        if ($pedido->tipo_pessoa === 'PF') {
            $nascimento = $pedido->dados_identificacao['nascimento_iso'] ?? null;

            return empty($pedido->dados_identificacao['nascimento_confirmado']) || $nascimento === null
                ? 'A Receita não confirmou a identificação' : self::plural((int) \Carbon\Carbon::parse($nascimento)->diffInYears(now()), 'ano', 'anos');
        }
        $atividade = collect((array) ($l['dados']['cnaes'] ?? []))->firstWhere('principal', true)['descricao'] ?? null;
        $endereco = (array) ($l['dados']['endereco'] ?? []);

        return implode(', ', array_filter([$atividade, TextoComprovante::nome((string) ($endereco['municipio'] ?? '')), $endereco['uf'] ?? null]));
    }

    private function frase(array $resposta, array $l): string
    {
        $motivos = $resposta['motivos'];
        $total = count($l['linhas']);
        // Só faltaram tribunais: o que os outros disseram também é resposta.
        if (array_column($motivos, 'chave') === ['tribunais']) {
            return "{$motivos[0]['texto']}. Nas outras fontes, nada encontrado.";
        }
        if ($motivos === []) {
            return "Nenhuma das {$total} fontes consultadas trouxe apontamento.";
        }
        $resto = count($motivos) - 1;
        $fim = $resto > 0 ? ', e mais '.self::plural($resto, 'ponto', 'pontos').'.' : '.';

        return Str::limit($motivos[0]['texto'], 87 - mb_strlen($fim)).$fim;
    }

    private function cadeia(array $c): array
    {
        return [
            'pessoas' => array_map(fn (array $p) => ['mascara' => self::mascara($p['mascara'] ?? null), 'entrada' => TextoComprovante::data($p['entrada'] ?? null)] + $p, $c['pessoas']),
            'empresas' => array_map(fn (array $e) => ['cnpj' => (string) Documento::formatar($e['cnpj'])] + $e, $c['empresas']),
            'completa' => $c['completa'],
            'motivo' => $c['motivo'],
            'cortada' => $c['cortada'],
            'falhou' => (bool) $c['falhou'],
            'aviso' => CadeiaSocietaria::AVISO,
            'montada_em' => $c['consultado_em'],
        ];
    }

    private function empresas(array $dados): array
    {
        $b = $this->leitor->bloco($dados, 'participacao_societaria') ?? [];
        $ler = fn (string $campo, bool $encerrada) => array_map(fn ($p) => [
            'nome' => (string) ($p['razao_social'] ?? AchadosConhecer::VAZIO),
            'cnpj' => (string) (Documento::formatar((string) ($p['cnpj'] ?? '')) ?? ''),
            'qualificacao' => AchadosConhecer::texto($p['qualificacao_descricao'] ?? $p['qualificacao'] ?? null),
            'entrada' => TextoComprovante::data($p['data_entrada'] ?? null),
            'situacao' => AchadosConhecer::texto($p['situacao_cadastral'] ?? null),
            'encerrada' => $encerrada,
        ], array_values(array_filter((array) ($b[$campo] ?? []), 'is_array')));

        return array_merge($ler('participacoes', false), $ler('encerradas', true));
    }

    private function linhaDoTempo(RelatorioPedido $pedido, array $l, array $achados): array
    {
        $ano = fn (?string $data) => (int) substr(TextoComprovante::ordemData($data), 0, 4);
        $fatos = [[$ano($l['dados']['data_inicio_atividade'] ?? null), 'Empresa Aberta']];
        foreach ($l['cadeia']['pessoas'] ?? [] as $p) {
            $fatos[] = [$p['nivel'] === 1 ? $ano($p['entrada'] ?? null) : 0, 'Entra '.TextoComprovante::nome($p['nome'])];
        }
        foreach ($pedido->tipo_pessoa === 'PF' ? $this->empresas($l['dados']) : [] as $e) {
            $fatos[] = [$ano($e['entrada']), 'Entra na '.TextoComprovante::nome($e['nome'])];
        }
        $dividas = $doCadin = $processos = [];
        foreach ($achados as $a) {
            $campos = array_column($a['campos'], 1, 0);
            $quando = $a['tipo'] === 'divida' ? $ano($campos['Data'] ?? null) : 0;
            if ($quando > 0 && in_array('cadin_nacional', $a['motivos'], true)) {
                $doCadin[] = [$quando, preg_match('/fazenda nacional|pgfn|previd|fgts/i', $campos['Credor']) === 1];
            } elseif ($quando > 0) {
                $dividas[] = $quando;
            }
        }
        // O CADIN repete a dívida ativa que a PGFN já trouxe com data, com outro número e outro dia.
        $naPgfn = $dividas !== [];
        foreach ($doCadin as [$quando, $daUniao]) {
            if (! $naPgfn || ! $daUniao) {
                $dividas[] = $quando;
            }
        }
        foreach ($l['processos'] as $p) {
            $processos[$p['id']] ??= $ano(AchadosConhecer::inicio($p['r']));
        }
        foreach (array_count_values($dividas) as $quando => $n) {
            $fatos[] = [$quando, self::plural($n, 'Dívida Inscrita', 'Dívidas Inscritas')];
        }
        foreach (array_count_values($processos) as $quando => $n) {
            $fatos[] = [$quando, self::plural($n, 'Processo Novo', 'Processos Novos')];
        }
        $fatos[] = [(int) ($l['receita']['ano_obito'] ?? 0), 'Óbito Registrado'];

        // Sem data não entra na linha.
        $fatos = array_filter($fatos, fn (array $f) => $f[0] > 0);
        usort($fatos, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return array_map(fn (array $f) => ['ano' => $f[0], 'texto' => $f[1]], $fatos);
    }

    // ── Texto ───────────────────────────────────────────────────────────────────────────────────

    private static function plural(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }

    private static function mascara(?string $valor): ?string
    {
        $m = ParticipacaoSocietaria::normalizarMascara((string) $valor) ?? ParticipacaoSocietaria::mascara((string) $valor);

        return $m === null ? null : '***.'.substr($m, 3, 3).'.'.substr($m, 6, 3).'-**';
    }

    /**
     * A última passada em tudo o que sai: sem travessão nem ponto no meio, e CPF completo só o do
     * próprio pedido. Tribunal e órgão escrevem o CPF das partes no meio do texto.
     */
    private function limpar(mixed $v, RelatorioPedido $pedido): mixed
    {
        if (is_array($v)) {
            // Inscrição tem 11 dígitos como o CPF e pode passar no dígito verificador por acaso.
            return ($v[0] ?? null) === 'Inscrição' ? $v : array_map(fn ($x) => $this->limpar($x, $pedido), $v);
        }
        if (! is_string($v)) {
            return $v;
        }
        $e = '[\s\x{A0}]*';
        // Os CPFs primeiro: a troca do travessão mudaria o separador deles.
        $v = (string) preg_replace_callback("/(?<!\d)\d{3}({$e}[.]?{$e})\d{3}({$e}[.]?{$e})\d{3}{$e}[-–—.\/]?{$e}\d{2}(?!\d)/u", function (array $m) use ($pedido) {
            $digitos = (string) preg_replace('/\D/', '', $m[0]);
            // Escrito como CPF, com os mesmos separadores, vale mesmo com dígito errado.
            $escrito = $m[1] !== '' && $m[2] !== '' && str_contains($m[1], '.') === str_contains($m[2], '.');

            return $digitos === $pedido->documento || (! $escrito && ! Cpf::valido($digitos)) ? $m[0] : (string) self::mascara($digitos);
        }, $v);

        return (string) preg_replace('/\s*[·—]\s*/u', ', ', $v);
    }
}
