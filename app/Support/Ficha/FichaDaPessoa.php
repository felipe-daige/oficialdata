<?php

namespace App\Support\Ficha;

use App\Models\FichaPedido;
use App\Models\FichaPessoa;
use App\Models\FichaPessoaPedido;
use App\Models\User;
use App\Services\Ficha\PedidoFichaService;
use App\Services\Relatorios\LeitorResultados;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;

/**
 * Leitura da página Pessoas da Ficha (docs/superpowers/specs/2026-12-15-pessoas-pagina-design.md, local): a lista dos
 * 5 temas (opção C, canvas de 11/12), o selo da pessoa (canvas de 14/12) e o documento mascarado.
 */
final class FichaDaPessoa
{
    /** Os 5 temas, sempre nesta ordem. */
    public const TEMAS = ['processos' => 'Processos', 'protestos' => 'Protestos', 'dividas' => 'Dívidas', 'certidoes' => 'Certidões', 'sancoes' => 'Sanções'];

    /** Classe de processo que pode alcançar o imóvel: cobra dinheiro e pode virar penhora. Ajustar com dados reais. */
    private const ALCANCA = '/execu|cobran|cumprimento|monit/iu';

    /** Selos: o texto e o tom (cores da área da Ficha). */
    public const SELOS = [
        'pendencia' => ['texto' => 'Pendência', 'tom' => 'erro'],
        'atencao' => ['texto' => 'Atenção', 'tom' => 'alerta'],
        'ok' => ['texto' => 'Sem pendência', 'tom' => 'ok'],
        'consultando' => ['texto' => 'Consultando', 'tom' => 'vai'],
        'acompanhando' => ['texto' => 'Acompanhando', 'tom' => 'vai'],
        'nenhuma' => ['texto' => 'Sem resumo', 'tom' => 'neutro'],
        'cadastrada' => ['texto' => 'Não consultada', 'tom' => 'neutro'],
    ];

    /**
     * Uma linha por tema: `icone` x (pesa), atencao (olhar), ok (nada consta) ou - (não consultado), e a resposta curta.
     *
     * @param  list<array<string, mixed>>  $fontes
     * @param  list<array<string, mixed>>  $processos
     * @param  list<array<string, mixed>>  $protestos
     * @return list<array{tema: string, rotulo: string, icone: string, texto: string}>
     */
    public static function temas(array $fontes, array $processos, array $protestos): array
    {
        $saida = [];
        foreach (self::TEMAS as $tema => $rotulo) {
            $doTema = array_values(array_filter($fontes, fn ($f) => self::temaDa((array) $f) === $tema
                && ($f['situacao'] ?? null) !== LeitorResultados::NAO_CONSULTADA));
            $situacoes = array_count_values(array_map(fn ($f) => (string) ($f['situacao'] ?? ''), $doTema));
            $positivas = $situacoes[LeitorResultados::POSITIVA] ?? 0;
            $ok = $situacoes[LeitorResultados::NEGATIVA] ?? 0;
            $semResposta = count($doTema) - $positivas - $ok;
            $semTexto = $semResposta > 0 ? $semResposta.' sem resposta' : null;
            if ($tema === 'processos' && $semResposta > 0 && ($t = TribunaisDaPessoa::de($doTema))['total'] > 1) {
                // Conta tribunal, não sistema: 1º e 2º grau do mesmo tribunal são um só.
                $semTexto = count($t['calados']).' de '.$t['total'].' tribunais sem resposta';
            }

            [$icone, $texto] = match (true) {
                $doTema === [] => ['-', 'não consultado'],
                $tema === 'processos' => self::linhaProcessos($processos, $positivas, $semTexto),
                $positivas > 0 && $tema === 'protestos' => ['x', $protestos === [] ? 'consta' : count($protestos).' · '.self::brl(array_sum(array_map(fn ($p) => (float) ($p['valor'] ?? 0), $protestos)))],
                $positivas > 0 && $tema === 'certidoes' => ['x', implode(' · ', array_filter([$positivas.' positiva'.($positivas > 1 ? 's' : ''), $ok > 0 ? $ok.' ok' : null, $semTexto]))],
                $positivas > 0 && $tema === 'sancoes' => ['atencao', 'a conferir'],
                $positivas > 0 => ['x', 'consta'],
                $semResposta > 0 => ['atencao', $tema === 'certidoes' && $ok > 0 ? $ok.' ok · '.$semTexto : $semTexto],
                default => ['ok', $tema === 'certidoes' ? $ok.' ok' : 'nada consta'],
            };
            $saida[] = ['tema' => $tema, 'rotulo' => $rotulo, 'icone' => $icone, 'texto' => $texto];
        }

        return $saida;
    }

