<?php

namespace App\Support\Api;

use App\Models\User;
use App\Services\Api\Contracts\EspecificacaoApi;
use App\Services\Api\ExemplosConsultaApi;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Marca;
use App\Support\TextoDoc;
use App\Support\Uf;
use Illuminate\Support\Carbon;

/**
 * Página canônica da documentação de UMA API (21/11/2026, aprovada pelo Felipe no protótipo).
 *
 * ══ Mesmas seções, mesma ordem, em toda API ══
 *
 * Como funciona · Requisição · Resposta · Preço · Erros · Limites · Próximos passos. O que varia
 * de uma API para outra entra numa SUBSEÇÃO fixa dentro delas (Cobertura, Detalhes, Por UF), nunca
 * numa seção nova: o integrador que leu uma página sabe onde está cada coisa em todas as outras.
 * `DocsSecoesCanonicasTest` prova que o `<h2>` é idêntico nas páginas públicas.
 *
 * ══ Tudo vem da spec ══
 *
 * Esta classe só arruma o que a `EspecificacaoApi` declara para a view apresentar; contrato escrito
 * aqui seria uma segunda verdade. As exceções são canônicas por definição (cabeçalhos HTTP, fluxo
 * orçar/pedir/acompanhar, versionamento) e valem igual para toda API.
 *
 * Ganchos opcionais, lidos por `method_exists` como `cobertura()`:
 * - `observacaoLimites(): ?string` · texto sob os números de limites. Sem ele, só os números: o
 *   texto fixo de antes ("a origem varrendo os cartórios") aparecia até na CNDT.
 * - `exemploConcluido(): ?array` · `data[0]` do 200, o MESMO que o OpenAPI publica
 *   (`EspecificacaoApiBase`). Sem ele o exemplo é gerado de `camposResposta()`, com valores
 *   ilustrativos, e a legenda diz isso.
 * - `unidadeDePreco(): string` · "consulta" por padrão; o TJGO cobra por página.
 * - `precosReferenciaPorUf()`, `cobertura()`, `coberturaTribunais()` · subseções Por UF e Cobertura.
 */
final class PaginaEndpointApi
{
    public const SECOES = [
        'como-funciona' => 'Como funciona',
        'requisicao' => 'Requisição',
        'resposta' => 'Resposta',
        'preco' => 'Preço',
        'erros' => 'Erros',
        'limites' => 'Limites',
        'proximos' => 'Próximos passos',
    ];

    public const ESTADOS = [
        EspecificacaoApi::DISPONIVEL => ['Disponível', 'ok'],
        EspecificacaoApi::BETA => ['Beta', 'beta'],
        EspecificacaoApi::EM_CONSTRUCAO => ['Em construção', 'obra'],
    ];

    private const CLASSE_CODIGO = 'epd-c';

    public function __construct(
        private readonly ExemplosConsultaApi $exemplos,
        private readonly ExemplosDeCodigoApi $codigos,
    ) {}

