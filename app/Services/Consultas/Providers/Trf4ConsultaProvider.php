<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Trf4\Trf4Parser;
use App\Support\Egresso\Egresso;
use App\Support\Egresso\Saida;
use App\Support\Oab;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Justiça Federal da 4ª Região (PR, RS, SC e o próprio TRF4) pela Consulta Processual Unificada.
 *
 * O eproc da 4ª Região não busca por parte: "Consulta Processo sem Chave" leva a
 * `consulta.trf4.jus.br/trf4/controlador.php`, que busca por CPF/CNPJ (`CP`), OAB (`OA`) e número
 * (`NU`), POR ORIGEM (`TRF`, `PR`, `RS`, `SC`). Medido em 2026-10-01 —
 * docs/provedores/trf4/consulta.md.
 *
 * - **Saída** (21/12/2026): o IP da VPS leva `500` com corpo vazio em todo pedido, até
 *   `acao=principal`; pela ISP BR o formulário volta `200`. Toda requisição sai por
 *   `Egresso::para('trf4_consulta')`, a mesma saída (e sessão) da busca às fichas; sem ela, `retry`.
 * - **Turnstile** (`0x4AAAAAAAz9OO6niUx_NsLp`), resolvido SEM proxy pelo CapSolver, aceito em
 *   2026-10-01 quando o pedido saía do nosso IP. Agora o POST sai pela ISP com o token resolvido
 *   noutro IP; se a origem passar a recusar o token por IP, o caminho é resolver COM o proxy da
 *   saída (`Saida::campos()`). Um token por busca; as fichas da MESMA sessão abrem sem token novo.
 * - **"CPF/CNPJ não cadastrado"** é RESPOSTA sobre o dado, não falha: vira `nao_encontrado`.
 *   Qualquer outra validação ou HTML desconhecido é `retry` — nunca "nada consta".
 * - **1º grau por documento** = uma busca por seção (PR, RS e SC); o resultado só é "nada consta"
 *   se as TRÊS disserem isso. Uma seção que falhar derruba a consulta para `retry`.
 * - **Relação sem teto e pesada** (Caixa no RS: 8.391 processos, 3,1 MB, 63 s): timeout próprio,
 *   e só as primeiras `max_fichas` são abertas.
 */
class Trf4ConsultaProvider implements ConsultaProvider
{
    private const ACAO_VALIDA = 'consulta_processual_valida_pesquisa';

    /** Prefixo do código de origem CNJ (OOOO) → seção. Medido nos números da relação. */
    private const SECAO_POR_ORIGEM = ['70' => 'PR', '71' => 'RS', '72' => 'SC'];

    public const PONTO_EGRESSO = 'trf4_consulta';

    /** A saída desta consulta: resolvida uma vez, usada da busca às fichas. */
    private ?Saida $saida = null;

    public function __construct(
        private Trf4Parser $parser = new Trf4Parser,
        private ?CapSolver $capsolver = null,
        private ?ParteConsultada $parteConsultada = null,
    ) {}

    public function nome(): string
    {
        return 'trf4_consulta';
    }

    /** @param  string  $slug  `trf4/primeiro-grau` ou `trf4/segundo-grau` */
    public function consultar(string $slug, array $params): RespostaProvider
    {
        $resposta = $this->executar($slug, $params);
        $alvoNome = trim((string) ($params['alvo_nome'] ?? ''));

        if (! isset($resposta->raw['data'][0]['processos'])) {
            return $resposta;
        }

        $raw = $resposta->raw;
        // Preservar a modalidade para que o relatório não confunda o limite da descoberta
        // por documento com a leitura de um processo conhecido nas mesmas seções.
        $raw['data'][0]['forma_consulta'] = ! empty($params['processo']) ? 'numero'
            : (! empty($params['documento']) ? 'documento' : 'oab');
        foreach ($raw['data'][0]['processos'] as &$processo) {
            if ($alvoNome !== '' && is_array($processo) && ($achado = $this->parteConsultada()->resolver($processo, $alvoNome)) !== null) {
                [$processo['parte_consultada'], $processo['parte_consultada_polo']] = $achado;
            }
        }
        unset($processo);

        return new RespostaProvider($resposta->status, $resposta->httpCode, $raw, $resposta->mensagem,
            billable: false, price: $resposta->price);
    }