    /** @return array{0: string, 1: string} */
    private static function linhaProcessos(array $processos, int $positivas, ?string $semTexto): array
    {
        $alcancam = count(array_filter($processos, fn ($p) => self::alcanca((array) $p)));
        if ($alcancam > 0) {
            return ['x', $alcancam.' pode'.($alcancam > 1 ? 'm' : '').' alcançar o imóvel'];
        }
        if ($processos !== [] || $positivas > 0) {
            $n = max(count($processos), 1);

            return ['atencao', $n.' processo'.($n > 1 ? 's' : '')];
        }

        return $semTexto !== null ? ['atencao', $semTexto] : ['ok', 'nada consta'];
    }

    /** Processo que cobra dinheiro (execução, cobrança, cumprimento de sentença, monitória, execução fiscal). */
    public static function alcanca(array $processo): bool
    {
        return preg_match(self::ALCANCA, (string) ($processo['classe'] ?? '')) === 1;
    }

    /**
     * Algum ✕ = Pendência; só ! = Atenção; tudo ✓ = Sem pendência; nenhum tema na ficha = Consultando (pedido em produção),
     * Acompanhando (só o Vigia em produção, que fica semanas assim) ou Sem resumo: o Vigia e a busca de imóveis não
     * devolvem o resultado por pessoa, então a tela nunca diz que ela não foi conferida.
     *
     * @param  list<array{icone: string}>  $temas
     * @return array{texto: string, tom: string}
     */
    public static function selo(array $temas, bool $consultando, bool $acompanhando = false): array
    {
        $icones = array_column($temas, 'icone');

        return self::SELOS[match (true) {
            in_array('x', $icones, true) => 'pendencia',
            in_array('atencao', $icones, true) => 'atencao',
            in_array('ok', $icones, true) => 'ok',
            $consultando => 'consultando',
            $acompanhando => 'acompanhando',
            default => 'nenhuma',
        }];
    }

    /**
     * Junta as consultas de várias aparições, da mais nova para a mais velha: a fonte mais nova de cada chave vale;
     * processos sem repetir o número; protestos da aparição mais nova que consultou protesto.
     *
     * @param  list<?array>  $consultas  da mais nova para a mais velha
     * @return array{fontes: list<array>, processos: list<array>, protestos: list<array>}
     */
    public static function juntar(array $consultas): array
    {
        $fontes = [];
        $processos = [];
        $protestos = null;
        $primeiroNaoVazio = null;
        foreach ($consultas as $c) {
            if (! is_array($c)) {
                continue;
            }
            foreach ((array) ($c['fontes'] ?? []) as $f) {
                $fontes[(string) ($f['chave'] ?? '')] ??= (array) $f;
            }
            foreach ((array) ($c['processos'] ?? []) as $p) {
                $processos[(string) ($p['numero'] ?? '') ?: count($processos)] ??= (array) $p;
            }
            $temProtesto = collect((array) ($c['fontes'] ?? []))->contains(fn ($f) => self::temaDa((array) $f) === 'protestos');
            if ($protestos === null && $temProtesto) {
                $protestos = array_values((array) ($c['protestos'] ?? []));
            }
            if ($primeiroNaoVazio === null && ! empty($c['protestos'])) {
                $primeiroNaoVazio = array_values((array) $c['protestos']);
            }
        }

        return ['fontes' => array_values($fontes), 'processos' => array_values($processos), 'protestos' => $protestos ?? $primeiroNaoVazio ?? []];
    }

    /** Filtros da lista: chave na URL => [rótulo, papéis]. */
    public const FILTROS = [
        'cadastradas' => ['Cadastradas', []],
        'vendedor' => ['Vendedores', ['vendedor']],
        'dono' => ['Donos', ['dono']],
        'co_dono' => ['Co-donos', ['co_dono']],
        'conjuge' => ['Cônjuges', ['conjuge']],
        'locacao' => ['Inquilinos e fiadores', ['inquilino', 'fiador']],
        'dono_anterior' => ['Donos anteriores', ['dono_anterior']],
        'pessoa' => ['Consultadas', ['pessoa']],
    ];