    /**
     * @param  array<string, float|null>  $precos  na área logada, os DESTA conta (o controller passa o
     *                                             `user_id`); na doc pública, os do avulso
     * @param  array<string, mixed>|null  $cobertura
     * @return array<string, mixed>
     */
    public function montar(EspecificacaoApi $spec, array $precos, ?array $cobertura, string $baseApi, bool $precosDaConta = false, ?User $conta = null): array
    {
        $coberturaTribunais = method_exists($spec, 'coberturaTribunais') ? $spec->coberturaTribunais() : null;
        $par = PrecoVitrineApi::de($spec);
        // `limites()` mede latência no banco (`LatenciaFonteService`): uma leitura só por página.
        $limites = $spec->limites();
        $unidade = method_exists($spec, 'unidadeDePreco') ? (string) $spec->unidadeDePreco() : 'consulta';
        $preco = $this->preco($spec, $precos, $par, $unidade, $precosDaConta);
        $preco['volume'] = $this->volume($par, $conta);
        $campos = $this->arvoreDeCampos($spec->camposResposta());
        [$aviso, $detalhes] = $this->notas($spec->notas());
        $exemplo202 = $spec->exemploResposta();
        $precoExemplo = (float) ($exemplo202['header']['price'] ?? $par['avulso'] ?? ($preco['valores'] !== [] ? min($preco['valores']) : 0.0));
        $aceito = (array) ($exemplo202['data'][0] ?? ['protocolo' => '4713', 'estado' => 'processando', 'consultar_em' => '/v1/consultas/4713', 'intervalo_consulta_segundos' => 10]);

        [$estadoRotulo, $estadoTom] = self::ESTADOS[$spec->estado()] ?? self::ESTADOS[EspecificacaoApi::EM_CONSTRUCAO];

        return [
            'cabecalho' => [
                'orgao' => $spec->orgao(),
                'nome' => $spec->nome(),
                'resumo' => $spec->resumo(),
                'estado' => $estadoRotulo,
                'estado_tom' => $estadoTom,
                'metodo' => $spec->metodo(),
                'caminho' => $spec->caminho(),
                'url' => rtrim($baseApi, '/').$spec->caminho(),
                'versao' => $spec->versao(),
                'fatos' => $this->fatos($limites, array_keys($precos), $preco, $par, $unidade, $cobertura, $coberturaTribunais),
            ],
            'aviso' => $aviso,
            'descricao' => array_map(fn (string $p) => $this->html($p), $spec->descricao()),
            'fluxo' => $this->fluxo($spec),
            'cobertura' => $cobertura,
            'cobertura_nota' => $this->notaCobertura($cobertura),
            'cobertura_tribunais' => $coberturaTribunais,
            'detalhes' => $detalhes,
            'cabecalhos_http' => [
                ['nome' => 'Authorization', 'tipo' => 'string', 'regra' => 'obrigatório', 'tom' => 'req',
                    'descricao' => $this->html('`Bearer SEU_TOKEN`, com acesso a esta API. Crie o token em Tokens.')],
                ['nome' => 'Content-Type', 'tipo' => 'string', 'regra' => 'obrigatório', 'tom' => 'req',
                    'descricao' => $this->html('Sempre `application/json`.')],
            ],
            'parametros' => $this->parametros($spec->parametros()),
            'acompanhar_url' => rtrim($baseApi, '/').'/'.$spec->versao().'/consultas/{protocolo}',
            'campos' => $campos['arvore'],
            'total_campos' => $campos['folhas'],
            'preco' => $preco,
            'erros' => $this->codigos->classes(),
            'limites' => $this->limites($spec, $limites),
            'exemplos' => $this->cards($spec, $limites, $baseApi, $campos['arvore'], $aceito, $precoExemplo, $par),
            'codigos' => $this->cardDeCodigos($campos['arvore'], $aceito, $precoExemplo),
            'indice' => $this->indice($coberturaTribunais !== null, $detalhes !== [], $preco['lista'] !== [], $preco['volume'] !== null),
        ];
    }

    /** Realce de sintaxe no servidor, sem `innerHTML`: escapa antes de marcar. */
    public static function realce(string $bruto, bool $json): string
    {
        $seguro = htmlspecialchars($bruto, ENT_NOQUOTES, 'UTF-8');

        if (! $json) {
            return preg_replace_callback(
                '/((?:^|[ \t])\/\/[^\n]*)|("(?:[^"\\\\\n]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')/mu',
                fn (array $m) => ($m[1] ?? '') !== ''
                    ? '<span class="epd-sx-c">'.$m[1].'</span>'
                    : '<span class="epd-sx-s">'.$m[2].'</span>',
                $seguro,
            ) ?? $seguro;
        }