    private function executar(string $slug, array $params): RespostaProvider
    {
        if (! (bool) config('consultas.providers.trf4_consulta.habilitado', false)) {
            return $this->falha('A consulta ao TRF4 ainda não está habilitada.');
        }

        $this->saida = Egresso::para(self::PONTO_EGRESSO, 'trf4'.bin2hex(random_bytes(4)));

        if ($this->saida->recusa()) {
            return $this->falha('A saída de rede usada para o TRF4 está indisponível.');
        }

        $grau = str_ends_with($slug, 'segundo-grau') ? 2 : 1;
        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;
        $oab = null;

        if (($informada = trim((string) ($params['oab'] ?? ''))) !== '') {
            if (($lida = Oab::de($informada)) === null) {
                return $this->falha('OAB inválida: informe a UF e o número da inscrição.');
            }
            $oab = $lida->uf.$lida->numero;
        }

        if ($numero !== null) {
            if (strlen($numero) !== 20) {
                return $this->falha('Número de processo fora do padrão CNJ.');
            }
            $origem = $grau === 2 ? 'TRF' : (self::SECAO_POR_ORIGEM[substr($numero, 16, 2)] ?? null);

            if ($origem === null) {
                return $this->falha('Este número não é de uma seção da 4ª Região (PR, RS ou SC).');
            }

            return $this->porNumero($origem, (string) \App\Models\Processo::formatarNumero($numero));
        }

        [$forma, $valor] = $documento !== null ? ['CP', $documento] : ($oab !== null ? ['OA', $oab] : [null, null]);

        if ($forma === null) {
            return $this->falha('A consulta ao TRF4 precisa do número do processo, do CPF/CNPJ da parte ou da OAB.');
        }

        $origens = $grau === 2 ? ['TRF'] : ['PR', 'RS', 'SC'];

        return $this->porParte($origens, $forma, $valor, (bool) ($params['somente_relacao'] ?? false));
    }

    private function porNumero(string $origem, string $numero): RespostaProvider
    {
        [$jar, $html, $custo] = $this->buscar($origem, 'NU', $numero);

        if ($html === null) {
            return $this->retry('O TRF4 não respondeu à consulta.', $custo);
        }

        if (($erro = $this->parser->validacao($html)) !== null) {
            return $this->parser->semCadastro($erro)
                ? $this->vazio('Processo não localizado no TRF4.', $custo)
                : $this->retry($erro, $custo);
        }

        if (! $this->parser->ehFicha($html)) {
            return $this->retry('O TRF4 não apresentou a ficha do processo.', $custo);
        }

        $ficha = $this->comTodosOsEventos($jar, $html, $this->parser->ficha($html));

        if (preg_replace('/\D/', '', (string) ($ficha['processo'] ?? '')) !== preg_replace('/\D/', '', $numero)) {
            return $this->retry('O TRF4 não confirmou o número do processo solicitado.', $custo);
        }

        return $this->sucesso([$ficha], $custo);
    }

    /** @param  list<string>  $origens */
    private function porParte(array $origens, string $forma, string $valor, bool $somenteRelacao): RespostaProvider
    {
        $processos = [];
        $custo = 0.0;
        $truncadas = 0;
        $legado = 0;

        foreach ($origens as $origem) {
            [$jar, $html, $gasto] = $this->buscar($origem, $forma, $valor);
            $custo += $gasto;

            if ($html === null) {
                return $this->retry("O TRF4 não respondeu à consulta ({$origem}).", $custo);
            }

            if (($erro = $this->parser->validacao($html)) !== null) {
                if ($this->parser->semCadastro($erro)) {
                    continue;
                }

                return $this->retry($erro, $custo);
            }

            if ($this->parser->ehFicha($html)) {
                // Um só processo: a origem vai direto à ficha.
                $processos[] = $this->parser->ficha($html);

                continue;
            }

            if (! $this->parser->ehRelacao($html)) {
                // Página que não é ficha, nem relação, nem recusa reconhecida: nunca "nada consta".
                return $this->retry("O TRF4 não apresentou uma relação reconhecida ({$origem}).", $custo);
            }

            $itens = $this->parser->relacao($html);
            // 🔴 No PR e em SC a busca por documento devolve só a numeração ANTIGA (medido 2026-10-01:
            // Caixa 14 no PR e 308 em SC, nenhum eproc V2; no RS veio o eproc inteiro). O antigo não
            // vira processo no acervo, mas é contado — "0 processos" ali não é "nada consta".
            $legado += $this->parser->linhasLegado($html);

            $teto = $somenteRelacao ? 0 : max(0, (int) config('consultas.providers.trf4_consulta.max_fichas', 25));

            foreach ($itens as $i => $item) {
                if ($i < $teto && ($ficha = $this->fichaNaSessao($jar, (string) $item['ficha_url'])) !== null) {
                    $processos[] = $ficha + ['ficha_url' => $item['ficha_url']] + $item;

                    continue;
                }

                $truncadas += $i >= $teto ? 1 : 0;
                $processos[] = $item + ['leitura_rasa' => true];
            }
        }

        if ($processos === [] && $legado === 0) {
            return $this->vazio('Nenhum processo deste documento consta no TRF4.', $custo);
        }

        // A relação da 4ª Região não tem corte na origem (Caixa no RS: 8.391 numa página). Gravar
        // tudo numa consulta estoura o job; guardamos os primeiros `max_processos` e declaramos o
        // total real — a fonte expõe o corte em `tetoDaRelacao()`, e o card sai "2000+".
        $total = count($processos);
        $limite = max(1, (int) config('consultas.providers.trf4_consulta.max_processos', 2000));

        return $this->sucesso(array_slice($processos, 0, $limite), $custo, $truncadas, $legado, $total);
    }