    private const PAPEIS = ['vendedor' => 'Vendedor', 'dono' => 'Dono', 'co_dono' => 'Co-dono', 'conjuge' => 'Cônjuge', 'dono_anterior' => 'Dono anterior',
        'inquilino' => 'Inquilino', 'fiador' => 'Fiador', 'pessoa' => 'Consultada'];

    /**
     * A lista da conta: busca pelo nome ou pelo documento inteiro (CPF ou CNPJ) e filtro por papel.
     *
     * @return array{pessoas: Paginator, contagens: array<string, int>, total: int}
     */
    public static function lista(User $user, ?string $busca, ?string $filtro): array
    {
        $conta = $user->accountOwner()->id;
        $busca = trim((string) $busca);
        $documento = \App\Support\Documento::normalizar($busca);
        $papeis = self::FILTROS[$filtro][1] ?? null;

        $pessoas = FichaPessoa::where('user_id', $conta)
            ->when($busca !== '', fn ($q) => in_array(strlen($documento), [11, 14], true) && \App\Support\Documento::valido($documento)
                ? $q->where('documento', $documento)
                : $q->where('nome', 'ilike', '%'.addcslashes($busca, '%_\\').'%'))
            ->when($papeis === [], fn ($q) => $q->doesntHave('aparicoes'))
            ->when(! empty($papeis), fn ($q) => $q->whereHas('aparicoes', fn ($a) => $a->whereIn('papel', $papeis)))
            ->with(['aparicoes' => fn ($a) => $a->latest('updated_at')->latest('id'), 'aparicoes.pedido:id,token,produto,status,dados,created_at'])
            ->orderByDesc(FichaPessoaPedido::selectRaw('coalesce(max(updated_at), ficha_pessoas.created_at)')
                ->whereColumn('ficha_pessoa_id', 'ficha_pessoas.id'))->orderByDesc('id')
            ->simplePaginate(30)->withQueryString()
            ->through(fn (FichaPessoa $p) => self::linha($p));

        $porPapel = FichaPessoaPedido::query()->join('ficha_pessoas', 'ficha_pessoas.id', '=', 'ficha_pessoa_pedidos.ficha_pessoa_id')
            ->where('ficha_pessoas.user_id', $conta)->selectRaw('papel, count(distinct ficha_pessoa_id) as n')->groupBy('papel')->pluck('n', 'papel');
        $contagens = array_map(fn (array $f) => (int) collect($f[1])->sum(fn ($papel) => (int) ($porPapel[$papel] ?? 0)), self::FILTROS);

        $contagens['cadastradas'] = FichaPessoa::where('user_id', $conta)->doesntHave('aparicoes')->count();

        return ['pessoas' => $pessoas, 'contagens' => $contagens, 'total' => FichaPessoa::where('user_id', $conta)->count()];
    }

    /** @return array<string, mixed> uma linha da lista */
    private static function linha(FichaPessoa $p): array
    {
        $aparicoes = $p->aparicoes;
        $resumo = DadosDaPessoa::paraResumo($aparicoes);
        $j = self::juntar($resumo->pluck('consultas')->all());
        $temas = self::temas($j['fontes'], $j['processos'], $j['protestos']);
        $ultima = $aparicoes->first();

        return [
            'id' => $p->id,
            'iniciais' => self::iniciais((string) $p->nome),
            'nome' => $p->nome ?: 'Sem nome',
            'documento' => self::mascarar($p->documento),
            'cadastrada' => $ultima === null,
            'papel' => $ultima !== null ? self::papelTexto($ultima) : 'Cadastrada',
            'achado' => $aparicoes->contains('origem', 'matricula'),
            'selo' => $aparicoes->isEmpty() ? self::SELOS['cadastrada'] : self::selo($temas, ...self::emProducao($resumo, $j)),
            'quando' => $ultima?->updated_at === null ? $p->created_at->timezone(AreaFicha::FUSO)->format('d/m/Y')
                : ($ultima->updated_at->gt(now()->subMinute()) ? 'agora' : $ultima->updated_at->locale('pt_BR')->diffForHumans()),
        ];
    }

