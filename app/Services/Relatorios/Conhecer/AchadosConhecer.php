<?php

namespace App\Services\Relatorios\Conhecer;

use App\Models\RelatorioPedido;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Providers\ListasPublicasProvider;
use App\Support\Ficha\FichaDaPessoa;
use App\Support\NomeFonte;
use App\Support\Pdf\TextoComprovante;

/** Os achados do Conhecer: cadastro, processos, dívidas, sanções e nomes parecidos, cada um com os campos para conferir. */
class AchadosConhecer
{
    /** Lista da base local ou da revenda => fonte. */
    public const LISTAS = ['pep' => 'pep_cgu', 'ofac' => 'ofac_sancoes', 'onu' => 'onu_sancoes', 'icij' => 'icij_offshore_leaks',
        'ue' => 'ue_sancoes', 'uk' => 'uk_sancoes'];

    public const VAZIO = 'Não Informado';

    public function __construct(private FonteRegistry $registry) {}

    /**
     * Do mais grave ao mais leve. `motivos` e `tarefa` ligam o achado à tarefa e não saem no resultado.
     *
     * @param  array<string, mixed>  $l  a leitura de {@see ResultadoConhecer}
     * @param  string  $cadastro  a resposta do cadastro, já em texto
     */
    public function montar(RelatorioPedido $pedido, array $l, string $cadastro): array
    {
        $tons = [];
        foreach ($l['resposta']['motivos'] as $m) {
            // Os motivos vêm do pior para o melhor: o primeiro de cada chave manda.
            foreach ($m['fontes'] ?? [$m['chave']] as $chave) {
                $tons[$chave] ??= $m['tom'];
            }
        }
        $achados = array_merge($this->doCadastro($pedido, $l, $tons, $cadastro), $this->dosProcessos($l['processos']));

        foreach ($l['linhas'] as $chave => $linha) {
            if (! in_array($tons[$chave] ?? null, ['restricao', 'alerta'], true) || $linha['grupo'] === 'processos' || in_array($chave, ['cadastro', 'cadastro_pf'], true)) {
                continue;
            }
            array_push($achados, ...$this->daFonte($linha, $tons[$chave], $l));
        }
        foreach ($l['socios']['achados'] as $i => $s) {
            $achados[] = $this->daLista('socio:'.$i, $s['lista'], $s['nome'], (array) $s['dados'], $s['score'] ?? null, $s['versao'] ?? null, 'socios');
        }

        $ordem = array_flip(['restricao', 'alerta', 'neutro']);
        usort($achados, fn (array $a, array $b) => $ordem[$a['tom']] <=> $ordem[$b['tom']]);

        return $achados;
    }

    private function doCadastro(RelatorioPedido $pedido, array $l, array $tons, string $cadastro): array
    {
        $achados = [];
        if (in_array($tons['cadastro'] ?? null, ['restricao', 'alerta'], true)) {
            $achados[] = $this->achado('cadastro', 'cadastro', $cadastro, 'Situação na Receita Federal', $tons['cadastro'], [
                'Situação' => $cadastro,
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
            }, implode(', ', array_filter([self::texto($r['classe'] ?? null), $valor, NomeFonte::curto($p['fonte'])])),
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
                ], [$p['fonte'], ...($p['falencia'] ? ['falencia'] : [])]) + ['lado' => $p['lado']];
        }, $processos);
    }

    private function daFonte(array $linha, string $tom, array $l): array
    {
        ['chave' => $chave, 'bloco' => $b, 'rotulo' => $rotulo] = $linha;
        $registros = array_values(array_filter((array) ($b['registros'] ?? []), 'is_array')) ?: [[]];
        $lista = array_search($chave, self::LISTAS, true);

        if ($lista !== false) {
            return array_map(fn (array $r, int $i) => $this->daLista("{$chave}:{$i}", $lista, $l['nome'], $r, $r['search_score'] ?? $r['score'] ?? null,
                $this->versao($chave, $b, [], $this->naBaseLocal($chave)), $chave), $registros, array_keys($registros));
        }
        if ($linha['parte'] === 'dividas') {
            return $this->dividas($linha, $registros, $tom);
        }
        if ($linha['parte'] === 'trabalhista') {
            return [$this->achado($chave, 'divida', 'Dívida Trabalhista', $rotulo, $tom, ['Fonte' => $rotulo, 'Certidão' => $b['certidao_codigo'] ?? null,
                'Emissão' => TextoComprovante::data($b['emissao_data'] ?? null), 'Válida Até' => TextoComprovante::data($b['data_validade'] ?? null)], [$chave], 'trabalhista')];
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
        $versao = self::versaoLegivel($versao);
        $fonte = NomeFonte::curto(self::LISTAS[$lista]);

        if ($lista === 'pep') {
            return $this->achado($chave, 'nome', 'Possível Cargo Público', implode(', ', array_filter([$pesquisado, $texto('funcao'), $texto('orgao')])), 'neutro', [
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

    /** A versão da lista que respondeu; a da nossa carga só quando foi ela a consultada, não a revenda. */
    public function versao(string $chave, array $bloco, array $versoes, bool $nossa): ?string
    {
        $lista = $nossa ? (ListasPublicasProvider::LISTA_POR_SLUG[$this->registry->get($chave)->slug()] ?? '') : '';

        return self::texto($bloco['versao'] ?? $bloco['competencia'] ?? $bloco['posicao'] ?? $versoes[$lista] ?? null);
    }

    /**
     * Fomos nós que procuramos, na lista baixada do órgão? Na revenda a busca é de outro. `$provedor` é o gravado
     * com a busca; pedido antigo não tem, e aí vale a configuração de hoje.
     */
    public function naBaseLocal(string $chave, ?string $provedor = null): bool
    {
        return ($provedor ?? $this->registry->get($chave)?->provider()) === ListasPublicasProvider::NOME;
    }

    /** Dia inteiro ou só mês e ano, sempre com o dia primeiro. */
    public static function versaoLegivel(?string $versao): ?string
    {
        return TextoComprovante::data($versao) ?? (preg_match('/^(\d{4})-(\d{2})$/', (string) $versao, $m) === 1 ? "{$m[2]}/{$m[1]}" : $versao);
    }

    public static function inicio(array $r): ?string
    {
        return TextoComprovante::data(self::texto($r['distribuicao'] ?? $r['data_distribuicao'] ?? $r['data_autuacao'] ?? $r['distribuido_em'] ?? $r['recebido_em'] ?? null));
    }

    public static function texto(mixed $v): ?string
    {
        $v = is_array($v) ? implode(', ', array_filter(array_map(self::texto(...), $v), filled(...))) : (is_scalar($v) ? trim((string) $v) : '');

        return $v !== '' ? $v : null;
    }

    /** "Órgão sancionador" → "Órgão Sancionador"; ligação minúscula e sigla intacta. */
    private static function titulo(string $rotulo): string
    {
        return (string) preg_replace_callback('/(?<!^)\b(de|da|do|das|dos|e|em|no|na|a|o|pelo|pela)\b(*SKIP)(*F)|\b\p{Ll}/u', fn ($m) => mb_strtoupper($m[0]), $rotulo);
    }
}