    /**
     * Formulário → Turnstile → POST. Devolve o pote de cookies (as fichas reaproveitam a sessão),
     * o HTML final em UTF-8 e o custo do token.
     *
     * @return array{0: CookieJar, 1: ?string, 2: float}
     */
    private function buscar(string $origem, string $forma, string $valor): array
    {
        $jar = new CookieJar;
        $query = [
            'acao' => self::ACAO_VALIDA, 'txtOrigemPesquisa' => 1, 'selOrigem' => $origem,
            'selForma' => $forma, 'txtValor' => $valor, 'chkMostrarBaixados' => 'S',
            'txtDataFase' => '01/01/1970', 'seq' => '', 'hdnIdMenu' => '',
        ];
        $pagina = $this->url().'?'.http_build_query($query);

        $formulario = $this->pegar($jar, $pagina);

        if ($formulario === null) {
            return [$jar, null, 0.0];
        }

        $html = $this->corpo($formulario);

        // Sem captcha na página: a origem já respondeu (acontece quando a sessão é reaproveitada).
        if (! $this->parser->pedeCaptcha($html)) {
            return [$jar, $html, 0.0];
        }

        $sitekey = $this->parser->sitekey($html);
        $token = $sitekey === null ? null : $this->capsolver()->resolverTurnstileSemProxy($sitekey, $pagina);

        if ($token === null) {
            return [$jar, null, 0.0];
        }

        $custo = (float) config('consultas.providers.trf4_consulta.custo_captcha', 0.01);
        $campos = $this->parser->camposDoFormulario($html) + ['selForma' => $forma, 'txtValor' => $valor, 'selOrigem' => $origem];
        $campos['cf-turnstile-response'] = $token;
        $campos['hdnInfraCaptcha'] = 1;
        $campos['sbmContinuar'] = ' Continuar ';

        try {
            $resposta = $this->cliente($jar, (int) config('consultas.providers.trf4_consulta.timeout_relacao', 150))
                ->asForm()
                ->withHeaders(['Referer' => $pagina])
                ->post($this->url().'?acao='.self::ACAO_VALIDA, $campos);
        } catch (\Throwable) {
            return [$jar, null, $custo];
        }

        if (! $resposta->successful()) {
            return [$jar, null, $custo];
        }

        $final = $this->corpo($resposta);

        // O formulário de captcha voltou: token recusado. `retry` com o custo declarado.
        return [$jar, $this->parser->pedeCaptcha($final) && $this->parser->validacao($final) === null ? null : $final, $custo];
    }

    /** A ficha aberta na sessão que já passou pelo captcha — sem token novo. */
    private function fichaNaSessao(CookieJar $jar, string $endereco): ?array
    {
        $this->respirar();
        $resposta = $this->pegar($jar, $this->url().'?'.$this->query($endereco));

        if ($resposta === null) {
            return null;
        }

        $html = $this->corpo($resposta);

        if (! $this->parser->ehFicha($html)) {
            return null;
        }

        return $this->comTodosOsEventos($jar, $html, $this->parser->ficha($html), (int) config('consultas.providers.trf4_consulta.paginas_eventos_relacao', 2));
    }