    /**
     * A ficha da pessoa (`/app/pessoas/{id}`), só da conta do usuário; outra conta = null (404).
     *
     * @return array<string, mixed>|null
     */
    public static function ficha(User $user, int $id): ?array
    {
        $vigente = (bool) app(\App\Services\Ficha\AssinaturaFicha::class)->assinatura($user)?->vigente();
        $p = FichaPessoa::where('user_id', $user->accountOwner()->id)->with(['aparicoes' => fn ($a) => $a->latest('updated_at')->latest('id'), 'aparicoes.pedido.autor', 'aparicoes.pedido.relatorio', 'aparicoes.pedido.pagamento'])->find($id);
        if ($p === null) {
            return null;
        }
        $aparicoes = $p->aparicoes;
        $resumo = DadosDaPessoa::paraResumo($aparicoes);
        $j = self::juntar($resumo->map(fn (FichaPessoaPedido $a) => self::comOrigem($a))->all());
        $agora = ConsultasDaPessoa::agora($resumo, $p);
        $temas = self::comAtalhos(self::temas($j['fontes'], $j['processos'], $j['protestos']), $p, $j, $agora, ConsultasDaPessoa::soNoPdf($resumo, $p));
        $conferida = $aparicoes->first(fn ($a) => $a->consultas !== null);
        $daTela = fn (array $fontes) => array_values(array_map(fn ($f) => ['chave' => (string) ($f['chave'] ?? ''), 'rotulo' => (string) ($f['rotulo'] ?? $f['chave'] ?? ''), 'icone' => self::iconeDa((array) $f, $j['processos']),
            'texto' => self::situacaoTexto((array) $f), 'link' => $f['_de']['link'] ?? null], $fontes));
        $porTema = [];
        foreach (array_keys(self::TEMAS) as $tema) {
            $porTema[$tema] = $daTela(self::doTema($j['fontes'], $tema));
        }
        $tribunais = TribunaisDaPessoa::de(self::doTema($j['fontes'], 'processos'), $j['processos']);
        $tribunais['outras'] = $daTela($tribunais['outras']);

        return [
            'id' => $p->id,
            'tipo' => $p->tipo === 'PJ' ? 'EMPRESA' : 'PESSOA FÍSICA',
            'pj' => $p->tipo === 'PJ',
            'nome' => $p->nome ?: 'Sem nome',
            'documento' => self::mascarar($p->documento),
            'nascimento' => $p->tipo === 'PF' ? $p->nascimento?->format('d/m/Y') : null,
            'conferida_em' => $conferida?->updated_at?->timezone(AreaFicha::FUSO)->format('d/m/Y'),
            // Consultando mais alguma coisa, o carimbo não diz "sem pendência" antes da hora; pendência já achada, sim.
            'selo' => $agora !== [] && ! in_array('x', array_column($temas, 'icone'), true) ? self::SELOS['consultando'] : ($aparicoes->isEmpty() ? self::SELOS['cadastrada'] : self::selo($temas, ...self::emProducao($resumo, $j))),
            'temas' => $temas,
            'consultando' => $agora !== [],
            'marca' => self::marca($aparicoes),
            'fontes' => $porTema,
            'processos' => self::processosDaTela($j['processos']),
            'tribunais' => $tribunais,
            'protestos' => $j['protestos'],
            'protestos_total' => array_sum(array_map(fn ($x) => (float) ($x['valor'] ?? 0), $j['protestos'])),
            'blocos' => DadosDaPessoa::blocos($p),
            'imoveis' => ImoveisDaPessoa::de($aparicoes, $p),
            'onde' => self::onde($aparicoes, $user, $p, $agora),
            'antes' => self::antesDeAssinar($temas, self::semResposta($j['fontes'], $tribunais)),
            'conferida' => collect($temas)->contains(fn ($t) => $t['icone'] !== '-'),
            'guarda' => match (true) {
                $vigente => 'Guardada enquanto seu plano estiver ativo.',
                $p->guardar_ate !== null => 'Guardada até '.$p->guardar_ate->timezone(AreaFicha::FUSO)->format('d/m/Y').'. Assine um plano para manter.',
                $aparicoes->isEmpty() => 'Guardada por 6 meses a partir do cadastro. Assine um plano para manter.',
                default => 'Guardada por 6 meses depois do último pedido. Assine um plano para manter.',
            },
        ];
    }