        return preg_replace_callback(
            '/("(?:[^"\\\\]|\\\\.)*")(\s*:)?|\b(true|false|null)\b|(-?\d+(?:\.\d+)?)/u',
            function (array $m) {
                if (($m[1] ?? '') !== '') {
                    return '<span class="'.(($m[2] ?? '') !== '' ? 'epd-sx-k' : 'epd-sx-s').'">'.$m[1].'</span>'.($m[2] ?? '');
                }
                if (($m[3] ?? '') !== '') {
                    return '<span class="epd-sx-b">'.$m[3].'</span>';
                }

                return '<span class="epd-sx-n">'.$m[4].'</span>';
            },
            $seguro,
        ) ?? $seguro;
    }

    public static function reais(float $valor): string
    {
        return 'R$ '.number_format($valor, 2, ',', '.');
    }

    public static function json(array $valor): string
    {
        return (string) json_encode($valor, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ── cabeçalho ───────────────────────────────────────────────────────────────────────────

    /** @return list<array{rotulo: string, valor: string, nota: string}> */
    private function fatos(array $limites, array $chaves, array $preco, ?array $par, string $unidade, ?array $cobertura, ?array $tribunais): array
    {
        $validos = $preco['valores'];

        $fatoPreco = match (true) {
            $par !== null => ['valor' => self::reais($par['avulso']), 'nota' => ($par['escada'] !== null ? 'até '.self::reais($par['atacado']).' por volume' : 'preço fixo').($par['emolumento'] ? ', mais emolumento' : '')],
            $validos === [] => ['valor' => 'A definir', 'nota' => 'preço ainda não publicado'],
            count($validos) === 1 => ['valor' => self::reais((float) reset($validos)), 'nota' => 'por '.$unidade],
            default => ['valor' => self::reais(min($validos)), 'nota' => 'a partir de, varia por UF'],
        };

        $p50 = $limites['latencia_p50_s'] ?? null;
        $p95 = $limites['latencia_p95_s'] ?? null;

        return [
            ['rotulo' => 'Preço'] + $fatoPreco,
            ['rotulo' => 'Tempo', 'valor' => $p50 ? self::duracao((int) $p50) : 'Não medido', 'nota' => $p50 ? 'p95 '.($p95 ? self::duracao((int) $p95) : 'não medido') : 'falta amostra'],
            ['rotulo' => 'Entrega', 'valor' => 'Assíncrona', 'nota' => 'protocolo, depois GET'],
            ['rotulo' => 'Cobertura'] + $this->fatoCobertura($chaves, $preco, $cobertura, $tribunais),
        ];
    }

    /** @return array{valor: string, nota: string} */
    private function fatoCobertura(array $chaves, array $preco, ?array $cobertura, ?array $tribunais): array
    {
        if ($cobertura !== null) {
            return ['valor' => $cobertura['ufs_vendaveis'].' de '.$cobertura['ufs'].' UFs', 'nota' => number_format((int) $cobertura['cartorios'], 0, ',', '.').' cartórios'];
        }

        if ($tribunais !== null) {
            $linhas = collect($tribunais['linhas'] ?? []);

            return ['valor' => $linhas->count().' tribunais', 'nota' => $linhas->pluck('uf')->unique()->count().' UFs, CNPJ e CPF'];
        }

        if (count($preco['lista']) > 1) {
            return ['valor' => count(array_filter($preco['lista'], fn ($l) => $l['valor'] !== null)).' UFs', 'nota' => $preco['por_referencia'] ? 'com referência de preço' : 'com preço publicado'];
        }

        if (count($chaves) === 1 && Uf::valida((string) $chaves[0])) {
            return ['valor' => Uf::nome((string) $chaves[0]), 'nota' => 'consulta estadual'];
        }

        return ['valor' => 'Nacional', 'nota' => 'todo o Brasil'];
    }

    private function notaCobertura(?array $cobertura): ?string
    {
        if ($cobertura === null) {
            return null;
        }

        $data = ! empty($cobertura['medida_em']) ? Carbon::parse($cobertura['medida_em'])->format('d/m/Y') : null;

        return 'Cobertura medida na origem'.($data ? ' em '.$data : '').': '
            .number_format((int) $cobertura['cartorios'], 0, ',', '.').' cartórios, '
            .(int) $cobertura['indisponiveis'].' indisponíveis na medição.';
    }

    // ── notas ───────────────────────────────────────────────────────────────────────────────

    /**
     * Crítico vira o aviso do topo (custa dinheiro); atenção e informação viram "Detalhes".
     * A ordem dentro do nível é a da spec: os itens se referem uns aos outros.
     *
     * @return array{0: list<array{titulo: string, paragrafos: list<string>}>, 1: list<array{titulo: string, paragrafos: list<string>}>}
     */
    private function notas(array $notas): array
    {
        $formatar = fn (array $n) => [
            'titulo' => rtrim((string) $n['titulo'], " .\t"),
            'paragrafos' => array_map(fn (string $p) => $this->html($p), (array) ($n['paragrafos'] ?? [])),
        ];

        $aviso = [];
        $atencao = [];
        $info = [];
        foreach ($notas as $nota) {
            match ($nota['nivel'] ?? 'info') {
                'critico' => $aviso[] = $formatar($nota),
                'atencao' => $atencao[] = $formatar($nota),
                default => $info[] = $formatar($nota),
            };
        }

        return [$aviso, array_merge($atencao, $info)];
    }

    // ── fluxo ───────────────────────────────────────────────────────────────────────────────

    /** @return list<array{passo: string, rotulo: string, rota: string, custo: string, texto: string, ancora: string}> */
    private function fluxo(EspecificacaoApi $spec): array
    {
        $v = $spec->versao();

        return [
            ['passo' => 'orcar', 'rotulo' => 'Orçar', 'rota' => 'POST /'.$v.'/orcamento/'.$spec->slug(), 'custo' => 'grátis',
                'texto' => $this->html('Preço exato da sua conta e disponibilidade.'), 'ancora' => 'preco'],
            ['passo' => 'pedir', 'rotulo' => 'Pedir', 'rota' => $spec->metodo().' '.$spec->caminho(), 'custo' => 'cobra',
                'texto' => $this->html('Responde `202` com o protocolo.'), 'ancora' => 'requisicao'],
            ['passo' => 'acompanhar', 'rotulo' => 'Acompanhar', 'rota' => 'GET /'.$v.'/consultas/{protocolo}', 'custo' => 'grátis',
                'texto' => $this->html('Repita no intervalo indicado até sair do `202`.'), 'ancora' => 'resposta'],
        ];
    }

    // ── requisição ──────────────────────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    private function parametros(array $parametros): array
    {
        return array_map(function (array $p) {
            [$regra, $tom] = match (true) {
                (bool) ($p['obrigatorio'] ?? false) => ['obrigatório', 'req'],
                (bool) ($p['obrigatorio_pf'] ?? false) => ['obrigatório para CPF', 'cond'],
                default => ['opcional', ''],
            };

            return [
                'nome' => (string) $p['nome'],
                'tipo' => (string) ($p['tipo'] ?? 'string'),
                'regra' => $regra,
                'tom' => $tom,
                'descricao' => $this->html((string) ($p['descricao'] ?? '')),
            ];
        }, $parametros);
    }

    // ── resposta ────────────────────────────────────────────────────────────────────────────

    /**
     * A lista plana da spec (notação de ponto) vira árvore: campo com filhos ganha a lista
     * recolhida "N atributos". Prefixo que a spec não declarou nasce como nó sem descrição, para
     * nenhum campo ficar órfão.
     *
     * @return array{arvore: list<array<string, mixed>>, folhas: int}
     */
    private function arvoreDeCampos(array $campos): array
    {
        $info = [];
        $filhos = ['' => []];

        $pai = fn (string $caminho) => ($corte = strrpos($caminho, '.')) === false ? '' : substr($caminho, 0, $corte);
        $garantir = function (string $caminho) use (&$garantir, &$info, &$filhos, $pai) {
            if ($caminho === '' || isset($info[$caminho])) {
                return;
            }
            $garantir($pai($caminho));
            $info[$caminho] = ['caminho' => $caminho, 'tipo' => str_ends_with($caminho, '[]') ? 'array' : 'objeto', 'descricao' => null, 'nulo' => false];
            $filhos[$pai($caminho)][] = $caminho;
            $filhos[$caminho] ??= [];
        };

        foreach ($campos as $campo) {
            $caminho = (string) $campo['caminho'];
            $garantir($pai($caminho));
            if (! isset($info[$caminho])) {
                $filhos[$pai($caminho)][] = $caminho;
                $filhos[$caminho] ??= [];
            }
            $info[$caminho] = [
                'caminho' => $caminho,
                'tipo' => (string) ($campo['tipo'] ?? 'string'),
                'descricao' => isset($campo['descricao']) ? $this->html((string) $campo['descricao']) : null,
                'nulo' => (bool) ($campo['nulo'] ?? false),
            ];
        }

        $folhas = 0;
        $montar = function (string $no) use (&$montar, $info, $filhos, &$folhas): array {
            $saida = [];
            foreach ($filhos[$no] ?? [] as $caminho) {
                $sub = $montar($caminho);
                if ($sub === []) {
                    $folhas++;
                }
                $corte = strrpos($caminho, '.');
                $saida[] = $info[$caminho] + [
                    'nome' => $corte === false ? $caminho : substr($caminho, $corte + 1),
                    'filhos' => $sub,
                    'busca' => mb_strtolower($caminho.' '.$info[$caminho]['tipo'].' '.strip_tags((string) $info[$caminho]['descricao'])),
                ];
            }

            return $saida;
        };

        return ['arvore' => $montar(''), 'folhas' => $folhas];
    }

    /** Valor ilustrativo de um campo, pelo tipo declarado. */
    private function valorDeExemplo(array $no): mixed
    {
        if ($no['filhos'] !== []) {
            $objeto = [];
            foreach ($no['filhos'] as $filho) {
                $objeto[rtrim($filho['nome'], '[]')] = $this->valorDeExemplo($filho);
            }

            return str_ends_with($no['caminho'], '[]') || str_contains($no['tipo'], 'array') ? [$objeto] : $objeto;
        }

        $tipo = mb_strtolower($no['tipo']);

        return match (true) {
            str_contains($tipo, 'bool') => false,
            str_contains($tipo, 'array') => str_contains($tipo, 'string') ? ['string'] : [],
            str_contains($tipo, 'int') => 0,
            str_contains($tipo, 'number') || str_contains($tipo, 'float') || str_contains($tipo, 'decimal') => 0.0,
            str_contains($tipo, 'iso 8601') || str_contains($tipo, 'data') => '2026-01-01T00:00:00-03:00',
            str_contains($tipo, 'string(2)') => 'SP',
            str_contains($tipo, 'object') || str_contains($tipo, 'objeto') => new \stdClass,
            default => 'string',
        };
    }

    /** @return array{0: array<string, mixed>, 1: bool} `data[0]` do 200 e se veio da spec */
    private function resultado(EspecificacaoApi $spec, array $arvore): array
    {
        if (method_exists($spec, 'exemploConcluido') && is_array($real = $spec->exemploConcluido())) {
            return [$real, true];
        }

        $objeto = [];
        foreach ($arvore as $no) {
            // `site_receipts` mora na raiz do envelope, fora de `data` (o próprio campo diz isso).
            if (str_starts_with($no['caminho'], 'site_receipts')) {
                continue;
            }
            $objeto[rtrim($no['nome'], '[]')] = $this->valorDeExemplo($no);
        }

        return [$objeto, false];
    }

    // ── preço ───────────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function preco(EspecificacaoApi $spec, array $precos, ?array $par, string $unidade, bool $daConta): array
    {
        $validos = array_filter($precos, fn ($p) => $p !== null);
        $referencia = $spec->integravel() && method_exists($spec, 'precosReferenciaPorUf') ? $spec->precosReferenciaPorUf() : [];
        $porReferencia = array_filter($referencia, fn ($p) => $p !== null) !== [];
        $tabela = $porReferencia ? $referencia : $precos;
        $comValor = array_filter($tabela, fn ($p) => $p !== null);
        $emolumento = $par !== null && $par['emolumento'];

        $lista = [];
        if (count($comValor) > 1) {
            $menor = min($comValor);
            $maior = max($comValor);
            foreach ($tabela as $uf => $valor) {
                $lista[] = ['uf' => (string) $uf, 'valor' => $valor === null ? null : (float) $valor,
                    'extremo' => $valor === null ? null : ($valor === $menor ? 'min' : ($valor === $maior ? 'max' : null))];
            }
        }

        $topo = [];
        if ($par !== null && $par['escada'] !== null) {
            // Desconto por volume no mês (07/12/2026): as três faixas, com as divisas do contador.
            $d = $par['divisas'];
            $de = $par['contador'] === 'cartorio' ? 'atos' : 'chamadas';
            $n = fn (int $v): string => number_format($v, 0, ',', '.');
            $topo[] = ['rotulo' => 'Padrão', 'valor' => self::reais($par['escada']['padrao']), 'nota' => '1 a '.$n($d['padrao'])." {$de} no mês"];
            $topo[] = ['rotulo' => 'Volume', 'valor' => self::reais($par['escada']['volume']), 'nota' => $n($d['padrao'] + 1).' a '.$n($d['volume'])." {$de}"];
            $topo[] = ['rotulo' => 'Atacado', 'valor' => self::reais($par['escada']['atacado']), 'nota' => 'a partir de '.$n($d['volume'] + 1).' '.$de];
        } elseif ($par !== null) {
            $topo[] = ['rotulo' => 'Preço', 'valor' => self::reais($par['avulso']), 'nota' => 'por '.$unidade.', preço fixo'];
        } elseif ($validos === []) {
            $topo[] = ['rotulo' => 'Preço', 'valor' => 'A definir', 'nota' => 'ainda não publicado'];
        } elseif (count($validos) === 1) {
            $topo[] = ['rotulo' => 'Preço', 'valor' => self::reais((float) reset($validos)), 'nota' => 'por '.$unidade];
        }

        $semValor = array_keys(array_filter($tabela, fn ($p) => $p === null));
        if ($lista !== []) {
            $valores = array_values($comValor);
            sort($valores);
            $meio = intdiv(count($valores), 2);
            $mediana = count($valores) % 2 ? $valores[$meio] : ($valores[$meio - 1] + $valores[$meio]) / 2;
            $ufMenor = (string) array_search(min($comValor), $comValor, true);
            $ufMaior = (string) array_search(max($comValor), $comValor, true);
            $nome = $porReferencia ? 'referência' : 'total';
            $topo[] = ['rotulo' => 'Menor '.$nome.' por UF', 'valor' => self::reais(min($comValor)), 'nota' => $ufMenor];
            $topo[] = ['rotulo' => 'Maior '.$nome.' por UF', 'valor' => self::reais(max($comValor)), 'nota' => $ufMaior.' · mediana '.self::reais($mediana)];
        }

        $lead = match (true) {
            $emolumento => 'Nossa taxa por pedido, mais o emolumento que o cartório cobra por lei estadual. O valor exato vem do orçamento, que não cobra.',
            $unidade !== 'consulta' => 'Preço por '.$unidade.' consultada. O valor exato vem do orçamento, que não cobra.',
            $validos === [] => 'Preço ainda não publicado para esta API. O orçamento informa preço e disponibilidade, sem cobrar.',
            $lista !== [] => 'O preço varia por UF. O valor exato da sua conta vem do orçamento, que não cobra.',
            $par !== null && $par['escada'] !== null => 'Preço por chamada pelo canal API, pela faixa de volume da sua conta no mês. O valor exato vem do orçamento, que não cobra.',
            default => 'Preço único por consulta pelo canal API. O valor exato da sua conta vem do orçamento, que não cobra.',
        };

        $nota = [];
        if ($daConta && $lista !== []) {
            // Logado, a lista já é o preço desta conta (tier, plano, acordo): dizer "avulso" aqui era
            // a doc contradizendo a fatura.
            $nota[] = $porReferencia
                ? 'Referência por UF da sua conta: menor emolumento medido na UF, execução aplicável e a sua taxa. O orçamento calcula sobre o imóvel do pedido.'
                : 'Preços da sua conta por UF'.($emolumento ? ', com emolumento, execução aplicável e a taxa do seu plano.' : '.');
        } elseif ($porReferencia && $par !== null) {
            $nota[] = 'Total de referência por UF na faixa Padrão: menor emolumento medido na UF, execução aplicável e a taxa de '.self::reais($par['avulso']).'. O emolumento muda conforme o município e o cartório; o orçamento calcula sobre o imóvel do pedido.';
        } elseif ($emolumento && $lista !== []) {
            $nota[] = 'Total por UF na faixa Padrão, com emolumento, execução aplicável e a taxa de '.self::reais($par['avulso']).'.';
        } elseif ($emolumento && $validos !== []) {
            $nota[] = 'Exemplo de total na faixa Padrão, já com o emolumento: '.self::reais((float) min($validos)).'. O emolumento muda conforme o cartório.';
        }
        if ($semValor !== [] && $lista !== []) {
            $nota[] = $porReferencia
                ? 'Sem referência: '.implode(', ', $semValor).'. O orçamento do imóvel informa preço e disponibilidade, sem cobrar.'
                : 'Fora da venda: '.implode(', ', $semValor).'. A origem devolve emolumento R$ 0,00, que é preço desconhecido; o orçamento responde `disponivel: false`.';
        }
        $nota[] = 'Acordos vigentes prevalecem.';

        return [
            'lead' => $this->html($lead),
            'topo' => $topo,
            'lista' => $lista,
            'por_referencia' => $porReferencia,
            'valores' => array_values(array_map('floatval', $validos)),
            'nota' => $this->html(implode(' ', $nota)),
            'unidade' => $unidade,
            'da_conta' => $daConta,
        ];
    }

    /**
     * A seção "Desconto por volume" de todo endpoint com faixa (Felipe, 07 e 08/12/2026: "em TODOS os
     * endpoints uma seção na área de preços dedicada a explicar"): a tabela regressiva com o preço
     * DESTE endpoint, quanto sai no mês em três volumes, as regras e, logado, a faixa da conta.
     * Os números saem da mesma escada que cobra (`PrecoVitrineApi`, `VolumeMensal`).
     *
     * @return array<string, mixed>|null
     */
    private function volume(?array $par, ?User $conta): ?array
    {
        if ($par === null || $par['escada'] === null) {
            return null;
        }
        $cartorio = $par['contador'] === 'cartorio';
        $eixo = $cartorio ? EixoFranquia::VOLUME_CARTORIO : EixoFranquia::VOLUME_API;
        $d = $par['divisas'];
        $n = fn (int $v): string => number_format($v, 0, ',', '.');
        $nomes = ['padrao' => 'Padrão', 'volume' => 'Volume', 'atacado' => 'Atacado'];

        $linha = null;
        $atual = null;
        if ($conta !== null) {
            $noMes = app(VolumeMensal::class)->noMes($conta, $eixo);
            $posicao = $noMes + 1;
            $atual = VolumeMensal::faixa($eixo, $posicao);
            $proxima = VolumeMensal::proximaFaixaEm($eixo, $posicao);
            $unidade = $cartorio ? ($noMes === 1 ? 'ato de cartório' : 'atos de cartório') : ($noMes === 1 ? 'chamada' : 'chamadas');
            $seguinte = $atual === 'padrao' ? 'Volume' : 'Atacado';
            $linha = "{$n($noMes)} {$unidade} neste mês: o próximo sai na faixa {$nomes[$atual]}. "
                .($proxima === null ? 'Você já está na faixa mais barata.' : "{$seguinte} a partir do {$n($proxima)}º.");
        }

        $quantidades = [
            'padrao' => '1 a '.$n($d['padrao']),
            'volume' => $n($d['padrao'] + 1).' a '.$n($d['volume']),
            'atacado' => $n($d['volume'] + 1).' em diante',
        ];
        $faixas = [];
        foreach ($nomes as $chave => $nome) {
            $faixas[] = ['nome' => $nome, 'quantidade' => $quantidades[$chave], 'preco' => self::reais($par['escada'][$chave]), 'atual' => $chave === $atual];
        }

        $unidadePlural = $cartorio ? 'atos' : 'chamadas';
        $exemplos = [];
        foreach ($cartorio ? [$d['padrao'], 30, 100] : [$d['padrao'], $d['volume'], 10000] as $qtd) {
            $total = VolumeMensal::totalNoMes($eixo, $par['escada'], $qtd);
            $exemplos[] = ['quantidade' => $n($qtd).' '.$unidadePlural, 'total' => self::reais($total), 'media' => self::reais($total / $qtd)];
        }

        $regras = [
            $cartorio
                ? 'Soma toda a sua conta (todos os usuários e tokens), na plataforma e na API, com todos os produtos de cartório.'
                : 'Soma toda a sua conta (todos os usuários e tokens), só as chamadas pela API. Cartório tem contador próprio.',
            'Só o que passa de cada faixa fica mais barato. O que já foi cobrado não muda de preço quando a conta sobe de faixa.',
            'Recomeça no dia 1º, à meia-noite de Brasília.',
            'Estorno não conta e libera a posição. Orçamento e acompanhamento também não contam.',
        ];
        if ($cartorio) {
            $regras[] = 'Emolumento do cartório à parte, pela tabela do estado. A faixa vale só para a nossa taxa.';
        }

        return [
            'titulo' => 'Desconto por volume',
            'coluna' => $cartorio ? 'Atos no mês' : 'Chamadas no mês',
            'preco_coluna' => $cartorio ? 'Taxa por pedido' : 'Preço por chamada',
            'faixas' => $faixas,
            'exemplos' => $exemplos,
            'exemplo_nota' => $cartorio ? 'Só a taxa, sem o emolumento.' : null,
            'regras' => $regras,
            'link' => Marca::urlApi('/precos-por-volume'),
            'conta' => $linha,
        ];
    }

    // ── limites ─────────────────────────────────────────────────────────────────────────────

    /** @return array{numeros: list<array{rotulo: string, valor: string}>, observacao: ?string} */
    private function limites(EspecificacaoApi $spec, array $l): array
    {
        $seg = fn ($v) => $v ? self::duracao((int) $v) : 'não medido';
        $observacao = method_exists($spec, 'observacaoLimites') ? $spec->observacaoLimites() : null;

        return [
            'numeros' => [
                ['rotulo' => 'Típico', 'valor' => $seg($l['latencia_p50_s'] ?? null)],
                ['rotulo' => 'p95', 'valor' => $seg($l['latencia_p95_s'] ?? null)],
                ['rotulo' => 'Teto', 'valor' => ! empty($l['teto_hora']) ? $l['teto_hora'].' por hora' : 'sem teto declarado'],
                ['rotulo' => 'Timeout', 'valor' => $seg($l['timeout_maximo_s'] ?? null)],
            ],
            'observacao' => $observacao ? $this->html($observacao) : null,
        ];
    }

    public static function duracao(int $segundos): string
    {
        return match (true) {
            $segundos >= 7200 => round($segundos / 3600, 1).' h',
            $segundos >= 180 => (int) round($segundos / 60).' min',
            default => $segundos.' s',
        };
    }

    // ── cards de exemplo ────────────────────────────────────────────────────────────────────

    /** @return array<string, array<string, mixed>> */
    private function cards(EspecificacaoApi $spec, array $limites, string $base, array $arvore, array $aceito, float $preco, ?array $par): array
    {
        $passos = $this->exemplos->passos($spec, $base);
        [$resultado, $real] = $this->resultado($spec, $arvore);
        $temRecibo = collect($arvore)->contains(fn ($no) => str_starts_with($no['caminho'], 'site_receipts'));
        $documento = rtrim($base, '/').'/'.$spec->versao().'/consultas/4713/documento';

        $card = function (string $passo, string $metodo, string $caminho, array $respostas) use ($passos) {
            $codigos = [];
            foreach ($passos[$passo] as $lang => $ex) {
                $codigos[$lang] = $ex + ['html' => self::realce($ex['codigo'], false)];
            }
            $resp = [];
            foreach ($respostas as $r) {
                $texto = self::json($r['json']);
                $resp[] = ['id' => $r['id'], 'texto' => $texto, 'html' => self::realce($texto, true),
                    'linhas' => substr_count($texto, "\n") + 1, 'legenda' => $this->html($r['legenda'])];
            }

            return ['passo' => $passo, 'metodo' => $metodo, 'caminho' => $caminho, 'codigos' => $codigos, 'respostas' => $resp];
        };

        $v = $spec->versao();
        $exemploPedido = $spec->exemploRequisicao();
        $documentoAlvo = preg_replace('/\D/', '', (string) ($exemploPedido['cpf_cnpj'] ?? '12345678000190'));
        $emolumento = $par !== null && $par['emolumento'];
        $motivo = $emolumento ? 'emolumentos_e_servico' : 'cobranca_avulsa';
        $orcamento = ExemplosDeCodigoApi::envelope(200, 'OK', [[
            'consulta' => ['slug' => $spec->slug(), 'nome' => $spec->nome(), 'estado' => $spec->estado(),
                'metodo' => $spec->metodo(), 'caminho' => $spec->caminho(), 'versao' => $v],
            'alvo' => ['documento' => '***'.substr($documentoAlvo, -4), 'tipo_pessoa' => strlen($documentoAlvo) === 11 ? 'PF' : 'PJ',
                'uf' => $exemploPedido['uf'] ?? null],
            'disponivel' => true,
            'motivo' => null,
            'motivo_codigo' => null,
            'campos_faltando' => [],
            'preco' => [
                'total' => $preco,
                'moeda' => 'BRL',
                'estimado' => false,
                'desconto_plano_percentual' => 0.0,
                'motivo' => $motivo,
                'justificativa' => ($emolumento ? 'O valor inclui os emolumentos do cartório e a cobrança pelo serviço.' : 'Aplica-se o preço avulso desta consulta na API.')
                    .' O plano não possui cota para esta consulta. O orçamento não reserva cota; preço e disponibilidade serão revalidados na execução.',
                'piso_minimo_aplicado' => false,
            ],
            'cota' => ['status' => 'plano_sem_cota', 'eixo' => null, 'limite' => null, 'restante' => null,
                'unidades_necessarias' => 1, 'origem' => 'plano', 'unidades_previstas' => 0, 'reservada' => false],
            'limites' => $limites,
        ]]);

        return [
            'pedir' => $card('pedir', $spec->metodo(), $spec->caminho(), [
                ['id' => (string) ($spec->exemploResposta()['code'] ?? 202), 'json' => $spec->exemploResposta(),
                    'legenda' => 'Este passo cobra. Guarde `protocolo` e use `consultar_em` no GET.'],
            ]),
            'acompanhar' => $card('acompanhar', 'GET', '/'.$v.'/consultas/{protocolo}', [
                ['id' => '200', 'json' => ExemplosDeCodigoApi::envelope(200, 'OK', [$resultado], billable: true, price: $preco, recibos: $temRecibo ? [$documento] : []),
                    'legenda' => ($real ? 'Exemplo de resultado.' : 'Exemplo gerado a partir dos campos, com valores ilustrativos.').' `billable: true` se refere ao pedido original, não a um novo desconto.'],
                ['id' => '202', 'json' => ExemplosDeCodigoApi::envelope(202, 'Consulta em execução.', [$aceito], billable: true, price: $preco),
                    'legenda' => 'Ainda processando. Aguarde `intervalo_consulta_segundos` e repita o GET, sem novo POST.'],
            ]),
            'orcar' => $card('orcar', 'POST', '/'.$v.'/orcamento/'.$spec->slug(), [
                ['id' => '200', 'json' => $orcamento,
                    'legenda' => 'Orçar não cobra: `header.price` é 0. Use sempre `data[0].preco.total`; o exemplo usa uma conta sem cota.'],
            ]),
        ];
    }

    /** @return array{inicial: int, paineis: list<array<string, mixed>>} */
    private function cardDeCodigos(array $arvore, array $aceito, float $preco): array
    {
        $resumo = [];
        foreach (['status', 'nada_consta', 'provisorio', 'total_registros', 'mensagem'] as $chave) {
            foreach ($arvore as $no) {
                if ($no['caminho'] === $chave) {
                    $resumo[$chave] = $this->valorDeExemplo($no);
                }
            }
        }
        if ($resumo === []) {
            $resumo = ['mensagem' => 'string'];
        }

        $paineis = [];
        foreach ($this->codigos->classes() as $linha) {
            foreach ($linha['codigos'] as $codigo) {
                $ex = $this->codigos->exemplo((int) $codigo, $preco, $resumo, $aceito);
                $texto = self::json($ex['json']);
                $paineis[] = ['codigo' => (int) $codigo, 'classe' => $ex['classe'], 'html' => self::realce($texto, true),
                    'texto' => $texto, 'legenda' => $this->html($ex['legenda'].' Mensagem genérica do código; a real pode trazer o texto da origem.')];
            }
        }

        return ['inicial' => $this->codigos->codigoInicial(), 'paineis' => $paineis];
    }

    // ── índice ──────────────────────────────────────────────────────────────────────────────

    /** @return list<array{id: string, rotulo: string, sub: bool}> */
    private function indice(bool $cobertura, bool $detalhes, bool $porUf, bool $volume = false): array
    {
        $subs = [
            'como-funciona' => array_filter([$cobertura ? ['cobertura', 'Cobertura'] : null, $detalhes ? ['detalhes', 'Detalhes'] : null]),
            'requisicao' => [['cabecalhos', 'Cabeçalhos'], ['corpo', 'Corpo']],
            'resposta' => [['acompanhar', 'Acompanhar'], ['retorno', 'Retorno']],
            'preco' => array_values(array_filter([$volume ? ['volume', 'Desconto por volume'] : null, $porUf ? ['por-uf', 'Por UF'] : null])),
        ];

        $indice = [];
        foreach (self::SECOES as $id => $rotulo) {
            if ($id === 'proximos') {
                continue;
            }
            $indice[] = ['id' => $id, 'rotulo' => $rotulo, 'sub' => false];
            foreach ($subs[$id] ?? [] as [$subId, $subRotulo]) {
                $indice[] = ['id' => $subId, 'rotulo' => $subRotulo, 'sub' => true];
            }
        }

        return $indice;
    }

    private function html(string $texto): string
    {
        return (string) TextoDoc::formatar($texto, self::CLASSE_CODIGO);
    }
}
