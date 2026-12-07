<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Providers\Concerns\ColetaPaginasDaOrigem;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * PM-SP / Corpo de Bombeiros — AVCB/CLCB/TAACB por ENDEREÇO, direto da consulta pública do Via Fácil
 * Bombeiros (`viafacil2.policiamilitar.sp.gov.br/sgsci`), no lugar da revenda InfoSimples
 * (`pm/sp/licenca-bombeiros`, R$ 0,20). Contrato: `docs/provedores/bombeiros-sp/bombeiros-sp.md`.
 *
 * ASP.NET, sem login, aberto ao IPv4 da VPS. O fluxo é o da tela, na ordem do navegador:
 *
 *  1. `GET Publico/PesquisarAVCBLogradouro.aspx` → sessão, campos ocultos e o captcha (PNG inline,
 *     4 caracteres, mais `Captcha$hdnCpt`).
 *  2. `GET AjaxHandlers/PesquisarLogradouroHandler.ashx?Logradouro=…&Municipio=…` → a lista de
 *     logradouros (busca por CONTÉM, sem acento), cada linha com código do logradouro e do
 *     município. Vai só o NOME, sem o tipo: a própria tela manda desconsiderar "Rua, Avenida…".
 *  3. `POST` do formulário com o captcha lido pelo 2Captcha (custo NOSSO). Captcha errado responde
 *     "O texto informado está diferente do texto gerado pelo sistema" → outro desafio.
 *  4. `GET Publico/PesquisarAVCBLogradouro.aspx?codigoLogradouro=…&codigoMunicipio=…&numero=…` →
 *     "DETALHES DO AVCB Nº …" (positivo) ou "Nenhum registro encontrado." (nada consta).
 *
 * 🔴 **Logradouro só por correspondência EXATA do nome.** A busca é por "contém": "ALFREDO PUJOL"
 * devolve também "RUA DOUTOR ALFREDO PUJOL FILHO", e um logradouro inexistente ainda devolve
 * vizinhos parecidos. Chutar a linha mais próxima entregaria o AVCB de OUTRO imóvel. Sem nome exato
 * → `fatal` com estorno e até 3 nomes parecidos da base como sugestão, nunca nada consta. O TIPO da
 * via também conta desde 07/12/2026 (ver `avaliarLogradouros`). O bairro não muda o resultado
 * (medido): o mesmo código em dois bairros devolve o mesmo detalhe.
 *
 * `price` = tentativas de OCR × `custo_captcha`, em R$ — nunca o preço de venda.
 */
class BombeirosSpProvider implements ConsultaProvider
{
    use ColetaPaginasDaOrigem;

    private const CAPTCHA_ERRADO = 'diferente do texto gerado pelo sistema';

    private const NADA_CONSTA = 'Nenhum registro encontrado';

    /** Abreviação do tipo → tipo por extenso, para "Av." e "AVENIDA" serem a mesma via. */
    private const TIPO_CANONICO = [
        'R' => 'RUA', 'AV' => 'AVENIDA', 'AVN' => 'AVENIDA', 'AL' => 'ALAMEDA', 'PC' => 'PRACA',
        'PCA' => 'PRACA', 'TV' => 'TRAVESSA', 'TRV' => 'TRAVESSA', 'EST' => 'ESTRADA', 'ESTR' => 'ESTRADA',
        'ROD' => 'RODOVIA', 'VLA' => 'VIELA', 'LGO' => 'LARGO', 'LG' => 'LARGO', 'VD' => 'VIADUTO',
        'PQ' => 'PARQUE', 'PSG' => 'PASSAGEM', 'VL' => 'VILA', 'AC' => 'ACESSO', 'CAM' => 'CAMINHO',
        'JD' => 'JARDIM',
    ];

    /** Semelhança mínima (similar_text, %) para um nome da base virar sugestão. Medido: 74-97 parecidos, até 50 não. */
    private const SEMELHANCA_SUGESTAO = 60;