    /** Apaga a pessoa da conta e o que foi guardado dela; o pedido continua. @return bool false = não é da conta */
    public static function apagar(User $user, int $id): bool
    {
        return FichaPessoa::where('user_id', $user->accountOwner()->id)->whereKey($id)->delete() > 0;
    }

    /**
     * Sem nenhuma fonte ainda: há pedido comum em produção, há Vigia em produção.
     *
     * @return array{0: bool, 1: bool}
     */
    private static function emProducao(Collection $aparicoes, array $j): array
    {
        if ($j['fontes'] !== []) {
            return [false, false];
        }
        [$vigia, $outros] = $aparicoes->filter(fn ($a) => $a->pedido?->status === FichaPedido::EM_PRODUCAO)
            ->partition(fn ($a) => PedidoFichaService::modoDe($a->pedido->produto) === 'vigia');

        return [$outros->isNotEmpty(), $vigia->isNotEmpty()];
    }

    /** "Co-dono, 50% do imóvel" ou "Vendedor · Posso comprar?". */
    public static function papelTexto(FichaPessoaPedido $a): string
    {
        $papel = self::PAPEIS[$a->papel] ?? ucfirst(str_replace('_', ' ', $a->papel));
        if (filled($a->vinculo)) {
            // "cônjuge de MARIA" já diz o papel: "Cônjuge de MARIA", não "Cônjuge, cônjuge de MARIA".
            return str_starts_with(mb_strtolower((string) $a->vinculo), mb_strtolower($papel))
                ? mb_strtoupper(mb_substr((string) $a->vinculo, 0, 1)).mb_substr((string) $a->vinculo, 1) : $papel.', '.$a->vinculo;
        }
        $produto = $a->pedido !== null ? ProdutosFicha::nomeDe($a->pedido->produto) : null;

        return $produto !== null ? $papel.' · '.$produto : $papel;
    }

    /**
     * Em que pedidos a pessoa apareceu, um por linha, do mais novo para o mais velho. Quem entrou com dois papéis no mesmo
     * pedido (vendedor e dono, por exemplo) aparece uma vez, com os dois.
     *
     * @param  Collection<int, FichaPessoaPedido>  $aparicoes
     * @return list<array<string, mixed>>
     */
    private static function onde(Collection $aparicoes, User $user, FichaPessoa $pessoa, array $agora): array
    {
        $area = app(AreaFicha::class);

        return $aparicoes->filter(fn ($a) => $a->pedido !== null)->groupBy('ficha_pedido_id')->map(function (Collection $grupo) use ($area, $user, $pessoa, $agora) {
            $pedido = $grupo->first()->pedido;
            $c = $area->cartao($pedido, $user);
            $reconsultar = null;
            if ($pedido->status === FichaPedido::PRONTO && $c['tipo'] === 'consulta') {
                $doc = DocumentosFicha::doProduto($pedido->produto);
                $temas = ConsultasDaPessoa::temasDe($pedido, $grupo->first()->papel, $pessoa->tipo === 'PJ');
                if (($doc['campos'] ?? null) === 'consulta-pessoa' && $temas !== [] && ! array_intersect_key($agora, array_flip($temas))
                    && DocumentosFicha::vende($doc) && array_filter(array_column(DocumentosFicha::precosPessoa($doc['slug']), $pessoa->tipo), 'is_numeric')) {
                    $reconsultar = MarcaFicha::url('/app/certidoes/'.$doc['slug'].'/pedir?pessoa='.$pessoa->id);
                }
            }

            return [
                'id' => $pedido->id, 'produto' => $c['ficha'], 'icone' => $c['icone'], 'titulo' => $c['titulo'], 'lugar' => $c['cidade'],
                'papeis' => $grupo->map(fn (FichaPessoaPedido $a) => ['nome' => self::PAPEIS[$a->papel] ?? ucfirst(str_replace('_', ' ', (string) $a->papel)), 'vinculo' => $a->vinculo, 'achado' => $a->origem === 'matricula'])->values()->all(),
                'data' => $pedido->created_at?->timezone(AreaFicha::FUSO)->format('d/m/Y'), 'quando' => $pedido->created_at?->getTimestamp(),
                'situacao' => $c['estado'] === 'producao' ? ($c['noCartorio'] ? 'No cartório' : 'Processando') : $c['selo'], 'tom' => $c['tom'], 'vivo' => $c['estado'] === 'producao',
                'reconsultar' => $reconsultar, 'link' => $c['link'], 'rotulo' => ConsultasDaPessoa::rotuloDoPedido($pedido),
            ];
        })->sortByDesc('quando')->values()->all();
    }

