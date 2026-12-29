<?php

namespace App\Services\Relatorios\Conhecer;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\RelatorioPedido;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\ListasPublicasProvider;
use App\Services\Relatorios\CreditoRelatorio;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Rfb\ParticipacaoSocietaria;
use App\Support\Cpf;
use App\Support\Documento;
use App\Support\Ficha\FichaDaPessoa;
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
    private const PERGUNTAS = [
        'PJ' => ['identidade' => 'A Empresa Existe?', 'vinculos' => 'Quem Manda Nela?', 'dividas' => 'Deve Para Alguém?',
            'processos' => 'Está Sendo Processada?', 'trabalhista' => 'Deve a Funcionários?', 'integridade' => 'Tem Sanção ou Político?'],
        'PF' => ['identidade' => 'O CPF Está Regular?', 'vinculos' => 'Tem Empresas?', 'dividas' => 'Deve Para Alguém?',
            'processos' => 'Está Sendo Processada?', 'trabalhista' => 'Deve a Funcionários?', 'integridade' => 'Tem Sanção ou É Político?'],
    ];

    /** Tom do sistema (motivos, achados e fontes) => tom da parte, do pior para o melhor. */
    private const TOM_DA_PARTE = ['restricao' => 'parar', 'alerta' => 'conferir', 'neutro' => 'sem', 'ok' => 'ok'];

    /** Parte dos motivos que não são de uma fonte. */
    private const PARTE_DO_MOTIVO = ['cadastro' => 'identidade', 'razao' => 'identidade', 'cadeia' => 'vinculos', 'falencia' => 'processos', 'socios' => 'integridade'];

    /** Buscas que toda análise promete: sem nenhuma fonte, entram como não consultadas. */
    private const BUSCAS = ['dividas' => 'Busca de Dívidas', 'processos' => 'Busca de Processos nos Tribunais', 'trabalhista' => 'Busca de Dívida Trabalhista'];

    /** Base privada: só serve para chegar à Receita, não responde pergunta nenhuma. */
    private const INSTRUMENTOS = ['investigativa_cpf', 'busca_cpf_por_nome'];

    private const LISTAS = ['pep' => 'pep_cgu', 'ofac' => 'ofac_sancoes', 'onu' => 'onu_sancoes', 'icij' => 'icij_offshore_leaks',
        'ue' => 'ue_sancoes', 'uk' => 'uk_sancoes'];

    private const VAZIO = 'Não Informado';

    private const RESPONDEU = [LeitorResultados::NEGATIVA, LeitorResultados::POSITIVA];

    /** O que fazer com cada achado: título e texto. */
    private const TAREFAS = [
        'cadastro' => ['Conferir o Cadastro', 'Veja a situação no site da Receita antes de seguir.'],
        'cadeia' => ['Pedir o Contrato Social', 'Confirme quem são os donos e a participação de cada um.'],
        'divida' => ['Pedir o Comprovante da Dívida', 'Pode já ter sido paga ou parcelada: peça o recibo ou o acordo.'],
        'processo' => ['Ver o Processo', 'Peça a certidão do processo e mostre a um advogado.'],
        'nome' => ['Comparar o Nome', 'Compare nascimento e país para saber se é a mesma pessoa.'],
        'cargo' => ['Perguntar Sobre o Cargo Público', 'Confirme o cargo e o período com a pessoa.'],
        'sancao' => ['Conferir a Sanção', 'Veja no órgão o alcance e a data final.'],
    ];

    public function __construct(
        private LeitorResultados $leitor,
        private ComposicaoConhecer $composicao,
        private RespostaConhecer $regra,
        private FonteRegistry $registry,
        private CreditoRelatorio $credito,
    ) {}

    /** @return array{codigo: string, rotulo: string, motivos: list<array{chave: string, tom: string, texto: string}>, semaforo: string} */
    public function resposta(RelatorioPedido $pedido): array
    {
        return $this->limpar($this->ler($pedido)['resposta'], $pedido);
    }

    /** @return array<string, mixed> ver "Dados do resultado" em docs/produtos/relatorios/r1-pessoa-empresa.md */
    public function montar(RelatorioPedido $pedido): array
    {
        $l = $this->ler($pedido);
        $achados = $this->achados($pedido, $l);
        $resposta = $l['resposta'];
        $comCredito = (bool) data_get($pedido->composicao, 'opcoes.credito', false);

        return $this->limpar([
            'pergunta' => $pedido->pergunta(),
            'alvo' => ['nome' => $l['nome'], 'documento' => $pedido->documentoFormatado(), 'tipo_pessoa' => $pedido->tipo_pessoa, 'resumo' => $this->resumo($pedido, $l)],
            'resposta' => ['codigo' => $resposta['codigo'], 'rotulo' => $resposta['rotulo'], 'frase' => $this->frase($resposta, count($l['linhas'])), 'motivos' => $resposta['motivos']],
            'partes' => $this->partes($pedido, $l, $achados),
            'tarefas' => $this->tarefas($resposta['motivos'], $achados),
            'achados' => array_map(fn (array $a) => array_diff_key($a, ['motivos' => 0, 'tarefa' => 0]), $achados),
            'fontes' => $this->fontes($pedido, $l),
            'cadeia' => $pedido->tipo_pessoa === 'PJ' ? $this->cadeia($l['cadeia']) : null,
            'empresas' => $pedido->tipo_pessoa === 'PF' ? $this->empresas($l['dados']) : [],
            'linha_do_tempo' => $this->linhaDoTempo($pedido, $l, $achados),
            'credito' => $comCredito ? $this->credito->ler($l['dados'], $pedido->tipo_pessoa)
                + ['devolvido' => data_get($pedido->composicao, 'estornos_parciais.credito')] : null,
            'decisao' => data_get($pedido->composicao, 'decisao'),
            'totais' => ['responderam' => count(array_filter($l['linhas'], self::respondeu(...))), 'total' => count($l['linhas'])],
        ], $pedido);
    }

    // ── Leitura ─────────────────────────────────────────────────────────────────────────────────

    private function ler(RelatorioPedido $pedido): array
    {
        $pj = $pedido->tipo_pessoa === 'PJ';
        $comp = (array) $pedido->composicao;
        $ident = (array) $pedido->dados_identificacao;
        $dados = GerarRelatorioJob::dadosDosLotes($pedido->todosLotes());
        foreach ((array) ($comp['listas'] ?? []) as $chave => $valor) {
            $dados[$chave] = str_starts_with((string) $chave, '_') ? array_replace((array) ($dados[$chave] ?? []), (array) $valor) : $valor;
        }

        $receita = $pj ? $dados : ($this->leitor->bloco($dados, 'cadastro_pf') ?? []);
        $situacao = $ident['situacao'] ?? $receita['situacao_cadastral'] ?? ($pj ? null : ($receita['status'] ?? null));
        $falecido = (bool) ($ident['falecido'] ?? $receita['falecido'] ?? false);
        $cadastro = RespostaConhecer::cadastro($pedido->tipo_pessoa, is_scalar($situacao) ? (string) $situacao : null);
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
        ]);

        return compact('dados', 'receita', 'situacao', 'falecido', 'cadastro', 'nome', 'linhas', 'processos', 'cadeia', 'socios', 'resposta');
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
            $motivo = $dados['_fontes_excluidas'][$chave]['detalhe'] ?? null;

            if ($situacao === LeitorResultados::NAO_RESPONDEU && $this->leitor->erroDe($dados, $chave) === null) {
                $motivo = match (true) {
                    in_array($chave, $foraDoAr, true) => 'A fonte estava fora do ar no momento do pedido.',
                    // Sem data de nascimento a Receita nem foi consultada.
                    $chave === 'cadastro_pf' && empty($pedido->dados_identificacao['confirmacoes']) => 'Falta a data de nascimento para consultar a Receita.',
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
            $faltam = (int) data_get($comp, "paginacao.{$chave}.restantes", 0);

            $linhas[$chave] = ['chave' => $chave, 'rotulo' => $chave === 'cadastro' ? 'Cadastro na Receita Federal' : NomeFonte::de($chave), 'grupo' => $this->leitor->grupoDe($chave),
                'parte' => $this->composicao->parteDe($chave), 'situacao' => $situacao, 'confirmado' => RespostaConhecer::confirmado($chave, $bloco),
                'bloco' => $chave === 'cadastro' ? [] : $bloco, 'motivo' => $motivo ?? ($faltam > 0 ? "A busca leu parte da lista: faltam {$faltam} páginas." : null)];
        }

        foreach (self::BUSCAS as $parte => $rotulo) {
            // A certidão do TCU e o crédito não substituem a busca nos tribunais e nas dívidas.
            $tem = array_filter($linhas, fn (array $x) => $x['parte'] === $parte && $x['grupo'] !== 'outros');
            if ($tem === []) {
                $linhas['busca_'.$parte] = ['chave' => 'busca_'.$parte, 'rotulo' => $rotulo, 'grupo' => $parte, 'parte' => $parte,
                    'situacao' => LeitorResultados::NAO_CONSULTADA, 'confirmado' => false, 'bloco' => [],
                    'motivo' => $parte === 'processos' && (array) $pedido->ufs === [] ? 'Não há estado conhecido para procurar processos.' : 'Nenhuma fonte desta busca estava no ar no momento do pedido.'];
            }
        }

        return $linhas;
    }

    /**
     * Os processos achados, com o lado que o tribunal escreveu. O mesmo número em dois sistemas é um
     * processo só, e lados diferentes não dizem nenhum.
     *
     * Falência ou recuperação: classe do processo, com a pessoa cobrada ou sem lado legível. Quem pede a
     * falência de outro não conta.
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
                $numero = self::texto($r['processo'] ?? $r['numero'] ?? $r['numero_processo'] ?? $r['numero_cnj'] ?? null);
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
            $classe = Str::ascii((string) self::texto($p['r']['classe'] ?? null));

            return $p + ['lado' => $lado, 'falencia' => $lado !== 'autora' && preg_match('/falenc|recuperacao\s+(extra)?judicial/i', $classe) === 1];
        }, $saida);
    }

    private static function respondeu(array $linha): bool
    {
        return in_array($linha['situacao'], self::RESPONDEU, true);
    }

    // ── Achados ─────────────────────────────────────────────────────────────────────────────────

    /** Do mais grave ao mais leve. `motivos` liga o achado à tarefa e não sai no resultado. */
    private function achados(RelatorioPedido $pedido, array $l): array
    {
        $tons = [];
        foreach ($l['resposta']['motivos'] as $m) {
            // Os motivos vêm do pior para o melhor: o primeiro de cada chave manda.
            $tons[$m['chave']] ??= $m['tom'];
        }
        $achados = array_merge($this->doCadastro($pedido, $l, $tons), $this->dosProcessos($l['processos']));

        foreach ($l['linhas'] as $chave => $linha) {
            if (! in_array($tons[$chave] ?? null, ['restricao', 'alerta'], true) || $linha['grupo'] === 'processos' || in_array($chave, ['cadastro', 'cadastro_pf'], true)) {
                continue;
            }
            array_push($achados, ...$this->daFonte($linha, $tons[$chave], $l));
        }
        foreach ($l['socios']['achados'] as $i => $s) {
            $achados[] = $this->daLista('socio:'.$i, $s['lista'], $s['nome'], (array) $s['dados'], $s['score'] ?? null, $s['versao'] ?? null, 'socios');
        }

        $ordem = array_flip(array_keys(self::TOM_DA_PARTE));
        usort($achados, fn (array $a, array $b) => $ordem[$a['tom']] <=> $ordem[$b['tom']]);

        return $achados;
    }

    private function doCadastro(RelatorioPedido $pedido, array $l, array $tons): array
    {
        $achados = [];
        if (in_array($tons['cadastro'] ?? null, ['restricao', 'alerta'], true)) {
            $achados[] = $this->achado('cadastro', 'cadastro', $this->respostaDoCadastro($pedido, $l), 'Situação na Receita Federal', $tons['cadastro'], [
                'Situação' => $this->respostaDoCadastro($pedido, $l),
                'Motivo' => $pedido->tipo_pessoa === 'PJ' ? ($l['dados']['motivo_situacao_cadastral'] ?? null) : null,
                $pedido->tipo_pessoa === 'PJ' ? 'Abertura' : 'Ano do Óbito' => $pedido->tipo_pessoa === 'PJ'
                    ? TextoComprovante::data($l['dados']['data_inicio_atividade'] ?? null) : ($l['receita']['ano_obito'] ?? null),
            ], ['cadastro']);
        }
        if (isset($tons['razao'])) {
            $achados[] = $this->achado('razao', 'cadastro', 'Nome Indica Falência ou Recuperação', $l['nome'], $tons['razao'], ['Razão Social' => $l['nome']], ['razao']);
        }
        if (isset($tons['cadeia'])) {
            $achados[] = $this->achado('cadeia', 'cadastro', 'Falta Confirmar os Sócios', (string) $l['cadeia']['motivo'], $tons['cadeia'],
                ['Motivo' => $l['cadeia']['motivo'], 'Pessoas Encontradas' => count($l['cadeia']['pessoas'])], ['cadeia'], 'cadeia');
        }

        return $achados;
    }

    /** Quem está sendo cobrado primeiro; depois sem lado; por último o que a própria pessoa abriu. */
    private function dosProcessos(array $processos): array
    {
        $peso = fn (array $p) => ['cobrada' => 0, '' => 1, 'autora' => 2][(string) $p['lado']];
        usort($processos, fn (array $a, array $b) => $peso($a) <=> $peso($b));

        return array_map(function (array $p) {
            $r = $p['r'];
            $cobranca = FichaDaPessoa::alcanca(['classe' => self::texto($r['classe'] ?? null)]);
            $valor = TextoComprovante::reais(self::texto($r['valor_acao'] ?? $r['valor_causa'] ?? $r['valor'] ?? null));
            $inicio = self::inicio($r);
            $movimento = $r['ultima_movimentacao'] ?? null;

            return $this->achado($p['chave'], 'processo', match ($p['lado']) {
                'cobrada' => $cobranca ? 'Está Sendo Cobrada' : 'Está Sendo Processada',
                'autora' => $cobranca ? 'Está Cobrando' : 'Está Processando',
                default => 'Processo Encontrado',
            }, implode(', ', array_filter([self::texto($r['classe'] ?? null), $valor, NomeFonte::de($p['fonte'])])),
                $p['lado'] === 'cobrada' || $p['falencia'] ? 'alerta' : 'neutro', [
                    'Número' => $p['numero'],
                    'Valor' => $valor,
                    'Assunto' => $r['assunto'] ?? null,
                    'Classe' => $r['classe'] ?? null,
                    'Vara' => $r['vara'] ?? $r['orgao_julgador'] ?? $r['foro'] ?? null,
                    'Início' => $inicio,
                    'Situação' => $r['situacao'] ?? null,
                    'Juiz' => $r['juiz'] ?? $r['relator'] ?? null,
                    'Partes' => $r['partes'] ?? $r['parte_consultada'] ?? null,
                    'Última Movimentação' => is_array($movimento) ? array_filter($movimento, 'is_scalar') : $movimento,
                ], [$p['fonte'], ...($p['falencia'] ? ['falencia'] : [])]);
        }, $processos);
    }

    private function daFonte(array $linha, string $tom, array $l): array
    {
        ['chave' => $chave, 'bloco' => $b, 'rotulo' => $rotulo] = $linha;
        $registros = array_values(array_filter((array) ($b['registros'] ?? []), 'is_array')) ?: [[]];
        $lista = array_search($chave, self::LISTAS, true);

        if ($lista !== false) {
            return array_map(fn (array $r, int $i) => $this->daLista("{$chave}:{$i}", $lista, $l['nome'], $r, $r['search_score'] ?? $r['score'] ?? null,
                $this->versao($chave, $b, []), $chave), $registros, array_keys($registros));
        }
        if ($linha['parte'] === 'dividas') {
            return $this->dividas($linha, $registros, $tom);
        }
        if ($linha['parte'] === 'trabalhista') {
            return [$this->achado($chave, 'divida', 'Dívida Trabalhista', $rotulo, $tom, ['Fonte' => $rotulo, 'Certidão' => $b['certidao_codigo'] ?? null,
                'Emissão' => TextoComprovante::data($b['emissao_data'] ?? null), 'Válida Até' => TextoComprovante::data($b['data_validade'] ?? null)], [$chave])];
        }

        $tipo = $linha['parte'] === 'processos' ? 'processo' : 'sancao';
        $fonte = $this->registry->get($chave);
        $colunas = $fonte !== null && method_exists($fonte, 'colunasComprovante') ? $fonte->colunasComprovante() : [];

        return array_map(fn (array $r, int $i) => $this->achado("{$chave}:{$i}", $tipo, match (true) {
            $tipo === 'processo' => 'Processo no TCU',
            $tom === 'restricao' => 'Consta na Lista',
            default => 'Registro Para Conferir',
        }, $rotulo, $tom, array_combine(
            array_map(self::titulo(...), array_values($colunas)),
            array_map(fn (string $campo) => $r[$campo] ?? null, array_keys($colunas)),
        ), [$chave]), $registros, array_keys($registros));
    }

    private function dividas(array $linha, array $registros, string $tom): array
    {
        $achados = [];
        foreach ($registros as $r) {
            // Na PGFN cada natureza traz as inscrições; no CADIN o registro já é a dívida.
            foreach (array_filter((array) ($r['debitos'] ?? []), 'is_array') ?: [[]] as $d) {
                $b = $linha['bloco'];
                $valor = TextoComprovante::reais(self::texto($d['valor_divida'] ?? $r['valor'] ?? $r['total'] ?? $b['total_divida'] ?? $b['valor_total'] ?? null));
                $credor = $linha['chave'] === 'pgfn_devedores' ? 'União, Dívida Ativa (PGFN)' : ($r['origem'] ?? null);
                $achados[] = $this->achado($linha['chave'].':'.count($achados), 'divida', $valor !== null ? "Dívida de {$valor}" : 'Dívida Registrada',
                    (string) self::texto($credor ?? $linha['rotulo']), $tom, [
                        'Credor' => $credor,
                        'Valor' => $valor,
                        'Data' => TextoComprovante::data($d['data_inscricao'] ?? $r['data_informacao'] ?? null),
                        'Natureza' => $r['descricao'] ?? null,
                        'Situação' => $d['situacao'] ?? $r['situacao'] ?? null,
                        'Inscrição' => $d['inscricao'] ?? $r['inscricao'] ?? null,
                    ], [$linha['chave']]);
            }
        }

        return $achados;
    }

    /** Achado em lista por nome: traz o que permite comparar e nunca afirma que é a pessoa. Cargo público é neutro. */
    private function daLista(string $chave, string $lista, string $pesquisado, array $d, mixed $score, ?string $versao, string $motivo): array
    {
        $texto = fn (string ...$campos) => array_reduce($campos, fn (?string $v, string $c) => $v ?? self::texto($d[$c] ?? null));
        $versao = TextoComprovante::data($versao) ?? $versao;
        $fonte = NomeFonte::de(self::LISTAS[$lista]);

        if ($lista === 'pep') {
            return $this->achado($chave, 'nome', 'Cargo Público', implode(', ', array_filter([$pesquisado, $texto('funcao'), $texto('orgao')])), 'neutro', [
                'Nome Pesquisado' => $pesquisado, 'Nome na Lista' => $texto('nome'), 'Função' => $texto('funcao'), 'Órgão' => $texto('orgao'),
                'Início' => $texto('inicio'), 'Fim' => $texto('fim'), 'Fim da Carência' => $texto('fim_carencia'), 'Versão da Lista' => $versao,
            ], [$motivo], 'cargo');
        }

        $observacoes = $texto('remarks', 'comments1') ?? '';
        $nome = implode(' ', array_filter(array_map(fn ($c) => self::texto($d[$c] ?? null), ['first_name', 'second_name', 'third_name', 'fourth_name'])));

        return $this->achado($chave, 'nome', 'Nome Parecido', "{$pesquisado}, {$fonte}", 'alerta', [
            'Nome Pesquisado' => $pesquisado,
            'Nome na Lista' => $texto('name', 'nome_principal', 'nome', 'descricao') ?? $nome,
            'Nascimento' => $texto('data_nascimento', 'nascimento', 'date_of_birth') ?? (preg_match('/\bDOB:?\s*([^;]+)/i', $observacoes, $m) === 1 ? trim($m[1], ' .') : null),
            'País' => $texto('nationality', 'endereco_pais', 'pais', 'address'),
        ] + array_filter([
            'Nome Que Casou' => $texto('nome_casado'),
            'Semelhança' => is_numeric($score) ? round((float) $score).'%' : null,
            'Outros Nomes' => $texto('aliases', 'apelidos', 'alias'),
            'Programa' => $texto('program', 'programa'),
            'Medidas' => $texto('medidas'),
            'Referência' => $texto('reference_number', 'referencia'),
            'Incluído em' => TextoComprovante::data($texto('listed_on', 'data_inclusao')),
            'Versão da Lista' => $versao,
        ], filled(...)), [$motivo]);
    }

    /** @param  array<string, mixed>  $campos  rótulo => valor; o que não veio sai "Não Informado" */
    private function achado(string $chave, string $tipo, string $titulo, string $detalhe, string $tom, array $campos, array $motivos, ?string $tarefa = null): array
    {
        return ['chave' => $chave, 'tipo' => $tipo, 'titulo' => $titulo, 'detalhe' => $detalhe, 'tom' => $tom,
            'campos' => array_map(fn (string $rotulo, mixed $v) => [$rotulo, self::texto($v) ?? self::VAZIO], array_keys($campos), array_values($campos)),
            'motivos' => $motivos, 'tarefa' => $tarefa ?? $tipo];
    }

    // ── Partes, tarefas e fontes ────────────────────────────────────────────────────────────────

    private function partes(RelatorioPedido $pedido, array $l, array $achados): array
    {
        $tons = [];
        foreach ($l['resposta']['motivos'] as $m) {
            $tons[$this->parteDoMotivo($m['chave'], $l)] ??= self::TOM_DA_PARTE[$m['tom']];
        }
        $partes = [];
        foreach (self::PERGUNTAS[$pedido->tipo_pessoa] as $parte => $pergunta) {
            $linhas = array_filter($l['linhas'], fn (array $x) => $x['parte'] === $parte);
            $tom = $parte === 'vinculos' && ($l['cadeia']['falhou'] ?? false) ? 'sem' : ($tons[$parte] ?? 'ok');
            $partes[] = ['chave' => $parte, 'pergunta' => $pergunta, 'tom' => $tom, 'fontes' => array_keys($linhas),
                'resposta' => $tom === 'sem' ? $this->semResposta($parte, $linhas) : match ($parte) {
                    // Cadastro regular com motivo: o que pesa é o nome da empresa.
                    'identidade' => $tom !== 'ok' && $l['cadastro'] === 'regular' && ! $l['falecido'] ? 'Ativa, Confira o Nome' : $this->respostaDoCadastro($pedido, $l),
                    'vinculos' => $this->respostaDosVinculos($pedido, $l),
                    'dividas' => $tom === 'ok' ? 'Nada Consta' : $this->respostaDasDividas($l),
                    'processos' => $tom === 'ok' ? 'Nada Consta' : $this->respostaDosProcessos($l['processos']),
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
        $doTema = array_filter($linhas, fn (array $x) => $parte !== 'processos' || $x['chave'] !== 'tcu_cnp') ?: $linhas;
        $abertas = array_filter($doTema, fn (array $x) => ! self::respondeu($x));
        $n = count($abertas);

        return match (true) {
            $parte === 'vinculos' && $linhas === [] => 'Sem Resposta',
            $n === 0 => $parte === 'integridade' ? 'Falta Procurar os Sócios' : 'Falta 1 Resposta',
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
            ? (int) TextoComprovante::centavos(self::texto($x['bloco']['total_divida'] ?? $x['bloco']['valor_total'] ?? null)) : 0,
            array_values(array_intersect_key($l['linhas'], ['pgfn_devedores' => 0, 'cadin_nacional' => 0]))));

        return $maior > 0 ? 'Sim, '.TextoComprovante::reais($maior / 100) : 'Sim, Consta Dívida';
    }

    private function respostaDosProcessos(array $processos): string
    {
        $contra = count(array_unique(array_column(array_filter($processos, fn (array $p) => $p['lado'] === 'cobrada'), 'id')));
        $todos = count(array_unique(array_column($processos, 'id')));

        return match (true) {
            $contra > 0 => 'Sim, '.self::plural($contra, 'Vez', 'Vezes'),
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
            isset($tarefas['nome']) => self::plural($tarefas['nome'], 'Nome Parecido', 'Nomes Parecidos'),
            default => 'Cargo Público',
        };
    }

    /** Uma por motivo, na ordem de gravidade; o que não respondeu vira uma tarefa só. */
    private function tarefas(array $motivos, array $achados): array
    {
        $faltam = array_values(array_filter($motivos, fn (array $m) => $m['tom'] === 'neutro'));
        $tarefas = [];
        foreach ($motivos as $m) {
            $dele = array_values(array_filter($achados, fn (array $a) => in_array($m['chave'], $a['motivos'], true)));
            // Dois motivos no mesmo achado (a fonte e a falência) são uma tarefa só.
            if ($m['tom'] === 'neutro' || $dele === [] || in_array($dele[0]['chave'], array_column($tarefas, 'alvo'), true)) {
                continue;
            }
            [$titulo, $texto] = self::TAREFAS[$dele[0]['tarefa']];
            $tarefas[] = ['chave' => $m['chave'], 'titulo' => $titulo, 'texto' => "{$m['texto']}. {$texto}", 'alvo' => $dele[0]['chave']];
        }
        if ($faltam !== []) {
            $n = count($faltam);
            $falta = ['chave' => 'falta', 'titulo' => 'Completar o Que Faltou', 'alvo' => null,
                'texto' => $faltam[0]['texto'].($n > 1 ? ', e mais '.self::plural($n - 1, 'ponto', 'pontos') : '').'. Sem resposta não quer dizer nada consta.'];
            // Lugar garantido entre as cinco: a falta de resposta não some atrás dos achados.
            $tarefas = [...array_slice($tarefas, 0, 4), $falta];
        }

        return array_slice($tarefas, 0, 5);
    }

    private function fontes(RelatorioPedido $pedido, array $l): array
    {
        $tons = array_column(array_reverse($l['resposta']['motivos']), 'tom', 'chave');
        $versoes = (array) data_get($pedido->composicao, 'listas_versoes', []);
        $fontes = [];
        foreach ($l['linhas'] as $chave => $x) {
            $cadastral = in_array($chave, ['cadastro', 'cadastro_pf'], true);
            $lista = array_search($chave, self::LISTAS, true);
            $site = config('listas_publicas.sites.'.($chave === 'sit_trabalho_escravo' ? 'mte_escravo' : $lista));
            $fontes[] = [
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
                    $chave === 'pep_cgu' => 'Cargo Público',
                    $lista !== false => 'Nome Parecido',
                    isset($tons[$chave]) => 'Consta',
                    default => 'Respondeu',
                },
                'tom' => match (true) {
                    ! self::respondeu($x), $chave === 'pep_cgu' && isset($tons[$chave]) => 'neutro',
                    default => $tons[$cadastral ? 'cadastro' : $chave] ?? 'ok',
                },
                'em' => $this->leitor->metaDe($l['dados'], $chave)['em'] ?? null,
                'versao' => $this->versao($chave, $x['bloco'], $versoes),
                'site' => is_string($site) ? $site : null,
                'comprovante' => $this->leitor->comprovante($l['dados'], $chave) !== null,
                'motivo' => $x['motivo'],
            ];
        }
        usort($fontes, fn (array $a, array $b) => self::respondeu($a) <=> self::respondeu($b));

        return $fontes;
    }

    /** A versão da lista que respondeu; a da nossa carga só quando foi ela a consultada, não a revenda. */
    private function versao(string $chave, array $bloco, array $versoes): ?string
    {
        $fonte = $this->registry->get($chave);
        $lista = $fonte?->provider() === ListasPublicasProvider::NOME ? (ListasPublicasProvider::LISTA_POR_SLUG[$fonte->slug()] ?? '') : '';

        return self::texto($bloco['versao'] ?? $bloco['competencia'] ?? $bloco['posicao'] ?? $versoes[$lista] ?? null);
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

    private function frase(array $resposta, int $total): string
    {
        $motivos = $resposta['motivos'];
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
            'nome' => (string) ($p['razao_social'] ?? self::VAZIO),
            'cnpj' => (string) (Documento::formatar((string) ($p['cnpj'] ?? '')) ?? ''),
            'qualificacao' => self::texto($p['qualificacao_descricao'] ?? $p['qualificacao'] ?? null),
            'entrada' => TextoComprovante::data($p['data_entrada'] ?? null),
            'situacao' => self::texto($p['situacao_cadastral'] ?? null),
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
        $dividas = $processos = [];
        foreach ($achados as $a) {
            if ($a['tipo'] === 'divida') {
                $dividas[] = $ano(array_column($a['campos'], 1, 0)['Data'] ?? null);
            }
        }
        foreach ($l['processos'] as $p) {
            $processos[$p['id']] ??= $ano(self::inicio($p['r']));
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

    private static function inicio(array $r): ?string
    {
        return TextoComprovante::data(self::texto($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? $r['distribuido_em'] ?? $r['recebido_em'] ?? null));
    }

    private static function texto(mixed $v): ?string
    {
        $v = is_array($v) ? implode(', ', array_filter(array_map(self::texto(...), $v), filled(...))) : (is_scalar($v) ? trim((string) $v) : '');

        return $v !== '' ? $v : null;
    }

    private static function plural(int $n, string $um, string $varios): string
    {
        return $n.' '.($n === 1 ? $um : $varios);
    }

    /** "Órgão sancionador" → "Órgão Sancionador"; ligação minúscula e sigla intacta. */
    private static function titulo(string $rotulo): string
    {
        return (string) preg_replace_callback('/(?<!^)\b(de|da|do|das|dos|e|em|no|na|a|o|pelo|pela)\b(*SKIP)(*F)|\b\p{Ll}/u', fn ($m) => mb_strtoupper($m[0]), $rotulo);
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
        $v = (string) preg_replace('/\s*[·—]\s*/u', ', ', $v);

        return (string) preg_replace_callback('/(?<!\d)\d{3}([. ]?)\d{3}\1\d{3}[-. \/]?\d{2}(?!\d)/', function (array $m) use ($pedido) {
            $digitos = (string) preg_replace('/\D/', '', $m[0]);

            return $digitos === $pedido->documento || ($m[1] === '' && ! Cpf::valido($digitos)) ? $m[0] : (string) self::mascara($digitos);
        }, $v);
    }
}