    /** Tipos de logradouro (e abreviações) que não fazem parte do NOME. */
    private const TIPOS = [
        'RUA', 'R', 'AVENIDA', 'AV', 'AVN', 'ALAMEDA', 'AL', 'PRACA', 'PC', 'PCA', 'TRAVESSA', 'TV',
        'TRV', 'ESTRADA', 'EST', 'ESTR', 'RODOVIA', 'ROD', 'VIELA', 'VLA', 'LARGO', 'LGO', 'LG',
        'VIADUTO', 'VD', 'PARQUE', 'PQ', 'PRAIA', 'PASSAGEM', 'PSG', 'VIA', 'VILA', 'VL', 'BECO',
        'ACESSO', 'AC', 'CAMINHO', 'CAM', 'PATIO', 'PONTE', 'JARDIM', 'JD',
    ];

    public function __construct(private TwoCaptcha $ocr = new TwoCaptcha) {}

    public function nome(): string
    {
        return 'bombeiros_sp';
    }

    /**
     * @param  array{endereco?:string, municipio?:string, numero?:string}  $params
     */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $this->zerarPaginas();

        $logradouro = trim((string) ($params['endereco'] ?? ''));
        $municipio = trim((string) ($params['municipio'] ?? ''));
        $numero = trim((string) ($params['numero'] ?? ''));

        if ($logradouro === '' || $municipio === '' || $numero === '') {
            return new RespostaProvider('fatal', 422, ['_faltando' => 'endereco'],
                'A consulta de AVCB não foi feita: o endereço do alvo está incompleto. O valor volta ao seu saldo.',
                billable: false, price: 0.0);
        }

        $base = rtrim((string) config('consultas.providers.bombeiros_sp.base_url'), '/').'/';
        $url = $base.'Publico/PesquisarAVCBLogradouro.aspx';
        $cliente = $this->cliente(new CookieJar, $url);
        $nome = $this->nomeSemTipo($logradouro);

        try {
            $formulario = $cliente->get($url)->body();
            $lista = $cliente->get($base.'AjaxHandlers/PesquisarLogradouroHandler.ashx', [
                'Logradouro' => $nome,
                'Municipio' => $this->ascii($municipio),
                'PesquisaPublica' => 'true',
            ])->body();
        } catch (\Throwable $e) {
            return $this->falha('O Via Fácil Bombeiros não respondeu: '.$e->getMessage(), 0.0);
        }

        ['candidatos' => $candidatos, 'sugestoes' => $sugestoes, 'ambiguo' => $ambiguo]
            = $this->avaliarLogradouros($lista, $logradouro, $municipio);

        if ($candidatos === []) {
            // `fatal` com a origem tendo respondido, e não `erro_participante`: este NÃO estorna, e a
            // frase promete o valor de volta. Com o endereço digitado (`avcb_imovel`) o nome errado é
            // o caso comum; repetir dá o mesmo "não localizado", então também não retenta. As
            // sugestões saem da MESMA lista que a origem devolveu (sem chamada nem captcha a mais).
            $frase = $ambiguo
                ? "Há mais de uma via chamada \"{$logradouro}\" em {$municipio} na base do Corpo de Bombeiros: "
                    .implode('; ', $sugestoes).'. Informe o tipo (Rua, Avenida...) para não trazermos a licença de outro imóvel.'
                : "O logradouro \"{$logradouro}\" não foi localizado em {$municipio} na base do Corpo de Bombeiros."
                    .($sugestoes !== [] ? ' Nomes parecidos na base: '.implode('; ', $sugestoes).'.' : '')
                    .' Confira o endereço do alvo.';

            return new RespostaProvider('fatal', 200,
                ['_motivo' => $ambiguo ? 'logradouro_ambiguo' : 'logradouro_nao_localizado', '_sugestoes' => $sugestoes],
                $frase.' O valor volta ao seu saldo.',
                billable: false, price: 0.0, origemRespondeu: true, semRetentativa: true);
        }

        $tentativas = max(1, (int) config('consultas.providers.bombeiros_sp.tentativas_captcha', 3));
        $custo = (float) config('consultas.providers.bombeiros_sp.custo_captcha', 0.01);
        $gasto = 0.0;
        $aceito = false;