    /** As consultas da aparição com o pedido de onde vieram, para o dado levar ao resultado dele. */
    private static function comOrigem(FichaPessoaPedido $a): ?array
    {
        if (! is_array($a->consultas)) {
            return null;
        }
        $de = $a->pedido === null ? null : ['link' => $a->pedido->naArea(), 'rotulo' => ConsultasDaPessoa::rotuloDoPedido($a->pedido)];

        return array_map(fn ($lista) => array_map(fn ($x) => (array) $x + ['_de' => $de], (array) $lista), $a->consultas);
    }

    /** @return list<array<string, mixed>> o que pode alcançar o imóvel primeiro; em cada parte, do mais novo para o mais velho */
    private static function processosDaTela(array $processos): array
    {
        $lista = array_map(function ($x) {
            $numero = (string) ($x['numero'] ?? '');
            $desde = (string) ($x['distribuicao'] ?? '');

            return ['classe' => (string) ($x['classe'] ?? '') ?: 'Processo', 'numero' => \App\Models\Processo::formatarNumero($numero) ?? $numero,
                'tribunal' => TribunaisDaPessoa::sigla((string) ($x['tribunal'] ?? '')) ?? (string) ($x['tribunal'] ?? ''), 'desde' => $desde, 'alcanca' => self::alcanca((array) $x), 'link' => $x['_de']['link'] ?? null,
                'ordem' => \App\Services\Cartorio\LeituraMatricula::data(mb_substr(trim($desde), 0, 10))?->getTimestamp() ?? 0];
        }, $processos);
        usort($lista, fn ($a, $b) => [$b['alcanca'], $b['ordem']] <=> [$a['alcanca'], $a['ordem']]);

        return $lista;
    }

    /** @return list<array<string, mixed>> as fontes do tema que foram consultadas */
    private static function doTema(array $fontes, string $tema): array
    {
        return array_values(array_filter($fontes, fn ($f) => self::temaDa((array) $f) === $tema && ($f['situacao'] ?? null) !== LeitorResultados::NAO_CONSULTADA));
    }

    /**
     * Cada tema com o atalho dele: `agora` (consultando), `ver` (o resultado, nesta página), `abrir` (os pedidos de onde veio)
     * e `consultar` (o que ainda dá para pedir). Tema consultado que só está no PDF do pedido diz onde ele está.
     *
     * @return list<array<string, mixed>>
     */
    private static function comAtalhos(array $temas, FichaPessoa $p, array $j, array $agora, array $noPdf): array
    {
        return array_map(function (array $t) use ($p, $j, $agora, $noPdf) {
            $fontes = self::doTema($j['fontes'], $t['tema']);
            $pdf = $fontes === [] ? ($noPdf[$t['tema']] ?? null) : null;
            $abrir = collect($fontes)->pluck('_de')->filter()->unique('link')->values()->all();

            return [
                'texto' => $pdf !== null ? 'veja no pedido' : $t['texto'],
                'agora' => $agora[$t['tema']] ?? null, 'consultado' => $fontes !== [], 'abrir' => $pdf !== null ? [$pdf] : $abrir,
                // Enquanto o tema está sendo consultado, pedir de novo só atrapalha.
                'consultar' => isset($agora[$t['tema']]) ? [] : ConsultasDaPessoa::paraConsultar($t['tema'], $p, $fontes),
            ] + $t;
        }, $temas);
    }

