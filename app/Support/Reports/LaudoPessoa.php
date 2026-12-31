<?php

namespace App\Support\Reports;

use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\Semaforo;
use App\Support\Ficha\FichaDaPessoa;
use App\Support\Uf;
use Illuminate\Support\Str;

/**
 * O laudo da consulta avulsa de pessoa na Ficha do Imóvel (15/12/2026): a resposta no topo, as perguntas, cada achado com o
 * que significa e o que fazer. Mesmo desenho do "Posso comprar?" ({@see LaudoImovel}), de onde vêm as cores e os textos de
 * resultado. A view é `reports.relatorio.pessoa`; quem junta os dados e os originais é `LaudoPessoaPdf`.
 *
 * Três regras:
 *  - fonte que não respondeu nunca vira "Nada consta";
 *  - certidão negativa é "Certidão negativa", nunca "sem dívida": ela diz o que o órgão achou, não que nada existe;
 *  - só diz que a pessoa entrou com a ação quando o tribunal escreveu isso. Em recurso, quem recorre pode ser quem deve.
 */
final class LaudoPessoa
{
    /** Processos com cartão explicado; os outros saem numa linha cada, até `MAX_LINHAS`. */
    public const MAX_CARTOES = 8;

    public const MAX_LINHAS = 200;

    public const CONSULTAS = [
        'certidao-trabalhista' => 'Certidão trabalhista',
        'certidao-civel-tj' => 'Certidão cível',
        'certidao-justica-federal' => 'Certidão da Justiça Federal',
        'protestos' => 'Protestos em cartório',
        'debitos-federais' => 'Débitos com a Receita Federal',
        'empresas-socio' => 'Empresas em que é sócio',
        'dividas' => 'Dívidas e pendências federais',
        'sancoes' => 'Sanções e listas restritivas',
        'processos' => 'Processos na Justiça',
        'endereco-recente' => 'Endereço mais recente',
        'contatos-enderecos' => 'Contatos e endereços',
        'endereco-completo' => 'Localização completa',
        'cpf-pelo-nome' => 'CPF pelo nome',
        'score-negativacoes' => 'Score e negativações',
        'renda-estimada' => 'Renda estimada',
    ];

    private const ADVOGADO = 'Peça a certidão do processo e mostre a um advogado.';

    /** Por certidão: pergunta, o que a negativa diz, o que a positiva diz, o que fazer com a positiva e o que ela não mostra. */
    private const CERTIDOES = [
        'certidao-trabalhista' => ['Deve na Justiça do Trabalho?', 'Não há dívida trabalhista já decidida e não paga em nome %s.',
            'Há dívida trabalhista já decidida e não paga. A cobrança pode chegar aos bens.', 'Peça o comprovante do pagamento ou do acordo.',
            'Processo trabalhista ainda em andamento não aparece nesta certidão.'],
        'certidao-civel-tj' => ['Tem ação cível no Tribunal de Justiça?', 'O tribunal não encontrou ação cível em nome %s.',
            'Há ação cível em nome %s. Se for uma cobrança, o credor pode pedir a penhora dos bens.', self::ADVOGADO,
            'Vale só para o Tribunal de Justiça deste estado.'],
        'certidao-justica-federal' => ['Tem ação na Justiça Federal?', 'A Justiça Federal não encontrou ação em nome %s.',
            'Há ação na Justiça Federal em nome %s. Se for uma cobrança, a União pode pedir a penhora dos bens.', self::ADVOGADO,
            'Confira na certidão quais regiões ela cobre.'],
        'debitos-federais' => ['Deve à Receita Federal ou à União?', 'Não consta débito com a Receita Federal nem na dívida ativa da União.',
            'Consta débito com a Receita Federal ou com a União. A cobrança pode chegar aos bens.', 'Peça a guia paga ou o parcelamento em dia.',
            'A certidão mostra a situação na data em que saiu.'],
    ];

    /** Rótulos da primeira instância. Fora daqui (apelante, agravante, embargante, terceiro) o lado não se sabe. */
    private const AUTOR = '/^(autor(a|es|as)?|requerentes?|reqtes?|exequentes?|exeqtes?|impetrantes?|demandantes?|reclamantes?|(polo )?ativo)$/';

    private const REU = '/^(reus?|res?|requerid[oa]s?|reqd[oa]s?|executad[oa]s?|exectd[oa]s?|impetrad[oa]s?|demandad[oa]s?|reclamad[oa]s?|(polo )?passivo)$/';

    /** Classe de recurso ou de defesa: quem está no polo ativo pode ser quem deve. */
    private const RECURSO = '/apela|agravo|recurso|embargo|rescis[óo]ria|conflito|reclama[çc][ãa]o/iu';

    /**
     * O lado da pessoa no processo, só quando o tribunal o escreveu na primeira instância.
     *
     * @param  array<string, mixed>  $r  o registro como a fonte gravou
     * @return 'autora'|'cobrada'|null
     */
    public static function papel(array $r, string $nome, bool $recurso = false): ?string
    {
        if ($recurso || preg_match(self::RECURSO, (string) ($r['classe'] ?? '')) === 1) {
            return null;
        }
        $rotulo = null;
        $consultada = (string) (is_scalar($r['parte_consultada'] ?? null) ? $r['parte_consultada'] : '');
        if (str_contains($consultada, ':')) {
            $rotulo = Str::before($consultada, ':');
        } elseif (is_string($r['partes'] ?? null) && ($alvo = self::limpo($nome)) !== '') {
            // Um nome que aparece dos dois lados não diz nada.
            $lados = [];
            foreach (explode(';', $r['partes']) as $s) {
                if (str_contains($s, ':') && self::citada($alvo, Str::after($s, ':'))) {
                    $lados[self::lado(Str::before($s, ':')) ?? '?'] = Str::before($s, ':');
                }
            }
            $rotulo = count($lados) === 1 ? reset($lados) : null;
        }

        return $rotulo === null ? null : self::lado($rotulo);
    }

