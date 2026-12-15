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

            [$icone, $texto] = match (true) {
                $doTema === [] => ['-', 'não consultado'],
                $tema === 'processos' => self::linhaProcessos($processos, $positivas, $semTexto),
                $positivas > 0 && $tema === 'protestos' => ['x', $protestos === [] ? 'consta' : count($protestos).' · '.self::brl(array_sum(array_map(fn ($p) => (float) ($p['valor'] ?? 0), $protestos)))],
                $positivas > 0 && $tema === 'certidoes' => ['x', implode(' · ', array_filter([$positivas.' positiva'.($positivas > 1 ? 's' : ''), $ok > 0 ? $ok.' ok' : null, $semTexto]))],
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
     * A lista da conta: busca pelo nome ou pelo documento inteiro (11 ou 14 dígitos) e filtro por papel.
     *
     * @return array{pessoas: Paginator, contagens: array<string, int>, total: int}
     */
    public static function lista(User $user, ?string $busca, ?string $filtro): array
    {
        $conta = $user->accountOwner()->id;
        $busca = trim((string) $busca);
        $digitos = preg_replace('/\D/', '', $busca);
        $papeis = self::FILTROS[$filtro][1] ?? null;

        $pessoas = FichaPessoa::where('user_id', $conta)
            ->when($busca !== '', fn ($q) => in_array(strlen($digitos), [11, 14], true)
                ? $q->where('documento', $digitos)
                : $q->where('nome', 'ilike', '%'.addcslashes($busca, '%_\\').'%'))
            ->when($papeis !== null, fn ($q) => $q->whereHas('aparicoes', fn ($a) => $a->whereIn('papel', $papeis)))
            ->with(['aparicoes' => fn ($a) => $a->latest('updated_at')->latest('id'), 'aparicoes.pedido:id,token,produto,status,dados,created_at'])
            ->withMax('aparicoes', 'updated_at')->orderByDesc('aparicoes_max_updated_at')->orderByDesc('id')
            ->simplePaginate(30)->withQueryString()
            ->through(fn (FichaPessoa $p) => self::linha($p));

        $porPapel = FichaPessoaPedido::query()->join('ficha_pessoas', 'ficha_pessoas.id', '=', 'ficha_pessoa_pedidos.ficha_pessoa_id')
            ->where('ficha_pessoas.user_id', $conta)->selectRaw('papel, count(distinct ficha_pessoa_id) as n')->groupBy('papel')->pluck('n', 'papel');
        $contagens = array_map(fn (array $f) => (int) collect($f[1])->sum(fn ($papel) => (int) ($porPapel[$papel] ?? 0)), self::FILTROS);

        return ['pessoas' => $pessoas, 'contagens' => $contagens, 'total' => FichaPessoa::where('user_id', $conta)->count()];
    }

    /** @return array<string, mixed> uma linha da lista */
    private static function linha(FichaPessoa $p): array
    {
        $aparicoes = $p->aparicoes;
        $j = self::juntar($aparicoes->pluck('consultas')->all());
        $temas = self::temas($j['fontes'], $j['processos'], $j['protestos']);
        $ultima = $aparicoes->first();

        return [
            'id' => $p->id,
            'iniciais' => self::iniciais((string) $p->nome),
            'nome' => $p->nome ?: 'Sem nome',
            'documento' => self::mascarar($p->documento),
            'papel' => $ultima !== null ? self::papelTexto($ultima) : '',
            'achado' => $aparicoes->contains('origem', 'matricula'),
            'selo' => self::selo($temas, ...self::emProducao($aparicoes, $j)),
            'quando' => $ultima?->updated_at === null ? null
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
        $p = FichaPessoa::where('user_id', $user->accountOwner()->id)->with(['aparicoes' => fn ($a) => $a->latest('updated_at')->latest('id'), 'aparicoes.pedido'])->find($id);
        if ($p === null) {
            return null;
        }
        $aparicoes = $p->aparicoes;
        $j = self::juntar($aparicoes->pluck('consultas')->all());
        $temas = self::temas($j['fontes'], $j['processos'], $j['protestos']);
        $conferida = $aparicoes->first(fn ($a) => $a->consultas !== null);
        $porTema = [];
        foreach (self::TEMAS as $tema => $rotulo) {
            $porTema[$tema] = array_values(array_map(fn ($f) => ['rotulo' => (string) ($f['rotulo'] ?? $f['chave'] ?? ''), 'icone' => self::iconeDa((array) $f, $j['processos']),
                'texto' => self::situacaoTexto((array) $f)], array_filter($j['fontes'], fn ($f) => self::temaDa((array) $f) === $tema
                    && ($f['situacao'] ?? null) !== LeitorResultados::NAO_CONSULTADA)));
        }

        return [
            'id' => $p->id,
            'tipo' => $p->tipo === 'PJ' ? 'EMPRESA' : 'PESSOA FÍSICA',
            'pj' => $p->tipo === 'PJ',
            'nome' => $p->nome ?: 'Sem nome',
            'documento' => self::mascarar($p->documento),
            'nascimento' => $p->tipo === 'PF' ? $p->nascimento?->format('d/m/Y') : null,
            'conferida_em' => $conferida?->updated_at?->timezone(AreaFicha::FUSO)->format('d/m/Y'),
            'selo' => self::selo($temas, ...self::emProducao($aparicoes, $j)),
            'temas' => $temas,
            'fontes' => $porTema,
            'processos' => array_map(fn ($x) => ['classe' => (string) ($x['classe'] ?? '') ?: 'Processo', 'numero' => \App\Models\Processo::formatarNumero((string) ($x['numero'] ?? '')) ?? (string) ($x['numero'] ?? ''),
                'tribunal' => (string) ($x['tribunal'] ?? ''), 'desde' => (string) ($x['distribuicao'] ?? ''), 'alcanca' => self::alcanca((array) $x)], $j['processos']),
            'protestos' => $j['protestos'],
            'protestos_total' => array_sum(array_map(fn ($x) => (float) ($x['valor'] ?? 0), $j['protestos'])),
            'onde' => $aparicoes->map(fn (FichaPessoaPedido $a) => self::onde($a))->values()->all(),
            'antes' => self::antesDeAssinar($temas),
            'conferida' => collect($temas)->contains(fn ($t) => $t['icone'] !== '-'),
            'guarda' => match (true) {
                $vigente => 'Guardada enquanto seu plano estiver ativo.',
                $p->guardar_ate !== null => 'Guardada até '.$p->guardar_ate->timezone(AreaFicha::FUSO)->format('d/m/Y').'. Assine um plano para manter.',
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

    /** @return array{papel: string, produto: ?string, imovel: ?string, data: ?string, link: ?string} */
    private static function onde(FichaPessoaPedido $a): array
    {
        $pedido = $a->pedido;
        $imovel = (array) data_get($pedido?->dados, 'imovel', []);
        $lugar = trim(implode('/', array_filter([(string) ($imovel['municipio'] ?? ''), (string) ($imovel['uf'] ?? '')])));

        return [
            'papel' => self::PAPEIS[$a->papel] ?? $a->papel,
            'vinculo' => $a->vinculo,
            'achado' => $a->origem === 'matricula',
            'produto' => $pedido !== null ? ProdutosFicha::nomeDe($pedido->produto) : null,
            'imovel' => filled($imovel['matricula'] ?? null) ? 'Matrícula '.$imovel['matricula'].($lugar !== '' ? ', '.$lugar : '') : null,
            'data' => $pedido?->created_at?->timezone(AreaFicha::FUSO)->format('d/m/Y'),
            'link' => $pedido !== null ? MarcaFicha::url('/app/relatorios/'.$pedido->token) : null,
        ];
    }

    /** O que pedir ao vendedor antes de assinar, pelo que pesou. @return list<string> */
    public static function antesDeAssinar(array $temas): array
    {
        $porTema = array_column($temas, 'icone', 'tema');
        $pedir = array_filter([
            ($porTema['processos'] ?? null) === 'x' ? 'Certidão de objeto e pé dos processos de cobrança' : null,
            ($porTema['protestos'] ?? null) === 'x' ? 'Comprovante de baixa dos protestos' : null,
            ($porTema['dividas'] ?? null) === 'x' ? 'Comprovante de quitação ou parcelamento da dívida' : null,
            ($porTema['certidoes'] ?? null) === 'x' ? 'Certidão atualizada que explique a positiva' : null,
            ($porTema['sancoes'] ?? null) === 'x' ? 'Conversa com um advogado antes de assinar' : null,
            in_array('atencao', $porTema, true) ? 'As certidões que não responderam, tiradas de novo' : null,
        ]);

        return array_values($pedir);
    }

    /** Tribunal com processo só é ✕ quando algum processo dele pode alcançar o imóvel, como na lista dos temas. */
    private static function iconeDa(array $fonte, array $processos): string
    {
        return match ((string) ($fonte['situacao'] ?? '')) {
            LeitorResultados::POSITIVA => self::temaDa($fonte) !== 'processos'
                || collect($processos)->contains(fn ($p) => ($p['tribunal'] ?? null) === ($fonte['rotulo'] ?? null) && self::alcanca((array) $p)) ? 'x' : 'atencao',
            LeitorResultados::NEGATIVA => 'ok',
            default => 'atencao',
        };
    }

    private static function situacaoTexto(array $fonte): string
    {
        return match ((string) ($fonte['situacao'] ?? '')) {
            LeitorResultados::POSITIVA => 'consta',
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
            : ['id' => $p->id, 'nome' => $p->nome, 'documento' => self::mascarar($p->documento), 'nascimento' => $p->nascimento?->format('Y-m-d')];
    }

    public static function daConta(?User $user, mixed $id): ?FichaPessoa
    {
        return $user === null || ! is_numeric($id) ? null : FichaPessoa::where('user_id', $user->accountOwner()->id)->find((int) $id);
    }

    public static function mascarar(string $documento): string
    {
        $d = preg_replace('/\D/', '', $documento);

        return strlen($d) === 11
            ? '•••.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-••'
            : '••.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-••';
    }

    private static function brl(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }
}