    /**
     * Muda quando algo novo chegou desta pessoa: a página aberta compara e se atualiza.
     *
     * @param  Collection<int, FichaPessoaPedido>  $aparicoes
     */
    public static function marca(Collection $aparicoes): string
    {
        return md5((string) json_encode($aparicoes->map(fn (FichaPessoaPedido $a) => [$a->id, $a->pedido?->status, $a->consultas !== null, $a->updated_at?->getTimestamp()])->all()));
    }

    /**
     * O que pedir antes de assinar, pelo que pesou, e o que vale consultar de novo porque não respondeu.
     *
     * @param  array{tema: ?string, n: int, tribunais: bool}  $semResposta
     * @return list<array{titulo: string, texto: string, tom: string, acao?: array{rotulo: string, url: string, nome: string, gaveta: bool}}>
     */
    public static function antesDeAssinar(array $temas, array $semResposta = ['tema' => null, 'n' => 0, 'tribunais' => false]): array
    {
        $porTema = array_column($temas, 'icone', 'tema');
        $pesou = fn (string $tema) => ($porTema[$tema] ?? null) === 'x';
        $itens = array_values(array_filter([
            $pesou('processos') ? ['titulo' => 'Certidão de objeto e pé', 'texto' => 'Dos processos que podem alcançar o imóvel. Mostra em que pé está cada um.', 'tom' => 'erro'] : null,
            $pesou('protestos') ? ['titulo' => 'Baixa dos protestos', 'texto' => 'Comprovante de pagamento ou carta de anuência do credor.', 'tom' => 'erro'] : null,
            $pesou('dividas') ? ['titulo' => 'Quitação da dívida', 'texto' => 'Comprovante de pagamento ou do parcelamento em dia.', 'tom' => 'erro'] : null,
            $pesou('certidoes') ? ['titulo' => 'Certidão que explique a positiva', 'texto' => 'Atualizada, com o que consta e a situação de cada item.', 'tom' => 'erro'] : null,
            collect($temas)->contains(fn ($t) => $t['tema'] === 'sancoes' && ($t['texto'] ?? '') === 'a conferir') ? ['titulo' => 'Conversa com um advogado', 'texto' => 'Confira a identidade e o alcance do registro antes de assinar.', 'tom' => 'erro'] : null,
        ]));
        if ($semResposta['n'] > 0) {
            $t = collect($temas)->firstWhere('tema', $semResposta['tema']);
            $de = $t['consultar'][0] ?? null;
            $itens[] = ['titulo' => 'Consultar de novo o que não respondeu', 'tom' => 'alerta',
                'texto' => ($semResposta['n'] === 1 ? ($semResposta['tribunais'] ? '1 tribunal não respondeu' : '1 fonte não respondeu') : $semResposta['n'].($semResposta['tribunais'] ? ' tribunais não responderam' : ' fontes não responderam')).'. Não quer dizer que há pendência.']
                + ($de !== null ? ['acao' => ['rotulo' => 'Consultar de novo', 'url' => $de['url'], 'nome' => $de['nome'], 'gaveta' => true]]
                    : ['acao' => ['rotulo' => 'Ver quais', 'url' => '#tema-'.$semResposta['tema'], 'nome' => '', 'gaveta' => false]]);
        }

        return $itens;
    }

    /**
     * Quantas fontes não responderam e em que tema, o de mais casos primeiro. Em processos conta tribunal, não sistema:
     * o 1º e o 2º grau do mesmo tribunal são um só.
     *
     * @return array{tema: ?string, n: int, tribunais: bool}
     */
    private static function semResposta(array $fontes, array $tribunais): array
    {
        $conta = [];
        foreach ($fontes as $f) {
            if (($f['situacao'] ?? null) === LeitorResultados::NAO_RESPONDEU) {
                $tema = self::temaDa((array) $f);
                $conta[$tema] = ($conta[$tema] ?? 0) + 1;
            }
        }
        if (isset($conta['processos']) && $tribunais['total'] > 0) {
            $conta['processos'] = count($tribunais['calados']);
        }
        $conta = array_filter($conta);
        arsort($conta);
        $tema = array_key_first($conta);

        return ['tema' => $tema, 'n' => array_sum($conta), 'tribunais' => $tema === 'processos' && count($conta) === 1 && $tribunais['total'] > 0];
    }