        for ($i = 1; $i <= $tentativas && ! $aceito; $i++) {
            if ($i > 1) {
                try {
                    $formulario = $cliente->get($url)->body();
                } catch (\Throwable $e) {
                    return $this->falha('O Via Fácil Bombeiros não respondeu: '.$e->getMessage(), $gasto);
                }
            }

            if (preg_match('#data:image/png;base64,([A-Za-z0-9+/=]+)#', $formulario, $imagem) !== 1) {
                return $this->falha('O formulário do Via Fácil Bombeiros veio sem o captcha.', $gasto);
            }

            $resposta = $this->ocr->resolverImagem($imagem[1], ['min' => 4, 'max' => 4]);
            $gasto += $custo;

            if ($resposta === null || $resposta === '') {
                continue;
            }

            $primeiro = $candidatos[0];
            $corpo = array_merge($this->camposOcultos($formulario), [
                'MunicipioPesquisa' => $primeiro['codigo_municipio'],
                'txtLogradouroPesquisa' => $nome,
                'txtNumero' => $numero,
                'Captcha$txtCaptcha' => mb_strtoupper($resposta),
                'btnPesquisar' => 'Pesquisar',
                'MunicipioPesquisaSelecionado' => $primeiro['municipio'],
                'MunicipioPesquisaSelecionadoCodigo' => $primeiro['codigo_municipio'],
            ]);

            try {
                $post = $cliente->asForm()->post($url, $corpo);
            } catch (\Throwable $e) {
                return $this->falha('O Via Fácil Bombeiros não respondeu à pesquisa: '.$e->getMessage(), $gasto);
            }

            if ($post->status() === 200 && str_contains($post->body(), self::CAPTCHA_ERRADO)) {
                continue;
            }

            if ($post->status() !== 200) {
                return $this->falha("O Via Fácil Bombeiros respondeu a pesquisa com HTTP {$post->status()}.", $gasto);
            }

            $aceito = true;
        }

        if (! $aceito) {
            return $this->falha("O captcha do Via Fácil Bombeiros não foi resolvido em {$tentativas} tentativas.", $gasto);
        }

        // O mesmo logradouro pode ter mais de um código (raro). Cada detalhe é um GET sem custo; o
        // primeiro que tiver licença decide, e só "nenhum registro" em TODOS afirma o nada consta.
        foreach ($candidatos as $candidato) {
            $query = [
                'codigoLogradouro' => $candidato['codigo_logradouro'],
                'codigoMunicipio' => $candidato['codigo_municipio'],
                'endereco' => $candidato['endereco'],
                'bairro' => $candidato['bairro'],
                'numero' => $numero,
                'tipo' => '',
            ];

            try {
                $detalhe = $cliente->get($url, $query);
            } catch (\Throwable $e) {
                return $this->falha('O Via Fácil Bombeiros não abriu o detalhe: '.$e->getMessage(), $gasto);
            }

            $pagina = $detalhe->body();
            $publicavel = ['logradouro' => $candidato['endereco'], 'numero' => $numero, 'municipio' => $candidato['municipio']];

            if ($detalhe->status() === 200 && ($licenca = $this->licenca($pagina)) !== null) {
                $this->coletarPagina('Licença do Corpo de Bombeiros: detalhe', 'GET', $url, $publicavel, $detalhe);

                return new RespostaProvider('sucesso', 200, $this->envelope(200, [$licenca]),
                    billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
            }

            if ($detalhe->status() !== 200 || ! str_contains($pagina, self::NADA_CONSTA)) {
                return $this->falha("O Via Fácil Bombeiros respondeu o detalhe num formato não reconhecido (HTTP {$detalhe->status()}).", $gasto);
            }

            $this->coletarPagina('Licença do Corpo de Bombeiros: nenhum registro', 'GET', $url, $publicavel, $detalhe);
        }

        $mensagem = 'Nenhuma licença AVCB/CLCB/TAACB emitida pelo Via Fácil Bombeiros para este endereço.';

        return new RespostaProvider('nao_encontrado', 200, $this->envelope(612, [], $mensagem), $mensagem,
            billable: false, price: round($gasto, 4), paginas: $this->paginasColetadas(), origemRespondeu: true);
    }