    /**
     * A trilha além dos 10 eventos da primeira tela: `numPagina=1,2…` na mesma sessão.
     *
     * Só declara a trilha inteira quando chegou ao evento 1 — parar no teto de páginas deixa a
     * janela marcada como parcial.
     *
     * @param  array<string, mixed>  $ficha
     * @return array<string, mixed>
     */
    private function comTodosOsEventos(CookieJar $jar, string $html, array $ficha, ?int $teto = null): array
    {
        $teto ??= (int) config('consultas.providers.trf4_consulta.paginas_eventos', 30);
        $eventos = $ficha['ultimas_movimentacoes'] ?? [];
        $proxima = $this->parser->proximaPaginaDeEventos($html);
        $paginas = 0;

        while ($proxima !== null && $paginas < $teto) {
            $this->respirar();
            $resposta = $this->pegar($jar, $this->url().'?'.$this->query($proxima));

            if ($resposta === null) {
                break;
            }

            $pagina = $this->corpo($resposta);
            $novos = $this->parser->eventos($pagina);

            if ($novos === []) {
                break;
            }

            $eventos = array_merge($eventos, $novos);
            $proxima = $this->parser->proximaPaginaDeEventos($pagina);
            $paginas++;
        }

        // Dedup por número do evento (a página seguinte pode repetir a borda).
        $porNumero = [];
        foreach ($eventos as $e) {
            $porNumero[$e['evento']] ??= $e;
        }
        krsort($porNumero);
        $eventos = array_values($porNumero);

        $ficha['ultimas_movimentacoes'] = $eventos;
        $numeros = array_column($eventos, 'evento');

        if ($numeros !== []) {
            $ficha['eventos_janela'] = [
                'maior' => max($numeros), 'menor' => min($numeros),
                'visiveis' => count($numeros), 'total' => max($numeros),
            ];

            // Parcial quando falta o começo OU há buraco no meio (133 visíveis de 134 no PR, medido).
            if (min($numeros) > 1 || count($numeros) < max($numeros)) {
                $ficha['janela_movimentacoes'] = 'eventos_publicos_parciais';
            } else {
                unset($ficha['janela_movimentacoes']);
            }
        }

        return $ficha;
    }

    private function pegar(CookieJar $jar, string $url): ?Response
    {
        try {
            $resposta = $this->cliente($jar)->get($url);
        } catch (\Throwable) {
            return null;
        }

        return $resposta->successful() ? $resposta : null;
    }

    private function cliente(CookieJar $jar, ?int $timeout = null)
    {
        $http = Http::withOptions(['cookies' => $jar, 'allow_redirects' => true]);

        return ($this->saida ??= Egresso::para(self::PONTO_EGRESSO))->aplicar($http)
            ->timeout($timeout ?? (int) config('consultas.providers.trf4_consulta.timeout', 40))
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.eproc.user_agent')]);
    }

    /** O portal serve ISO-8859-1; o parser trabalha em UTF-8. */
    private function corpo(Response $resposta): string
    {
        $corpo = $resposta->body();

        return mb_check_encoding($corpo, 'UTF-8') ? $corpo : mb_convert_encoding($corpo, 'UTF-8', 'ISO-8859-1');
    }

    private function url(): string
    {
        return rtrim((string) config('consultas.providers.trf4_consulta.url', 'https://consulta.trf4.jus.br/trf4'), '/').'/controlador.php';
    }

    /** `controlador.php?a=b` → `a=b` */
    private function query(string $endereco): string
    {
        return (string) (parse_url(html_entity_decode($endereco), PHP_URL_QUERY) ?? '');
    }

    private function respirar(): void
    {
        usleep(max(0, (int) config('consultas.providers.trf4_consulta.pausa_ms', 300)) * 1000);
    }

    private function capsolver(): CapSolver
    {
        return $this->capsolver ??= app(CapSolver::class);
    }

    private function parteConsultada(): ParteConsultada
    {
        return $this->parteConsultada ??= app(ParteConsultada::class);
    }

    /** @param  list<array<string, mixed>>  $processos */
    private function sucesso(array $processos, float $custo, int $truncadas = 0, int $legado = 0, ?int $total = null): RespostaProvider
    {
        return new RespostaProvider('sucesso', 200, ['data' => [[
            'processos' => $processos,
            'pagina_atual' => 1,
            'paginas' => 1,
            'total_encontrado' => $total ?? count($processos),
            'fichas_truncadas' => $truncadas,
            'processos_numeracao_antiga' => $legado,
        ]]], billable: false, price: $custo);
    }

    private function vazio(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider('nao_encontrado', 200,
            ['data' => [['processos' => [], 'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 0]]],
            $mensagem, billable: false, price: $custo);
    }

    private function retry(string $mensagem, float $custo): RespostaProvider
    {
        return new RespostaProvider('retry', 200, [], $mensagem, billable: false, price: $custo);
    }

    private function falha(string $mensagem): RespostaProvider
    {
        return new RespostaProvider('retry', 0, [], $mensagem, billable: false, price: 0.0);
    }
}