    /** A pessoa está entre as partes deste lado? O advogado vem no mesmo texto ("Advogado: X" ou "X (ADVOGADO)") e não conta. */
    private static function citada(string $alvo, string $texto): bool
    {
        $partes = array_filter(explode(',', (string) preg_replace('/\badvogad[oa]s?\s*:.*$/', '', self::limpo($texto))), fn ($x) => ! str_contains($x, '(advogad'));

        return preg_match('/(^|[^a-z])'.preg_quote($alvo, '/').'($|[^a-z])/', implode(',', $partes)) === 1;
    }

    /** @return 'autora'|'cobrada'|null */
    private static function lado(string $rotulo): ?string
    {
        $r = trim((string) preg_replace('/[^a-z]+/', ' ', self::limpo($rotulo)));

        return preg_match(self::AUTOR, $r) === 1 ? 'autora' : (preg_match(self::REU, $r) === 1 ? 'cobrada' : null);
    }

    private static function limpo(string $t): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($t))));
    }

    /**
     * A busca nacional: `$r` é o de `ResultadoBuscaNacional::montar`, com `papel` e `valor` em cada processo.
     *
     * @param  array<string, mixed>  $r
     * @return array<string, mixed>
     */
    public static function processos(array $r, bool $empresa, int $anexos = 0): array
    {
        $ela = $empresa ? 'essa empresa' : 'essa pessoa';
        $doc = $empresa ? 'CNPJ' : 'CPF';
        // Fonte sem tribunal mapeado chega com a chave interna ("trf1_pje_processos"): no laudo, só a sigla.
        $siglas = fn (array $s) => array_values(array_unique(array_map(fn ($x) => str_contains((string) $x, '_') ? mb_strtoupper(Str::before((string) $x, '_')) : (string) $x, $s)));
        $r['sem_resposta'] = $siglas((array) $r['sem_resposta']);
        $r['inconclusivos'] = array_values(array_diff($siglas((array) $r['inconclusivos']), $r['sem_resposta']));
        $r['sem_processo'] = array_values(array_diff($siglas((array) $r['sem_processo']), $r['sem_resposta'], $r['inconclusivos'], array_column((array) $r['tribunais'], 'sigla')));
        $lista = array_values((array) $r['processos']);
        $total = (int) $r['total'];
        $cobra = fn (array $p) => FichaDaPessoa::alcanca($p);
        $autora = count(array_filter($lista, fn ($p) => $p['papel'] === 'autora'));
        $contra = count(array_filter($lista, fn ($p) => $cobra($p) && $p['papel'] === 'cobrada'));
        $talvez = count(array_filter($lista, fn ($p) => $cobra($p) && $p['papel'] === null));
        // Sem classe, ou só com o recurso ("Apelação"), não se sabe o que a ação pede.
        $semClasse = $total > count($lista) || array_filter($lista, fn ($p) => blank($p['classe']) || preg_match(self::RECURSO, (string) $p['classe']) === 1) !== [];
        // O tribunal respondeu num grau e falhou no outro: também falta, e não pode entrar no "nada consta".
        $emParte = [];
        foreach ((array) ($r['avisos'] ?? []) as $a) {
            if ($a['tipo'] === 'falhou' && ! in_array($a['sigla'], (array) $r['sem_resposta'], true)) {
                $emParte[$a['sigla'].', '.$a['origem']] = $a['sigla'];
            }
        }
        $falta = [...(array) $r['sem_resposta'], ...(array) $r['inconclusivos'], ...array_keys($emParte)];
        $origens = (array) ($r['origens_por_grau'] ?? []);
        $parciais = array_keys(array_filter($origens));

        // Cobrança contra a pessoa primeiro; ação que ela mesma abriu por último.
        usort($lista, fn ($a, $b) => self::peso($a, $cobra($a)) <=> self::peso($b, $cobra($b)));

        $frases = array_filter([
            $parciais === [] ? null : 'Consulta parcial no '.implode(' e no ', $parciais).'. Pode haver outros processos.',
            $contra === 0 ? null : ($contra === 1 ? 'Um cobra uma dívida dela.' : $contra.' cobram dívidas dela.'),
            $autora === 0 ? null : 'Em '.match (true) {
                $autora === $total => $total === 1 ? 'ele' : 'todos',
                default => $autora === 1 ? 'um' : $autora,
            }.', foi ela quem entrou com a ação.',
            $falta === [] ? null : (count($falta) === 1 ? 'Faltou a resposta do '.$falta[0].'.' : count($falta).' tribunais não responderam.'),
        ]);
        $sinal = match (true) {
            $total > 0 => ['cor' => $autora === $total && $falta === [] && $parciais === [] ? 'info' : 'amarelo', 'titulo' => 'Encontramos '.self::n($total, 'processo', 'processos'),
                'frase' => implode(' ', $frases) ?: 'Veja abaixo o que cada um significa antes de fechar negócio.'],
            $falta !== [] => ['cor' => 'amarelo', 'titulo' => 'Nada encontrado onde houve resposta', 'frase' => implode(' ', $frases).' Sem essa resposta, não dá para dizer que nada consta no Brasil inteiro.'],
            default => ['cor' => 'verde', 'titulo' => 'Nenhum processo encontrado', 'frase' => 'Nenhum dos '.(int) $r['tribunais_total'].' tribunais consultados mostrou processo com este '.$doc.'.'],
        };

        $esfera = function (string $chave) use ($r, $falta): array {
            $n = (int) ($r['esferas'][$chave]['n'] ?? 0);
            $doGrupo = fn (array $siglas) => count(array_filter($siglas, fn ($s) => self::esferaDa((string) $s) === $chave));

            return match (true) {
                $n > 0 => ['consta', 'Consta, '.self::n($n, 'processo', 'processos')],
                $doGrupo($falta) > 0 => ['amarelo', 'Faltou resposta'],
                $doGrupo((array) $r['sem_processo']) === 0 => ['cinza', 'Não consultada'],
                default => ['verde', 'Nada consta'],
            };
        };
        $cobranca = match (true) {
            $contra > 0 => ['consta', 'Sim, '.self::n($contra, 'processo', 'processos')],
            $talvez > 0 => ['amarelo', self::n($talvez, 'processo', 'processos').' a conferir'],
            $semClasse || $parciais !== [] => ['cinza', 'Nenhum identificado'],
            default => ['verde', 'Não'],
        };

        $tabela = array_map(fn (array $t) => [trim($t['sigla'].', '.($t['nome'] ?? ''), ', '), 'consta', self::n((int) $t['n'], 'processo', 'processos')], (array) $r['tribunais']);
        foreach ([...(array) $r['sem_resposta'], ...array_keys($emParte)] as $s) {
            $tabela[] = [(string) $s, 'amarelo', 'Não respondeu'];
        }
        foreach ((array) $r['inconclusivos'] as $s) {
            $tabela[] = [(string) $s, 'amarelo', 'Não deu para confirmar'];
        }
        $semNada = array_values(array_diff((array) $r['sem_processo'], $emParte));
        sort($semNada, SORT_NATURAL);
        $resto = array_slice($lista, self::MAX_CARTOES);

        return [
            'onde' => 'Brasil inteiro',
            'sinal' => $sinal,
            'quadros' => array_values(array_filter([
                ['balanca', 'Tem processo na Justiça estadual?', ...$esfera('estadual')],
                ['predio', 'Tem processo na Justiça Federal?', ...$esfera('federal')],
                ['pessoas', 'Tem processo na Justiça do Trabalho?', ...$esfera('trabalhista')],
                // Sem processo, perguntar quem cobra quem não diz nada.
                $total > 0 ? ['dinheiro', 'Algum cobra uma dívida dela?', ...$cobranca] : null,
                $total > 0 ? ['perfil', 'Em algum, ela entrou com a ação?', ...match (true) {
                    $autora > 0 => ['info', 'Sim, em '.$autora],
                    default => ['cinza', 'Nenhum identificado'],
                }] : null,
                ['relogio', 'Todos os tribunais responderam?', ...match (true) {
                    $falta !== [] => ['amarelo', 'Não, '.(count($falta) === 1 ? 'faltou '.$falta[0] : 'faltaram '.count($falta))],
                    $parciais !== [] => ['amarelo', 'Resposta parcial'],
                    default => ['verde', 'Sim'],
                }],
            ])),
            'tituloPontos' => 'O que achamos e o que fazer',
            'pontos' => array_map(fn (array $p) => self::cartao($p, $cobra($p), $ela), array_slice($lista, 0, self::MAX_CARTOES)),
            'outros' => array_map(fn (array $p) => self::campos($p) + ['papel' => self::PAPEL[$p['papel'] ?? ''] ?? 'Lado não informado'], array_slice($resto, 0, self::MAX_LINHAS)),
            // O que a origem contou e não listou, mais o que passou do teto deste PDF.
            'mais' => max(0, $total - count($lista)) + max(0, count($resto) - self::MAX_LINHAS),
            'protestos' => [], 'maisProtestos' => 0,
            'tribunais' => $tabela,
            'semNada' => self::emFaixas($semNada), 'semNadaTotal' => count($semNada),
            'limite' => 'Busca pelo '.$doc.'. Processo em segredo de justiça pode não aparecer.'
                .($origens === [] ? '' : ' '.implode('. ', array_keys($origens)).'.')
                .match (true) {
                    $anexos === 0 => ' Estes tribunais mostram o resultado na tela e não emitem documento.',
                    $anexos === 1 => ' O documento que um dos tribunais emitiu está no fim deste PDF. Os outros que responderam só mostram o resultado na tela.',
                    default => " Os {$anexos} documentos que os tribunais emitiram estão no fim deste PDF. Os outros que responderam só mostram o resultado na tela.",
                },
        ];
    }

    private const PAPEL = ['autora' => 'Entrou com a ação', 'cobrada' => 'Ação contra ela'];

    private static function peso(array $p, bool $cobra): int
    {
        return ($p['papel'] === 'autora' ? 4 : ($p['papel'] === 'cobrada' ? 0 : 1)) + ($cobra ? 0 : 2);
    }

    /** @return array<string, mixed> */
    private static function cartao(array $p, bool $cobra, string $ela): array
    {
        $c = self::campos($p);
        $trabalho = self::esferaDa((string) $p['sigla']) === 'trabalhista';
        $dela = str_replace('essa', 'dessa', $ela);
        [$significa, $fazer] = match (true) {
            $p['papel'] === 'autora' => ["Foi {$ela} quem entrou com a ação, então o processo não é contra ela.", null],
            $cobra && $p['papel'] === 'cobrada' => ["É a cobrança de uma dívida {$dela}. O credor pode pedir a penhora dos bens.", self::ADVOGADO],
            $cobra => ['É a cobrança de uma dívida na Justiça. O tribunal não informou se ela cobra ou é cobrada.', self::ADVOGADO],
            $p['papel'] === 'cobrada' => ["A ação é contra {$ela}. Se virar cobrança, pode chegar aos bens.", self::ADVOGADO],
            $trabalho => ['A certidão trabalhista só mostra o número. Ela não diz se a pessoa cobra ou é cobrada.', 'Peça a certidão do processo para saber de que lado ela está.'],
            default => ['O tribunal não informou se a ação é contra ela.', 'Peça a certidão do processo para saber de que lado ela está.'],
        };

        return [
            'cor' => $p['papel'] === 'autora' ? 'info' : 'consta',
            'selo' => $p['papel'] === 'autora' ? 'Ela é a autora' : 'Consta',
            'icone' => $cobra ? 'dinheiro' : 'balanca',
            'titulo' => $c['tipo'],
            'detalhe' => array_values(array_filter([$c['linha'], $c['valor'] !== null ? 'Valor da ação: '.$c['valor'] : null])),
            'significa' => $significa, 'fazer' => $fazer,
        ];
    }

    /** @return array{tipo: string, linha: string, valor: ?string} */
    private static function campos(array $p): array
    {
        $c = LaudoImovel::processo(['numero' => (string) ($p['numero'] ?? ''), 'classe' => $p['classe'] ?? null, 'tribunal' => $p['sigla'] ?? null,
            'distribuicao' => $p['distribuicao'] ?? null, 'valor' => $p['valor'] ?? null]);

        return ['tipo' => $c['tipo'] === 'Processo' && self::esferaDa((string) ($p['sigla'] ?? '')) === 'trabalhista' ? 'Processo trabalhista' : $c['tipo'], 'valor' => $c['valor'],
            'linha' => implode(' · ', array_filter([$p['sigla'] ?? $c['tribunal'], $c['numero'] ?: 'número não informado', $c['desde'] ? 'desde '.$c['desde'] : null]))];
    }

    public static function esferaDa(string $sigla): string
    {
        return match (true) {
            str_starts_with($sigla, 'TRT') => 'trabalhista',
            str_starts_with($sigla, 'TRF') => 'federal',
            str_starts_with($sigla, 'TJ') => 'estadual',
            default => 'superior',
        };
    }

    /**
     * As certidões (trabalhista, cível, Justiça Federal, débitos federais).
     *
     * @param  list<array<string, mixed>>  $linhas  de `MontarRelatorioImovel::linhas`
     * @param  array<string, array<string, mixed>>  $blocos  o bloco de cada fonte, pela chave
     * @return array<string, mixed>
     */
    public static function certidoes(string $doc, array $linhas, array $blocos, bool $empresa, int $anexos): array
    {
        [$pergunta, $negativa, $positiva, $fazer, $limite] = self::CERTIDOES[$doc];
        $dela = $empresa ? 'dessa empresa' : 'dessa pessoa';
        $situacoes = array_column($linhas, 'situacao');
        $tem = fn (string $s) => in_array($s, $situacoes, true);
        $varias = count($linhas) > 1;
        $efeito = array_filter($linhas, fn ($l) => LaudoImovel::resultado($l) === 'Vale como negativa') !== [];
        $validades = array_values(array_filter(array_map(fn ($l) => self::data($blocos[$l['chave']]['data_validade'] ?? null), $linhas)));
        $original = $anexos > 0 ? ($anexos === 1 ? ' O documento original está logo depois deste laudo.' : ' Os documentos originais estão logo depois deste laudo.') : '';

        $sinal = match (true) {
            $tem(LeitorResultados::POSITIVA) => ['titulo' => 'Certidão positiva', 'frase' => 'O órgão encontrou registro em nome '.$dela.'.'],
            $tem(LeitorResultados::INDETERMINADA) => ['cor' => 'amarelo', 'titulo' => 'Não deu para confirmar', 'frase' => 'O órgão não deu o resultado pela internet. Isso não quer dizer que exista débito ou processo.'],
            $tem(LeitorResultados::NAO_RESPONDEU) || $tem(LeitorResultados::NAO_CONSULTADA) => ['cor' => 'amarelo', 'titulo' => 'Faltou uma certidão', 'frase' => 'As que saíram são negativas. A que faltou está marcada abaixo.'],
            $efeito => ['cor' => 'verde', 'rotulo' => 'Vale como negativa', 'titulo' => 'Positiva com efeito de negativa', 'frase' => 'Há débito, mas com a cobrança suspensa ou garantida. A lei dá a ela o mesmo efeito da negativa.'],
            default => ['cor' => 'verde', 'titulo' => $varias ? 'Certidões negativas' : 'Certidão negativa', 'frase' => 'Nada consta em nome '.$dela.'.'],
        };
        $sinal['cor'] ??= (new Semaforo)->avaliar($linhas)['cor'];
        $sinal['frase'] .= $original;

        $pior = collect($linhas)->sortBy(fn ($l) => array_search($l['situacao'], [LeitorResultados::POSITIVA, LeitorResultados::INDETERMINADA,
            LeitorResultados::NAO_RESPONDEU, LeitorResultados::NAO_CONSULTADA, LeitorResultados::NEGATIVA], true))->first();

        return [
            'onde' => self::onde($doc, $linhas),
            'sinal' => $sinal,
            'quadros' => array_values(array_filter([
                ['balanca', $pergunta, self::cor($pior), $pior['situacao'] === LeitorResultados::POSITIVA ? 'Consta' : LaudoImovel::resultado($pior)],
                // Vale até a primeira que vencer.
                $validades !== [] && ! $tem(LeitorResultados::POSITIVA) ? ['relogio', 'Até quando vale?', 'verde', 'Até '.self::primeira($validades)] : null,
            ])),
            'tituloPontos' => $varias ? 'As certidões' : 'A certidão',
            'pontos' => array_map(function (array $l) use ($blocos, $negativa, $positiva, $fazer, $dela) {
                $b = $blocos[$l['chave']] ?? [];
                $resultado = LaudoImovel::resultado($l);
                $s = $l['situacao'];
                $codigo = is_scalar($b['certidao_codigo'] ?? null) ? trim((string) $b['certidao_codigo']) : '';

                return [
                    'cor' => self::cor($l), 'icone' => 'certificado',
                    'titulo' => LaudoImovel::fonte((string) $l['rotulo']),
                    'selo' => match (true) {
                        $resultado === 'Vale como negativa' => $resultado,
                        $s === LeitorResultados::NEGATIVA => 'Negativa',
                        $s === LeitorResultados::POSITIVA => 'Positiva',
                        default => $s === LeitorResultados::INDETERMINADA ? 'A confirmar' : 'Não respondeu',
                    },
                    'detalhe' => array_filter([implode(' · ', array_filter([$codigo !== '' && mb_strlen($codigo) <= 40 ? 'Código '.$codigo : null,
                        ($em = self::data($b['emissao_data'] ?? null)) ? 'emitida em '.$em : null, ($ate = self::data($b['data_validade'] ?? null)) ? 'vale até '.$ate : null]))]),
                    'significa' => match (true) {
                        $resultado === 'Vale como negativa' => 'Há débito, mas com a cobrança suspensa ou garantida.',
                        $s === LeitorResultados::NEGATIVA => sprintf($negativa, $dela),
                        $s === LeitorResultados::POSITIVA => sprintf($positiva, $dela),
                        $s === LeitorResultados::INDETERMINADA => 'O órgão não deu o resultado pela internet.',
                        default => 'O órgão não respondeu. Isso não quer dizer que nada consta.',
                    },
                    'fazer' => match ($s) {
                        LeitorResultados::POSITIVA => $fazer,
                        LeitorResultados::INDETERMINADA => 'Peça a certidão direto no órgão.',
                        default => null,
                    },
                ];
            }, $linhas),
            'outros' => [], 'mais' => 0, 'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => $limite,
        ];
    }

    /**
     * @param  array<string, mixed>  $linha
     * @param  array<string, mixed>  $bloco
     * @param  list<array<string, mixed>>  $titulos  de `MontarRelatorioImovel::protestos`
     * @return array<string, mixed>
     */
    public static function protestos(array $linha, array $bloco, array $titulos, bool $empresa): array
    {
        $dela = $empresa ? 'dessa empresa' : 'dessa pessoa';
        $consta = $linha['situacao'] === LeitorResultados::POSITIVA;
        $negativa = $linha['situacao'] === LeitorResultados::NEGATIVA;
        $n = max((int) ($bloco['total_titulos'] ?? 0), count($titulos));
        $quantos = $n > 0 ? self::n($n, 'protesto', 'protestos') : 'protesto';
        $soma = is_numeric($bloco['valor_total'] ?? null) && (float) $bloco['valor_total'] > 0 ? 'R$ '.number_format((float) $bloco['valor_total'], 2, ',', '.') : null;

        return [
            'onde' => 'Cartórios de protesto do Brasil',
            'sinal' => match (true) {
                $consta => ['cor' => 'amarelo', 'titulo' => 'Encontramos '.$quantos, 'frase' => $soma !== null ? 'Juntos, somam '.$soma.'.' : 'Veja abaixo onde estão registrados.'],
                $negativa => ['cor' => 'verde', 'titulo' => 'Nenhum protesto encontrado', 'frase' => 'Nada consta em nome '.$dela.' nos cartórios de protesto.'],
                default => ['cor' => 'amarelo', 'titulo' => 'Não deu para confirmar', 'frase' => 'A consulta não trouxe um resultado. Isso não quer dizer que nada consta.'],
            },
            'quadros' => array_values(array_filter([
                ['recibo', 'Tem protesto em cartório?', self::cor($linha), $consta ? 'Consta'.($n > 0 ? ', '.$quantos : '') : LaudoImovel::resultado($linha)],
                $consta && $soma !== null ? ['dinheiro', 'Quanto soma?', 'consta', $soma] : null,
            ])),
            'tituloPontos' => 'O que isso significa',
            'pontos' => $consta ? [['cor' => 'consta', 'icone' => 'recibo', 'selo' => 'Consta', 'titulo' => 'Protesto em cartório', 'detalhe' => [],
                'significa' => 'Uma dívida não paga foi registrada em cartório. Quem tem protesto pode ter outras cobranças.',
                'fazer' => 'Peça o comprovante de quitação ou a carta de anuência de cada um antes de assinar.']] : [],
            'outros' => [], 'mais' => 0,
            'protestos' => array_map(fn (array $t) => [
                (string) ($t['cartorio'] ?: 'Cartório não informado'), implode('/', array_filter([$t['cidade'] ?? null, $t['uf'] ?? null])),
                self::data($t['data'] ?? null) ?? '-', isset($t['valor']) && $t['valor'] > 0 ? 'R$ '.number_format((float) $t['valor'], 2, ',', '.') : '-'], $titulos),
            'maisProtestos' => $titulos === [] ? 0 : max(0, $n - count($titulos)),
            'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => 'A consulta mostra os protestos registrados na data deste laudo.',
        ];
    }

    /**
     * Endereço mais recente (17/12/2026), contatos e endereços e localização completa (18/12/2026). O PDF e a tela da Ficha
     * usam os mesmos textos. Achar endereço não é apontamento: nada aqui é verde nem vermelho, e nunca se diz "atual", só a
     * data em que a base viu a pessoa ali. A base de localização não traz data nem ordem, e o texto diz isso.
     *
     * @param  array<string, mixed>  $e  o que `EnderecoRecentePessoa::dasBases` devolve
     * @return array<string, mixed>
     */
    public static function endereco(array $e, bool $empresa): array
    {
        $alvo = $empresa ? 'a empresa' : 'a pessoa';
        $doc = $empresa ? 'CNPJ' : 'CPF';
        $p = $e['principal'] ?? null;
        $outros = (array) ($e['outros'] ?? []);
        $telefones = (array) ($e['telefones'] ?? []);
        $emails = (array) ($e['emails'] ?? []);
        $bases = (array) ($e['bases'] ?? ['quod']);
        $local = in_array('localizacao', $bases, true);
        $quod = in_array('quod', $bases, true);
        $faltou = (array) ($e['faltou'] ?? []);
        $total = (int) ($e['total'] ?? count($outros));
        // Sem a Quod nenhuma linha tem data: a coluna some em vez de repetir "Sem data".
        $data = fn (array $x) => $x['visto_em'] ?? ($quod ? 'Sem data' : null);
        $linha = fn (array $x) => [implode(', ', array_filter([$x['rua'], $x['complemento'], $x['bairro'], $x['cidade'], $x['cep'] !== null ? 'CEP '.$x['cep'] : null])), $data($x)];
        $contatos = match (true) {
            $telefones !== [] && $emails !== [] => '. Veja os telefones e e-mails abaixo.',
            $telefones !== [] => '. Veja os telefones abaixo.',
            $emails !== [] => '. Veja os e-mails abaixo.',
            default => '.',
        };
        $avisos = array_values(array_filter([
            $faltou !== [] ? ['cor' => 'amarelo', 'icone' => 'alerta', 'selo' => 'Incompleto', 'titulo' => 'Uma das bases não respondeu', 'detalhe' => [],
                'significa' => 'Este resultado saiu só com '.($quod ? 'a Quod' : 'a base de localização').'. O valor da que faltou foi devolvido.',
                'fazer' => 'Se precisar das duas, peça de novo mais tarde.'] : null,
            ($e['nome_confere'] ?? null) === false ? ['cor' => 'amarelo', 'icone' => 'perfil', 'selo' => 'Confira', 'titulo' => 'O nome na base é outro', 'detalhe' => [],
                'significa' => 'A base traz um nome diferente do que você informou para este '.$doc.'. Pode ser mudança de nome ou número trocado.',
                'fazer' => 'Confira o número no documento antes de usar o endereço.'] : null,
            ($e['falecido'] ?? false) ? ['cor' => 'amarelo', 'icone' => 'alerta', 'selo' => 'Confira', 'titulo' => 'A base indica titular falecido', 'detalhe' => [],
                'significa' => 'O endereço pode ser o da última residência.', 'fazer' => 'Procure o inventariante ou a família.'] : null,
        ]));

        return [
            'onde' => match (true) {
                $local && $quod => 'Quod, bureau de crédito, e base privada de localização',
                $local => 'Base privada de localização',
                default => 'Quod, bureau de crédito',
            },
            'sinal' => match ($e['situacao'] ?? null) {
                'achou' => ['titulo' => 'Visto na base em '.($p['visto_em'] ?? ''), ...($e['antigo'] ?? false)
                    ? ['cor' => 'amarelo', 'rotulo' => 'Data antiga', 'frase' => 'É o mais recente '.($local ? 'entre os que têm data' : 'desta base').', mas a data tem mais de um ano. Confirme antes de ir ou de notificar.']
                    : ['cor' => 'info', 'rotulo' => 'Encontrado', 'frase' => 'É o endereço mais recente '.($local ? 'entre os que têm data' : 'desta base').'. Confirme antes de ir ou de notificar.']],
                'sem_data' => $quod
                    ? ['cor' => 'amarelo', 'rotulo' => 'Sem data', 'titulo' => 'Há endereço, mas sem data', 'frase' => 'Não dá para dizer qual é o mais recente. Veja abaixo os que a base traz.']
                    : ['cor' => 'info', 'rotulo' => 'Encontrado', 'titulo' => $total === 1 ? 'Encontramos 1 endereço' : 'Encontramos '.$total.' endereços',
                        'frase' => 'Esta base não diz a data, nem qual é o mais recente. Confirme antes de ir ou de notificar.'],
                'sem_endereco' => ['cor' => 'cinza', 'rotulo' => 'Sem endereço', 'titulo' => 'A base não tem endereço', 'frase' => 'Há cadastro deste documento, mas sem endereço'.$contatos],
                default => ['cor' => 'cinza', 'rotulo' => 'Sem cadastro', 'titulo' => 'A base não tem cadastro deste documento',
                    'frase' => 'Confira o número. Nem todo mundo tem cadastro '.($local ? 'nesta base.' : 'em bureau de crédito.')],
            },
            'tituloQuadros' => 'O endereço',
            'quadros' => $p === null ? [] : array_values(array_filter([
                ['casa', 'Rua e número', null, $p['rua']],
                $p['complemento'] !== null ? ['predio', 'Complemento', null, $p['complemento']] : null,
                $p['bairro'] !== null ? ['mapa', 'Bairro', null, $p['bairro']] : null,
                $p['cidade'] !== null ? ['mapa', 'Cidade', null, $p['cidade']] : null,
                $p['cep'] !== null ? ['enviar', 'CEP', null, $p['cep']] : null,
                ['relogio', 'Visto na base em', null, $p['visto_em']],
                $local && $quod ? ['lista', 'Aparece em', null, ($p['bases'] ?? 1) > 1 ? 'Duas bases' : 'Uma base'] : null,
            ])),
            'tituloPontos' => 'Antes de usar', 'pontos' => $avisos,
            'outrosEnderecos' => array_map($linha, $outros),
            'tituloOutros' => match (true) {
                $p === null => 'Endereços na base',
                $local => 'Outros endereços',
                default => 'Outros endereços recentes',
            },
            'telefones' => array_map(fn ($t) => [$t['numero'], $data($t)], $telefones),
            'emails' => array_map(fn (string $x) => [$x, null], $emails),
            'outros' => [], 'mais' => 0, 'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => ($local
                ? 'Informação de base privada'.($quod ? ', uma delas a Quod, bureau de crédito' : ' de localização').'. Não é certidão. '
                : 'Informação da Quod, bureau de crédito, que é base privada. Não é certidão. ')
                .($p === null ? '' : 'A data é a última vez que a base viu '.$alvo.' ali, não a prova de que continua no lugar. ').'Use só para o motivo informado no pedido.',
        ];
    }

    /**
     * Capacidade financeira (29/12/2026): score com cada negativação, ou renda estimada. É estimativa de bureau, então a renda
     * nunca sai verde nem vermelha, e o score só pinta pelo que existe de dívida.
     *
     * @param  array<string, mixed>  $c  `resultado.credito`
     * @return array<string, mixed>
     */
    public static function credito(array $c, bool $empresa): array
    {
        $doc = $empresa ? 'CNPJ' : 'CPF';
        $quadro = fn (string $icone, string $rotulo, mixed $valor) => filled($valor) ? [$icone, $rotulo, null, (string) $valor] : null;
        $vazio = ['pontos' => [], 'outros' => [], 'mais' => 0, 'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0, 'onde' => 'Bureau de crédito'];
        if (($c['tipo'] ?? null) === 'renda') {
            $achou = ($c['situacao'] ?? null) === 'achou';

            return $vazio + [
                'sinal' => $achou
                    ? ['cor' => 'info', 'rotulo' => 'Estimativa', 'titulo' => filled($c['renda'] ?? null) ? 'Renda estimada de '.$c['renda'].' por mês' : 'A base tem dados de renda',
                        'frase' => 'É estimativa do bureau, não comprovação. Peça o comprovante de renda antes de decidir.']
                    : ['cor' => 'cinza', 'rotulo' => 'Sem renda na base', 'titulo' => 'A base não tem renda estimada', 'frase' => 'Não quer dizer que a pessoa não tem renda. Peça o comprovante.'],
                'tituloQuadros' => 'A renda',
                'quadros' => array_values(array_filter([$quadro('dinheiro', 'Renda estimada', $c['renda'] ?? null), $quadro('casa', 'Renda da família', $c['familiar'] ?? null),
                    $quadro('lista', 'Classe econômica', $c['classe'] ?? null), $quadro('perfil', 'Profissão na base', $c['profissao'] ?? null)])),
                'limite' => 'Informação de bureau de crédito, base privada. Não é certidão nem comprovante. Use só para o motivo informado no pedido.',
            ];
        }
        $total = (int) ($c['total'] ?? 0);
        $protestos = (int) ($c['protestos'] ?? 0);
        $score = is_numeric($c['score'] ?? null) ? $c['score'].(filled($c['faixa'] ?? null) ? ' ('.$c['faixa'].')' : '') : null;
        $frase = $score === null ? 'A base não informou o score.' : "Score {$score}, estimativa do bureau.";

        return $vazio + [
            'sinal' => match (true) {
                $total > 0 => ['cor' => 'amarelo', 'rotulo' => 'Consta', 'titulo' => self::n($total, 'dívida negativada', 'dívidas negativadas').(filled($c['valor_total'] ?? null) ? ', '.$c['valor_total'] : ''), 'frase' => $frase.' Peça o comprovante de quitação ou do acordo.'],
                ($c['situacao'] ?? null) === 'consta' => ['cor' => 'amarelo', 'rotulo' => 'Consta', 'titulo' => 'A base indica título protestado', 'frase' => $frase.' Para ver data, valor e cartório, consulte os protestos.'],
                default => ['cor' => 'verde', 'rotulo' => 'Nada consta', 'titulo' => 'Nenhuma negativação neste '.$doc, 'frase' => $frase],
            },
            'tituloQuadros' => 'O crédito',
            'quadros' => array_values(array_filter([$quadro('cartao', 'Score', $score), $quadro('alerta', 'Negativações', $total ?: 'Nenhuma'),
                $quadro('dinheiro', 'Valor total', $c['valor_total'] ?? null), $protestos > 0 ? $quadro('documento', 'Títulos protestados', $protestos) : null])),
            'dividas' => array_values((array) ($c['dividas'] ?? [])),
            'maisDividas' => max(0, $total - count((array) ($c['dividas'] ?? []))),
            'limite' => 'Informação de bureau de crédito, base privada. Não é certidão nem decisão de crédito. Protesto em cartório tem consulta própria. Use só para o motivo informado no pedido.',
        ];
    }

    /** Mesmos campos e avisos na ficha, na página do pedido e no PDF. */
    public static function empresas(array $dados): array
    {
        $mes = static fn ($v) => preg_match('/^(\d{4})[-\/]?(\d{2})/', (string) $v, $m) ? $m[2].'/'.$m[1] : 'Não informado';
        $exato = ($dados['confianca'] ?? '') === 'EXATO';
        $lista = [];
        foreach (['ativas' => 'Vínculo na base', 'encerradas' => 'Vínculo encerrado'] as $grupo => $rotulo) {
            foreach ($dados[$grupo] ?? [] as $empresa) {
                $nome = $empresa['razao_social'] ?? null;
                $entrada = $empresa['entrada'] ?? '';
                $campos = ['CNPJ' => \App\Support\Documento::formatar($empresa['cnpj'] ?? '')];
                if (filled($nome)) {
                    $campos += array_filter([
                        'Situação da empresa' => $empresa['situacao'] ?? null,
                        'Qualificação' => $empresa['qualificacao'] ?? null,
                        'Entrada' => $entrada ? preg_replace('/^(\d{4})-(\d{2})-(\d{2})$/', '$3/$2/$1', $entrada) : null,
                        'Município e UF' => implode('/', array_filter([$empresa['municipio'] ?? null, $empresa['uf'] ?? null])),
                    ]);
                }
                if ($grupo === 'encerradas') {
                    $campos['Saída detectada'] = $mes($empresa['saida_detectada_em'] ?? null);
                }
                $lista[] = ['nome' => $nome ?: 'Empresa não detalhada', 'vinculo' => $rotulo,
                    'campos' => array_map(fn ($k, $v) => ['rotulo' => $k, 'valor' => $v], array_keys($campos), array_values($campos))];
            }
        }
        $competencia = $mes($dados['competencia'] ?? null);
        $confianca = ! $lista ? 'Nenhum vínculo' : ($exato ? 'Vínculo exato' : 'Possível vínculo');

        return [
            'onde' => 'Receita Federal · Base de '.$competencia,
            'sinal' => ['cor' => 'info', 'rotulo' => $confianca,
                'titulo' => $lista ? (count($lista) === 1 ? '1 empresa encontrada' : count($lista).' empresas encontradas') : 'Nenhuma empresa encontrada',
                'frase' => $exato ? 'A busca usa o CNPJ completo.' : 'A Receita publica só parte do CPF e a busca combina essa parte com o nome completo.'],
            'empresas' => $lista, 'quadros' => [], 'pontos' => [], 'outros' => [], 'mais' => 0,
            'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => 'A base é mensal. A saída indica o mês em que o vínculo deixou de aparecer. Até 8 empresas recebem detalhes. As demais aparecem pelo CNPJ.',
        ];
    }

    /**
     * CPF pelo nome (18/12/2026): todos os candidatos, sem dizer qual é o procurado. A tela usa os mesmos textos.
     *
     * @param  array<string, mixed>  $c  o que `CandidatosPorNome::montar` devolve
     * @return array<string, mixed>
     */
    public static function candidatos(array $c): array
    {
        $lista = (array) ($c['lista'] ?? []);
        $n = count($lista);
        $mais = (int) ($c['total_base'] ?? 0) > $n;

        return [
            'onde' => 'Base privada de localização',
            'sinal' => $n === 0
                ? ['cor' => 'cinza', 'rotulo' => 'Nada encontrado', 'titulo' => 'A base não achou ninguém com este nome', 'frase' => 'Confira a grafia e tente o nome completo, sem abreviar.']
                : ['cor' => $n === 1 ? 'info' : 'amarelo', 'rotulo' => $n === 1 ? 'Encontrado' : 'Confira qual é', 'titulo' => $n === 1 ? '1 pessoa com este nome' : $n.' pessoas com este nome',
                    'frase' => 'Nome igual não é a mesma pessoa. Confira a data de nascimento antes de usar o CPF.'
                        .($mais ? ' A base achou '.number_format((int) $c['total_base'], 0, ',', '.').' e mostrou só estas: um nome mais completo reduz a lista.' : '')],
            'quadros' => [], 'pontos' => [], 'candidatos' => $lista,
            'outros' => [], 'mais' => 0, 'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => 'Informação de base privada. Não é certidão e não prova que o CPF é de quem você procura. Use só para o motivo informado no pedido.',
        ];
    }

    /** @param list<array<string, mixed>> $linhas */
    public static function registros(string $doc, array $linhas, array $blocos): array
    {
        $sancoes = $doc === 'sancoes';
        $estados = array_count_values(array_column($linhas, 'situacao'));
        $achados = $estados[LeitorResultados::POSITIVA] ?? 0;
        $faltam = count($linhas) - $achados - ($estados[LeitorResultados::NEGATIVA] ?? 0);
        $incompleto = $faltam > 0 || $linhas === [];
        $icone = $sancoes ? 'balanca' : 'recibo';
        $cor = $achados || $incompleto ? 'amarelo' : 'verde';

        return [
            'onde' => $sancoes ? 'Cadastros de sanções e listas restritivas' : 'Dívida ativa e pendências federais',
            'sinal' => ['cor' => $cor, 'titulo' => $achados ? 'Há registros a conferir' : ($incompleto ? 'Consulta incompleta' : 'Nada consta nas fontes consultadas'),
                'frase' => $incompleto ? 'Há fontes sem resposta conclusiva.' : 'Resultado das bases consultadas na data do pedido.'],
            'quadros' => [[$icone, 'Fontes com apontamentos', $cor, (string) $achados], ['relogio', 'Sem conclusão', $faltam ? 'amarelo' : 'verde', (string) $faltam]],
            'tituloPontos' => 'Resultado por fonte',
            'pontos' => array_map(function (array $l) use ($icone, $sancoes, $blocos) {
                $positivo = $l['situacao'] === LeitorResultados::POSITIVA;

                return [
                    'cor' => $positivo && $sancoes ? 'amarelo' : self::cor($l), 'icone' => $icone,
                    'titulo' => LaudoImovel::fonte($l['rotulo']),
                    'selo' => $positivo && $sancoes ? 'A conferir' : LaudoImovel::resultado($l),
                    'detalhe' => self::detalhesRegistro($l['chave'], $blocos[$l['chave']] ?? [], $positivo),
                    'significa' => $positivo && $sancoes ? 'Confirme a identidade antes de atribuir o registro.' : null,
                    'fazer' => null,
                ];
            }, $linhas),
            'outros' => [], 'mais' => 0, 'protestos' => [], 'maisProtestos' => 0, 'tribunais' => [], 'semNada' => [], 'semNadaTotal' => 0,
            'limite' => $sancoes ? 'Uma coincidência de nome pode ser de um homônimo.' : 'Esta consulta não substitui a certidão de regularidade fiscal.',
        ];
    }

    /** @return list<string> */
    private static function detalhesRegistro(string $chave, array $bloco, bool $positivo): array
    {
        if ($chave === 'pgfn_devedores') {
            $total = $bloco['total_divida'] ?? null;

            return array_values(array_filter([
                $positivo && is_numeric($total) ? 'Total na PGFN de R$ '.number_format((float) $total, 2, ',', '.') : null,
                ! empty($bloco['posicao']) ? 'Posição da base em '.(self::data($bloco['posicao']) ?? $bloco['posicao']) : null,
            ]));
        }
        if (! $positivo) {
            return [];
        }
        if ($chave === 'cadin_nacional') {
            $dados = \App\Services\Relatorios\DestaqueRelatorio::de($chave, $bloco);

            return array_values(array_filter([$dados['valor'], ...$dados['fatos']]));
        }

        $detalhes = [];
        foreach ((array) ($bloco['registros'] ?? []) as $registro) {
            $campos = array_intersect_key((array) $registro, array_flip(['nome_informado', 'nome', 'name', 'tipo', 'orgao_sancionador', 'processo', 'program', 'list', 'reference_number']));
            $linha = implode(' · ', array_filter($campos, 'is_scalar'));
            if ($linha !== '') {
                $detalhes[] = $linha;
            }
        }

        return $detalhes;
    }

    private static function cor(array $linha): string
    {
        $cor = LaudoImovel::corDaLinha($linha);

        return $cor === 'cinza' ? 'amarelo' : $cor;
    }

    private static function onde(string $doc, array $linhas): string
    {
        $uf = $doc === 'certidao-civel-tj' && preg_match('/_tj(dft|[a-z]{2})(_|$)/', (string) ($linhas[0]['chave'] ?? ''), $m) === 1 ? strtoupper($m[1] === 'dft' ? 'df' : $m[1]) : null;

        return match ($doc) {
            'certidao-trabalhista' => 'Tribunal Superior do Trabalho',
            'certidao-justica-federal' => 'Justiça Federal',
            'debitos-federais' => 'Receita Federal e dívida ativa da União',
            default => 'Tribunal de Justiça'.($uf !== null ? ', '.Uf::nome($uf) : ''),
        };
    }

    /** "15/12/2026", "15/12/2026 14:20" ou "2026-12-15T...", sempre como 15/12/2026. */
    public static function data(mixed $v): ?string
    {
        $v = is_scalar($v) ? (string) $v : '';

        return match (true) {
            preg_match('~^(\d{2}/\d{2}/\d{4})~', $v, $m) === 1 => $m[1],
            preg_match('~^(\d{4})-(\d{2})-(\d{2})~', $v, $m) === 1 => "{$m[3]}/{$m[2]}/{$m[1]}",
            default => null,
        };
    }

    /** @param  list<string>  $datas  dd/mm/aaaa */
    private static function primeira(array $datas): string
    {
        usort($datas, fn ($a, $b) => implode('', array_reverse(explode('/', $a))) <=> implode('', array_reverse(explode('/', $b))));

        return $datas[0];
    }

    /** "TRT1, TRT2, TRT3, TRT7" vira "TRT1 a TRT3, TRT7": com 24 TRTs, a lista cabe em duas linhas. @param list<string> $siglas @return list<string> */
    private static function emFaixas(array $siglas): array
    {
        $saida = $faixa = [];
        $fechar = function () use (&$saida, &$faixa): void {
            $saida = [...$saida, ...(count($faixa) > 2 ? [$faixa[0].' a '.end($faixa)] : $faixa)];
            $faixa = [];
        };
        foreach ($siglas as $s) {
            $segue = $faixa !== [] && preg_match('/^(TR[TF])(\d+)$/', $s, $m) === 1 && end($faixa) === $m[1].((int) $m[2] - 1);
            if (! $segue) {
                $fechar();
            }
            $faixa[] = $s;
        }
        $fechar();

        return $saida;
    }

    private static function n(int $n, string $um, string $varios): string
    {
        return number_format($n, 0, ',', '.').' '.($n === 1 ? $um : $varios);
    }
}