    /**
     * Lê a lista de logradouros da origem e decide quais vias atendem o pedido.
     *
     * 🔴 O TIPO conta (07/12/2026). Em Itapecerica da Serra a base tem "RUA AVENIDA QUINZE DE
     * NOVEMBRO" e "RUA QUINZE DE NOVEMBRO": descartar o tipo dos dois lados levava "Avenida Quinze de
     * Novembro, 100" à CLCB da RUA, outro imóvel. Com tipo digitado, só via do mesmo tipo (abreviação
     * equivale ao extenso), ou a via cujo NOME começa pelo tipo digitado ("RUA AVENIDA ..."). Sem tipo,
     * nome igual em vias de tipos diferentes é ambíguo: devolve as opções, nunca adivinha.
     *
     * Sem via aceita, sugere até 3 nomes parecidos da mesma cidade, da própria lista (a busca da origem
     * já devolve os vizinhos por palavra).
     *
     * @return array{candidatos: list<array{codigo_logradouro: string, codigo_municipio: string, municipio: string, bairro: string, endereco: string}>, sugestoes: list<string>, ambiguo: bool}
     */
    private function avaliarLogradouros(string $lista, string $logradouro, string $municipio): array
    {
        preg_match_all(
            "/SelecionarEnderecoPesquisaPublica\\('(\\d+)',\\s*'(\\d+)',\\s*'([^']*)',\\s*'([^']*)',\\s*'([^']*)'/",
            $lista, $linhas, PREG_SET_ORDER,
        );

        [$tipoPedido, $nomePedido] = $this->partes($logradouro);
        $municipioPedido = $this->ascii($municipio);
        $aceitas = [];
        $daCidade = [];

        foreach ($linhas as [, $codLog, $codMun, $mun, $bairro, $endereco]) {
            $endereco = html_entity_decode($endereco, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $mun = html_entity_decode($mun, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if ($this->ascii($mun) !== $municipioPedido) {
                continue;
            }

            $daCidade[$endereco] ??= $this->partes($endereco)[1];
            [$tipoBase, $nomeBase] = $this->partes($endereco);
            $aceita = $tipoPedido === null
                ? $nomeBase === $nomePedido
                : ($nomeBase === $nomePedido && ($tipoBase === null || $tipoBase === $tipoPedido))
                    || $nomeBase === $tipoPedido.' '.$nomePedido;

            if ($aceita) {
                $aceitas[$codLog] ??= [
                    'codigo_logradouro' => $codLog,
                    'codigo_municipio' => $codMun,
                    'municipio' => $mun,
                    'bairro' => html_entity_decode($bairro, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                    'endereco' => $endereco,
                    'tipo' => $tipoBase,
                ];
            }
        }

        $tipos = array_unique(array_map(fn ($via) => $via['tipo'], $aceitas));
        if ($tipoPedido === null && count($tipos) > 1) {
            return [
                'candidatos' => [],
                'sugestoes' => array_values(array_unique(array_map(fn ($via) => $via['endereco'], $aceitas))),
                'ambiguo' => true,
            ];
        }

        if ($aceitas !== []) {
            $vias = array_map(function ($via) {
                unset($via['tipo']);

                return $via;
            }, array_values($aceitas));

            return [
                'candidatos' => array_slice($vias, 0, max(1, (int) config('consultas.providers.bombeiros_sp.max_candidatos', 3))),
                'sugestoes' => [],
                'ambiguo' => false,
            ];
        }

        return ['candidatos' => [], 'sugestoes' => $this->parecidos($daCidade, $nomePedido), 'ambiguo' => false];
    }

    /**
     * @param  array<string, string>  $daCidade  endereço da base → nome sem tipo, na ordem da origem
     * @return list<string>
     */
    private function parecidos(array $daCidade, string $nomePedido): array
    {
        $notas = [];
        $ordem = 0;
        foreach ($daCidade as $endereco => $nome) {
            similar_text($nomePedido, $nome, $pct);
            if ($pct >= self::SEMELHANCA_SUGESTAO) {
                $notas[] = [$pct, $ordem, $endereco];
            }
            $ordem++;
        }
        usort($notas, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_slice(array_map(fn ($n) => $n[2], $notas), 0, 3);
    }

    /**
     * Tipo (por extenso) e nome de um logradouro, sem acento e em caixa alta. Só a PRIMEIRA palavra é
     * tipo: em "RUA AVENIDA QUINZE DE NOVEMBRO" o nome da via é "AVENIDA QUINZE DE NOVEMBRO".
     *
     * @return array{0: ?string, 1: string}
     */
    private function partes(string $logradouro): array
    {
        $palavras = explode(' ', $this->ascii($logradouro));
        if (count($palavras) > 1 && in_array($palavras[0], self::TIPOS, true)) {
            $tipo = array_shift($palavras);

            return [self::TIPO_CANONICO[$tipo] ?? $tipo, implode(' ', $palavras)];
        }

        return [null, implode(' ', $palavras)];
    }

    /** @return array<string, string>|null */
    private function licenca(string $pagina): ?array
    {
        if (preg_match('/DETALHES DO\s*<label id="lblDescricao">([^<]*)<\/label>\s*<b>\s*([^<]*?)\s*<\/b>/i', $pagina, $cabecalho) !== 1) {
            return null;
        }

        $rotulo = function (string $id) use ($pagina): ?string {
            if (preg_match('/<label id="'.$id.'"[^>]*>(.*?)<\/label>/is', $pagina, $m) !== 1) {
                return null;
            }
            $texto = $this->texto($m[1]);

            return $texto === '' ? null : $texto;
        };

        return array_filter([
            'tipo_licenca' => $this->texto($cabecalho[1]),
            // Grafia e prefixo da revenda ("numero_licensa", "Nº 830671"): a fonte já trata os dois.
            'numero_licensa' => $this->texto($cabecalho[2]),
            'situacao' => $rotulo('lblSituacao'),
            'endereco' => $rotulo('lblLogradouro'),
            'complemento' => $rotulo('lblComplemento'),
            'municipio' => $rotulo('lblMunicipio'),
            'bairro' => $rotulo('lblBairro'),
            'ocupacao' => $rotulo('lblOcupacao'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** "R. Alfredo Pujol" → "ALFREDO PUJOL": ASCII maiúsculo, sem pontuação e sem o tipo inicial. */
    private function nomeSemTipo(string $logradouro): string
    {
        $palavras = explode(' ', $this->ascii($logradouro));

        if (count($palavras) > 1 && in_array($palavras[0], self::TIPOS, true)) {
            array_shift($palavras);
        }

        return implode(' ', $palavras);
    }

    private function ascii(string $texto): string
    {
        $limpo = preg_replace('/[^A-Z0-9 ]/', ' ', mb_strtoupper(Str::ascii($texto))) ?? '';

        return trim((string) preg_replace('/\s+/', ' ', $limpo));
    }

    /** @return array<string, string> */
    private function camposOcultos(string $html): array
    {
        preg_match_all('/<input[^>]*>/i', $html, $tags);
        $campos = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/type="?hidden/i', $tag) !== 1 || preg_match('/name="([^"]+)"/i', $tag, $nome) !== 1) {
                continue;
            }

            $campos[html_entity_decode($nome[1])] = preg_match('/value="([^"]*)"/i', $tag, $valor) === 1
                ? html_entity_decode($valor[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : '';
        }

        return $campos;
    }

    private function texto(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')), " \u{a0}");
    }

    /** Envelope no formato da InfoSimples — `code`, `data`, `header.requested_at`. */
    private function envelope(int $code, array $data, ?string $mensagem = null): array
    {
        return array_filter([
            'code' => $code,
            'code_message' => $mensagem,
            'data' => $data,
            'header' => ['requested_at' => Carbon::now()->toIso8601String()],
        ], fn ($v) => $v !== null);
    }

    private function cliente(CookieJar $jar, string $url): PendingRequest
    {
        return Http::timeout((int) config('consultas.providers.bombeiros_sp.timeout', 30))
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml',
                'Referer' => $url,
            ])
            ->withOptions(['cookies' => $jar]);
    }

    private function falha(string $mensagem, float $gasto): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: round($gasto, 4));
    }
}