    /** Tribunal com processo só é ✕ quando algum processo dele pode alcançar o imóvel, como na lista dos temas. */
    private static function iconeDa(array $fonte, array $processos): string
    {
        return match ((string) ($fonte['situacao'] ?? '')) {
            LeitorResultados::POSITIVA => match (self::temaDa($fonte)) {
                'sancoes' => 'atencao',
                'processos' => collect($processos)->contains(fn ($p) => ($p['tribunal'] ?? null) === ($fonte['rotulo'] ?? null) && self::alcanca((array) $p)) ? 'x' : 'atencao',
                default => 'x',
            },
            LeitorResultados::NEGATIVA => 'ok',
            default => 'atencao',
        };
    }

    private static function situacaoTexto(array $fonte): string
    {
        return match ((string) ($fonte['situacao'] ?? '')) {
            LeitorResultados::POSITIVA => self::temaDa($fonte) === 'sancoes' ? 'a conferir' : 'consta',
            LeitorResultados::NEGATIVA => 'nada consta',
            LeitorResultados::INDETERMINADA => 'inconclusiva',
            default => 'não respondeu',
        };
    }

    public static function iniciais(string $nome): string
    {
        $partes = array_values(array_filter(preg_split('/\s+/u', trim($nome)) ?: []));
        if ($partes === []) {
            return '?';
        }

        return mb_strtoupper(mb_substr($partes[0], 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
    }

    /** O tema que a API mandou; fonte gravada antes de 15/12/2026 cai no tema pelo grupo. */
    public static function temaDa(array $fonte): ?string
    {
        return array_key_exists('tema', $fonte) ? $fonte['tema'] : LeitorResultados::temaDe((string) ($fonte['grupo'] ?? ''));
    }

    /** CPF e CNPJ de terceiro na tela: só os dígitos do meio. A busca usa o documento inteiro. */
    /**
     * A pessoa da conta para levar a um formulário, com o documento escondido; de outra conta ou sem nome, null.
     *
     * @return array{id: int, nome: string, documento: string, nascimento: ?string}|null
     */
    public static function escolhida(?User $user, mixed $id): ?array
    {
        $p = self::daConta($user, $id);

        return $p === null || blank($p->nome) ? null
            : ['id' => $p->id, 'tipo' => $p->tipo, 'nome' => $p->nome, 'documento' => self::mascarar($p->documento), 'nascimento' => $p->nascimento?->format('Y-m-d')];
    }

    /** Uma busca por pedido. O documento completo serve apenas para cruzar os registros da mesma conta. */
    public static function identificacoes(FichaPedido $pedido): array
    {
        $grupos = app(\App\Services\Ficha\PessoasFicha::class)->participantes($pedido);
        if ($grupos->isEmpty()) {
            return [];
        }

        $pessoas = FichaPessoa::where('user_id', $pedido->user_id)
            ->whereIn('documento', $grupos->map(fn ($itens) => $itens->first()['documento'])->values()->all())->get()->keyBy('documento');
        $saida = [];
        foreach ($grupos as $itens) {
            $pessoa = $pessoas->get($itens->first()['documento']);
            if (! $pessoa) {
                continue;
            }
            $pj = $pessoa->tipo === 'PJ';
            $papeis = $itens->pluck('papel')->map(fn ($papel) => self::PAPEIS[$papel] ?? null)->filter()->unique();
            $saida[] = [
                'url' => MarcaFicha::url('/app/pessoas/'.$pessoa->id),
                'nome' => \App\Support\Reports\LaudoImovel::nome($itens->pluck('nome')->filter()->first() ?: $pessoa->nome) ?: 'Sem nome',
                'documento' => ($pj ? 'CNPJ ' : 'CPF ').self::mascarar($pessoa->documento),
                'papel' => $papeis->reject(fn ($papel) => $papel === 'Consultada')->implode(' · '),
                'pj' => $pj,
            ];
        }

        return $saida;
    }

    public static function daConta(?User $user, mixed $id): ?FichaPessoa
    {
        return $user === null || ! is_numeric($id) ? null : FichaPessoa::where('user_id', $user->accountOwner()->id)->find((int) $id);
    }

    public static function mascarar(string $documento): string
    {
        $d = \App\Support\Documento::normalizar($documento);

        return strlen($d) === 11
            ? '•••.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-••'
            : '••.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-••';
    }

    private static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
