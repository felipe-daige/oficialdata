<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Consulta PÚBLICA do Projudi (TJGO), "Pública processual" (`BuscaProcesso?TipoConsultaProcesso=24`),
 * por CPF/CNPJ ou número — a que DESCOBRE processos, sem login.
 *
 * ## Por que é OUTRO provider, e não o `ProjudiPublicoProvider` do TJPR
 *
 * O TJGO roda Projudi "de fábrica" (não o fork SCMPP): sem frameset, sem `_tj` renovado por
 * página, form em `CpfCnpjParte`/`ProcessoNumero`/`NomeParte`, token em `g-recaptcha-response`
 * (nome herdado do reCAPTCHA, mas o valor é do **Cloudflare Turnstile** — sitekey
 * `0x4AAAAAABeYdOewv6AT0dzB`). Nenhuma linha do provider do TJPR serve aqui. O que se reaproveita
 * é o CONTRATO acima: `data[0].processos[]`.
 *
 * ## Medido em 2026-09-22 (residencial), docs/provedores/tjgo-projudi/smokes.md
 *
 * Turnstile resolvido com `CapSolver::resolverTurnstile()` (proxy residencial — o padrão seguro
 * por default, igual TJSP; **não medido** se passaria sem proxy, e não vale a pena gastar um
 * token só para descobrir isso). Alvo `00000000000191` (Banco do Brasil): 15 processos na página
 * 1 de 1.945 — sucesso de primeira, sem "Captcha inválida".
 *
 * 🔴 **Página N>1 reusa o jar+token da busca (2026-09-22), como o `buscaPublica(N)` do JS de lá.**
 * Cobrada de novo (1 Turnstile por expansão), via `FontePaginada` — `TjgoProjudiProcessosFonte`
 * herda o contrato inteiro de `EsajProcessosFonteBase`, nada a declarar nela. **Não confirmado ao
 * vivo**: o TJGO estava fora do ar no dia desta implementação, então o reuso do token na página 2+
 * segue o comportamento medido do PRÓPRIO JS da origem (que reusa o mesmo valor do DOM), não uma
 * chamada nossa já provada. Primeira expansão real que rodar é a medição — ver
 * docs/provedores/tjgo-projudi/README.md.
 */
class ProjudiTjgoProvider implements ConsultaProvider
{
    /** Ponto de egresso (chave da fonte) em `App\Support\Egresso`. */
    private const PONTO = 'tjgo_projudi_processos';

    public function __construct(
        private readonly ProjudiTjgoResultadoParser $parser = new ProjudiTjgoResultadoParser,
        private ?ParteConsultada $parteConsultada = null,
        private ?CapSolver $capsolver = null,
    ) {}

    public function nome(): string
    {
        return 'projudi_tjgo';
    }

    private function parteConsultada(): ParteConsultada
    {
        return $this->parteConsultada ??= app(ParteConsultada::class);
    }

    private function capsolver(): CapSolver
    {
        return $this->capsolver ??= app(CapSolver::class);
    }

    public function consultar(string $slug, array $params): RespostaProvider
    {
        $resposta = $this->executar($params);
        $alvoNome = trim((string) ($params['alvo_nome'] ?? ''));

        if ($alvoNome === '' || ! isset($resposta->raw['data'][0]['processos'])) {
            return $resposta;
        }

        $raw = $resposta->raw;
        foreach ($raw['data'][0]['processos'] as &$processo) {
            if (! is_array($processo) || trim((string) ($processo['parte_consultada'] ?? '')) !== '') {
                continue;
            }
            if (($achado = $this->parteConsultada()->resolver($processo, $alvoNome)) !== null) {
                [$processo['parte_consultada'], $processo['parte_consultada_polo']] = $achado;
            }
        }
        unset($processo);

        return new RespostaProvider(
            $resposta->status, $resposta->httpCode, $raw, $resposta->mensagem,
            billable: $resposta->billable, price: $resposta->price,
            paginas: $resposta->paginas, origemRespondeu: $resposta->origemRespondeu,
        );
    }

    private function executar(array $params): RespostaProvider
    {
        $config = (array) config('consultas.providers.projudi_tjgo');

        if (! (bool) ($config['habilitado'] ?? false)) {
            return $this->falha('A consulta ao TJGO ainda não está habilitada.');
        }

        if (Egresso::para(self::PONTO)->recusa()) {
            return $this->falha('A consulta ao TJGO exige a saída residencial, que está desligada.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;
        $nome = trim((string) ($params['nome_parte'] ?? ''));

        if ($numero === null && $documento === null && $nome === '') {
            return $this->falha('A consulta ao Projudi (TJGO) precisa do número do processo, do CPF/CNPJ ou do nome da parte.');
        }

        // Página pedida pelo `ExpansaoPaginasService` (via `FontePaginada`, herdado de
        // `EsajProcessosFonteBase` — `TjgoProjudiProcessosFonte` não precisa declarar nada). 1 é a
        // busca normal; N>1 é expansão sob demanda, cobrada de novo.
        $pagina = max(1, (int) ($params['pagina'] ?? 1));
        $base = rtrim((string) $config['url'], '/');
        $chaveSessao = 'tjgo_projudi:sessao:'.sha1(json_encode([$numero, $documento, $nome]));

        // 🔴 Página N>1 REAPROVEITA a sessão da busca (medido 2026-09-23): mesmo jar, mesmo token,
        // mesmo IP residencial — páginas 2–6 vieram com 15 processos novos cada, ~8 s por página, e
        // seguiram vindo depois de 60 s parado. Refazer página inicial + formulário + captcha +
        // busca custava ~19 s e um Turnstile POR página. Sessão que a origem já esqueceu cai no
        // fluxo completo abaixo — nunca vira falha para o cliente.
        if ($pagina > 1 && is_array($guardada = Cache::get($chaveSessao))) {
            $resposta = $this->naSessaoGuardada($guardada, $pagina, $base, $chaveSessao);
            if ($resposta !== null) {
                return $resposta;
            }
            Cache::forget($chaveSessao);
        }

        return $this->buscaCompleta($config, $numero, $documento, $nome, $pagina, $base, $chaveSessao);
    }

    /** @param array{proxy: string, cookies: array, token: string, faixas?: list<array>} $guardada */
    private function naSessaoGuardada(array $guardada, int $pagina, string $base, string $chaveSessao): ?RespostaProvider
    {
        $proxyUrl = Egresso::para(self::PONTO, (string) ($guardada['proxy'] ?? ''))->url();
        $token = (string) ($guardada['token'] ?? '');
        if ($proxyUrl === null || $token === '') {
            return null;
        }

        $jar = new CookieJar(false, (array) ($guardada['cookies'] ?? []));
        $pedida = $this->paginaDaRelacao($jar, $proxyUrl, $base, $token, $pagina);

        if ($pedida === null) {
            return null;
        }

        // As faixas JÁ validadas voltam junto: faixa nova não abre ficha depois que o token vence
        // (~5 min — medido em 2026-09-23), e a já validada continua abrindo.
        $faixas = array_map(fn ($c) => new CookieJar(false, (array) $c), (array) ($guardada['faixas'] ?? []));

        // Nenhum captcha comprado nesta chamada: custo de provedor 0.
        [$resposta, $faixas] = $this->resposta($pedida['relacao'], $pagina, $proxyUrl, $base, $token, [$pedida['evidencia']], $pedida['http'], 0.0, $jar, $faixas);

        $this->guardarSessao($chaveSessao, (string) $guardada['proxy'], $jar, $token, $faixas);

        return $resposta;
    }

    private function buscaCompleta(array $config, ?string $numero, ?string $documento, string $nome, int $pagina, string $base, string $chaveSessao): RespostaProvider
    {
        $sessao = Str::random(10);
        $saida = Egresso::para(self::PONTO, $sessao);
        $proxyUrl = $saida->url();
        $proxyCampos = $saida->campos();
        if ($saida->recusa() || $proxyUrl === null || $proxyCampos === null) {
            return $this->falha('A consulta ao TJGO exige a saída residencial, que está desligada.');
        }

        $custo = (float) $config['custo_captcha'];
        $jar = new CookieJar;

        // 1) Landing — só para abrir sessão como um visitante real abriria.
        if ($this->pegar($base.'/', $jar, $proxyUrl, $base.'/') === null) {
            return $this->retry('O portal do TJGO não respondeu a página inicial.', 0.0);
        }

        // 2) Formulário da "Pública processual" (TipoConsultaProcesso=24) — sitekey do Turnstile
        // é lido AQUI, nunca hardcoded: a origem pode trocar sem aviso.
        $formUrl = $base.'/BuscaProcesso?PaginaAtual=4&TipoConsultaProcesso=24';
        $form = $this->pegar($formUrl, $jar, $proxyUrl, $base.'/');
        if ($form === null) {
            return $this->retry('O formulário de consulta do TJGO não respondeu.', 0.0);
        }
        if (! preg_match('#sitekey:\s*"([^"]+)"#', $form, $mSk)) {
            return $this->retry('O TJGO não devolveu o sitekey do Turnstile esperado.', 0.0);
        }

        // 3) Turnstile pela saída residencial — proxy-bound por default (padrão seguro, TJSP).
        $token = $this->capsolver()->resolverTurnstile($mSk[1], $formUrl, $proxyCampos);
        if ($token === null || $token === '') {
            return $this->retry('Não foi possível resolver o Turnstile do TJGO.', 0.0);
        }

        // 4) POST da busca — mesma sessão residencial, mesmo jar (cookie amarrado ao IP).
        $campos = [
            'PaginaAtual' => '2',
            'PaginaAnterior' => '4',
            'TipoConsultaProcesso' => '24',
            'BuscaPublica' => '1',
            'ServletRedirect' => 'null',
            'QuantidadeRegistrosPagina' => '',
            'ProcessoNumero' => $numero ?? '',
            'Inquerito' => '',
            'NomeParte' => $nome,
            'PesquisarNomeExato' => 'false',
            'CpfCnpjParte' => $documento ?? '',
            'g-recaptcha-response' => $token,
            'imgSubmeter' => 'Buscar',
        ];

        try {
            $resp = $this->cliente($jar, $proxyUrl)
                ->asForm()
                ->withHeaders(['Referer' => $formUrl, 'Origin' => $base])
                ->post($base.'/BuscaProcesso', $campos);
        } catch (\Throwable) {
            return $this->retry('Falha de transporte ao consultar o TJGO.', $custo);
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');

        // O token foi comprado: a partir daqui, todo desfecho carrega o custo do captcha.
        $relacao = $this->parser->processos($html, $base);

        if ($relacao['processos'] === [] && ! $relacao['nada_consta']) {
            return $this->retry('Resposta inesperada do TJGO (nem relação, nem "nada consta").', $custo);
        }

        $paginas = [[
            'url' => $base.'/BuscaProcesso',
            'metodo' => 'POST',
            'params' => array_merge($campos, ['g-recaptcha-response' => '[token]']),
            'http' => $resp->status(),
            'bytes' => strlen($bruto),
            'sha256' => hash('sha256', $bruto),
            'html' => $html,
        ]];
        $http = $resp->status();

        // Página N>1 sem sessão guardada: o `buscaPublica(N)` do PRÓPRIO JS da origem — mesmo jar,
        // mesmo token da busca que acabou de rodar.
        if ($pagina > 1) {
            $pedida = $this->paginaDaRelacao($jar, $proxyUrl, $base, $token, $pagina);
            if ($pedida === null) {
                return $this->retry("Resposta inesperada do TJGO ao buscar a página {$pagina}.", $custo);
            }
            $relacao = $pedida['relacao'];
            $paginas[] = $pedida['evidencia'];
            $http = $pedida['http'];
        }

        [$resposta, $faixas] = $this->resposta($relacao, $pagina, $proxyUrl, $base, $token, $paginas, $http, $custo, $jar);

        if ($relacao['total_paginas'] > $pagina) {
            $this->guardarSessao($chaveSessao, $sessao, $jar, $token, $faixas);
        }

        return $resposta;
    }

    /**
     * `GET` da página N da relação, na sessão dada (o `buscaPublica(N-1)` do JS da origem).
     *
     * @return array{relacao: array, evidencia: array, http: int}|null null quando a origem não
     *                                                                 devolveu relação nem "nada consta"
     */
    private function paginaDaRelacao(CookieJar $jar, string $proxyUrl, string $base, string $token, int $pagina): ?array
    {
        $url = $base.'/BuscaProcesso?PaginaAtual=2&PosicaoPaginaAtual='.($pagina - 1)
            .'&PassoBusca=1&TipoConsulta=null&ServletRedirect=null&g-recaptcha-response='.urlencode($token);

        try {
            $resp = $this->cliente($jar, $proxyUrl)->withHeaders(['Referer' => $base.'/BuscaProcesso'])->get($url);
        } catch (\Throwable) {
            return null;
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');
        $relacao = $this->parser->processos($html, $base);

        if ($relacao['processos'] === [] && ! $relacao['nada_consta']) {
            return null;
        }

        return [
            'relacao' => $relacao,
            'http' => $resp->status(),
            'evidencia' => [
                'url' => $url,
                'metodo' => 'GET',
                'params' => ['g-recaptcha-response' => '[token]'],
                'http' => $resp->status(),
                'bytes' => strlen($bruto),
                'sha256' => hash('sha256', $bruto),
                'html' => $html,
            ],
        ];
    }

    /**
     * @param  list<CookieJar>  $faixas  faixas já validadas de uma página anterior (vazio = criar)
     * @return array{0: RespostaProvider, 1: list<CookieJar>} a resposta e as faixas usadas
     */
    private function resposta(array $relacao, int $pagina, string $proxyUrl, string $base, string $token, array $paginas, int $http, float $custo, CookieJar $principal, array $faixas = []): array
    {
        [$processos, $truncadas, $faixas] = $this->comFichas($relacao['processos'], $proxyUrl, $base, $token, $principal, $faixas);

        // `pagina_atual`/`paginas`: sem eles o `EsajProcessosFonteBase::mapearSucesso()` (herdado)
        // nunca calcula `tem_mais_paginas` de verdade.
        $raw = ['data' => [[
            'processos' => $processos,
            'pagina_atual' => $pagina,
            'paginas' => $relacao['total_paginas'],
            'fichas_truncadas' => $truncadas,
        ]]];

        return [new RespostaProvider(
            'sucesso', $http, $raw,
            billable: false, price: $custo, paginas: $paginas, origemRespondeu: true,
        ), $faixas];
    }

    /**
     * Guarda a sessão da busca para a expansão de páginas: cookies, token e a sessão do proxy
     * residencial (o cookie da origem é amarrado ao IP — outro IP, outra sessão) — e as FAIXAS
     * das fichas, já validadas pelo token enquanto ele valia. TTL curto: `sessao_ttl_min`; o que a
     * origem esquecer antes disso cai no fluxo completo.
     *
     * @param  list<CookieJar>  $faixas
     */
    private function guardarSessao(string $chave, string $sessaoProxy, CookieJar $jar, string $token, array $faixas = []): void
    {
        Cache::put($chave, [
            'proxy' => $sessaoProxy,
            'cookies' => $jar->toArray(),
            'token' => $token,
            'faixas' => array_map(fn (CookieJar $f) => $f->toArray(), $faixas),
        ], now()->addMinutes(max(1, (int) config('consultas.providers.projudi_tjgo.sessao_ttl_min', 15))));
    }

    /**
     * Abre a FICHA de cada linha e, dela, o "Responsáveis pelo Processo" (juiz/relator) — em
     * FAIXAS PARALELAS, cada uma com sessão própria. É a ficha que diz o grau: no TJGO o recurso
     * corre dentro dos autos de origem (ver `ProjudiTjgoResultadoParser::ficha()`).
     *
     * ## Por que faixas, e não uma fila (medido em 2026-09-23)
     *
     * O TJGO leva ~2,6 s para COMEÇAR a responder cada pedido (servidor lento, não banda). Em fila,
     * 15 fichas + 15 "Responsáveis" davam ~100 s por página. Em 5 faixas: 25 s, 15/15 fichas e
     * 15/15 magistrados. Sessão NOVA abre a ficha só com `Id_Processo` + o token da busca — faixa
     * não custa captcha.
     *
     * 🔴 Faixa = sessão própria, e não 5 pedidos na sessão da busca: o "Responsáveis" mostra o
     * ÚLTIMO processo aberto NA SESSÃO, não o do hash pedido (paralelo numa sessão só: 15/15
     * trocados). Dentro da faixa, ficha → "Responsáveis" em sequência; e a resposta é conferida
     * pelo `Id_Processo` antes de aceitar.
     *
     * 🔴 O token do Turnstile vence em ~5 min, e faixa NOVA só abre ficha enquanto ele vale — faixa
     * já validada e a sessão principal seguem abrindo (medido em 2026-09-23, 6 min após a compra).
     * Por isso as faixas voltam guardadas para a página seguinte (`$faixas`), e a ficha que nenhuma
     * faixa abriu é tentada por último na sessão PRINCIPAL, ficha → "Responsáveis" em sequência.
     *
     * Linha sem ficha (teto, falha, ficha de outro número) sai RASA: a gravação só completa o que
     * falta, nunca sobrescreve o que uma ficha já trouxe. Desligado por `abrir_fichas`.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<CookieJar>  $faixas  faixas já validadas (vazio = criar novas)
     * @return array{0: list<array<string, mixed>>, 1: int, 2: list<CookieJar>} processos, quantas
     *                                                                          fichas o teto cortou e as faixas usadas
     */
    private function comFichas(array $linhas, string $proxyUrl, string $base, string $token, CookieJar $principal, array $faixas = []): array
    {
        $config = (array) config('consultas.providers.projudi_tjgo');

        if (! (bool) ($config['abrir_fichas'] ?? false)) {
            return [$linhas, 0, $faixas];
        }

        $teto = max(0, (int) ($config['max_fichas'] ?? 15));
        $paralelas = max(1, (int) ($config['fichas_paralelas'] ?? 5));
        $comMagistrado = (bool) ($config['abrir_responsaveis'] ?? false);

        $processos = $linhas;
        $abrir = [];
        foreach ($linhas as $i => $linha) {
            if ($i < $teto && (string) ($linha['id_processo'] ?? '') !== '') {
                $abrir[] = $i;
            } else {
                $processos[$i] = $linha + ['leitura_rasa' => true];
            }
        }

        if ($faixas === [] && $abrir !== []) {
            $faixas = $this->faixas(min($paralelas, count($abrir)), $proxyUrl, $base);
        }
        $paralelas = max(1, min($paralelas, count($faixas)));

        foreach (array_chunk($abrir, $paralelas) as $rodada) {
            // Fôlego entre rodadas: origem pública e gratuita, rajada é o que faz portal ganhar defesa.
            usleep(max(0, (int) ($config['pausa_ms'] ?? 350)) * 1000);

            $corpoFicha = fn (int $i) => [
                'PaginaAtual' => '-1',
                'TipoConsulta' => 'null',
                'PassoBusca' => '1',
                'ServletRedirect' => 'null',
                'TituloDaPagina' => 'Consulta Todos Processos',
                'Id_Processo' => (string) $linhas[$i]['id_processo'],
                'g-recaptcha-response' => $token,
            ];

            $hashes = [];
            $pendentes = $rodada;

            // Uma 2ª tentativa para a ficha que não veio (ou veio de OUTRO número): medido em
            // 2026-09-23, 2 de 15 falharam na 1ª rodada paralela.
            for ($tentativa = 1; $tentativa <= 2 && $pendentes !== []; $tentativa++) {
                $fichas = $this->emFaixas($faixas, $rodada, $proxyUrl, $corpoFicha, $base, $pendentes);
                $falharam = [];

                foreach ($pendentes as $i) {
                    $html = $fichas[$i] ?? '';
                    $ficha = $html === '' ? [] : $this->parser->ficha($html);

                    // 🔴 Ficha de OUTRO número nunca é colada: a sessão da origem é estado.
                    if (($ficha['processo'] ?? null) !== ($linhas[$i]['processo'] ?? null)) {
                        $falharam[] = $i;

                        continue;
                    }

                    // A linha vence no que as duas trazem: polo e distribuição já vêm dela.
                    $processos[$i] = $linhas[$i] + $ficha;
                    if (preg_match('#name="CodigoHashEOutros" type="hidden" value="(\d+)"#', $html, $m)) {
                        $hashes[$i] = $m[1];
                    }
                }

                $pendentes = $falharam;
            }

            if ($comMagistrado && $hashes !== []) {
                foreach ($this->magistrados($faixas, $rodada, $hashes, $linhas, $proxyUrl, $base) as $i => $magistrado) {
                    $processos[$i] += $magistrado;
                }
            }

            // Última chance, na sessão PRINCIPAL (validada, não vence com o token): uma de cada
            // vez, ficha → "Responsáveis", porque ali o "Responsáveis" é o do último aberto.
            foreach ($pendentes as $i) {
                $html = $this->emFaixas([$principal], [$i], $proxyUrl, $corpoFicha, $base)[$i] ?? '';
                $ficha = $html === '' ? [] : $this->parser->ficha($html);

                if (($ficha['processo'] ?? null) !== ($linhas[$i]['processo'] ?? null)) {
                    $processos[$i] = $linhas[$i] + ['leitura_rasa' => true];

                    continue;
                }

                $processos[$i] = $linhas[$i] + $ficha;
                if ($comMagistrado && preg_match('#name="CodigoHashEOutros" type="hidden" value="(\d+)"#', $html, $m)) {
                    $processos[$i] += $this->magistrados([$principal], [$i], [$i => $m[1]], $linhas, $proxyUrl, $base)[$i] ?? [];
                }
            }
        }

        return [array_values($processos), max(0, count($linhas) - $teto), $faixas];
    }

    /**
     * O "Responsáveis" de cada ficha aceita, na MESMA faixa que a abriu. Uma 2ª tentativa quando
     * a página volta sem a tabela ou de outro processo (medido: 1 de 15 veio sem tabela e, pedida
     * de novo, trouxe o juiz). Falha não derruba a ficha — ela fica, só sem magistrado.
     *
     * @param  list<CookieJar>  $faixas
     * @param  list<int>  $rodada
     * @param  array<int, string>  $hashes
     * @return array<int, array{juiz?: string, relator?: string}>
     */
    private function magistrados(array $faixas, array $rodada, array $hashes, array $linhas, string $proxyUrl, string $base): array
    {
        $saida = [];
        $pendentes = array_values(array_filter($rodada, fn (int $i) => isset($hashes[$i])));

        for ($tentativa = 1; $tentativa <= 2 && $pendentes !== []; $tentativa++) {
            // A faixa de cada processo é a posição dele na RODADA — a mesma que abriu a ficha.
            $paginas = $this->emFaixas($faixas, $rodada, $proxyUrl, fn (int $i) => [
                'PaginaAtual' => '-4',
                'Id_Movimentacao' => '',
                'Id_MovimentacaoArquivo' => '',
                'TipoBloqueio' => '',
                'PassoBusca' => '1',
                'PassoEditar' => '-1',
                'MovimentacaoDataRealizacaoTipo' => '',
                'Id_ProcessoTipo' => '',
                'ProcessoTipo' => '',
                'CodigoHashEOutros' => $hashes[$i],
                'inputResponsaveis' => '',
            ], $base, $pendentes);

            $falharam = [];
            foreach ($pendentes as $i) {
                $html = $paginas[$i] ?? '';
                $deQuem = $this->parser->idDosResponsaveis($html);

                if (! str_contains($html, 'id="Responsaveis"')
                    || ($deQuem !== null && $deQuem !== (string) $linhas[$i]['id_processo'])) {
                    $falharam[] = $i;

                    continue;
                }

                $saida[$i] = $this->parser->responsaveis($html);
            }
            $pendentes = $falharam;
        }

        return $saida;
    }

    /**
     * Um `POST /BuscaProcesso` por item da rodada, em paralelo — o item N vai na faixa N.
     *
     * @param  list<CookieJar>  $faixas
     * @param  list<int>  $rodada  índices das linhas; a posição na rodada escolhe a faixa
     * @param  callable(int): array<string, string>  $corpo
     * @param  list<int>|null  $so  subconjunto da rodada a pedir (mantendo a faixa de cada um)
     * @return array<int, string> índice da linha → HTML (UTF-8); ausente quando o pedido falhou
     */
    private function emFaixas(array $faixas, array $rodada, string $proxyUrl, callable $corpo, string $base, ?array $so = null): array
    {
        $pedidos = [];
        foreach ($rodada as $posicao => $i) {
            if ($so === null || in_array($i, $so, true)) {
                $pedidos[$i] = $faixas[$posicao % count($faixas)];
            }
        }

        $respostas = Http::pool(function (Pool $pool) use ($pedidos, $proxyUrl, $corpo, $base) {
            $saida = [];
            foreach ($pedidos as $i => $jar) {
                $saida[] = $pool->as((string) $i)
                    ->withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
                    ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                    ->withHeaders([
                        'User-Agent' => $this->userAgent(),
                        'Referer' => $base.'/BuscaProcesso',
                        'Origin' => $base,
                    ])
                    ->asForm()
                    ->post($base.'/BuscaProcesso', $corpo($i));
            }

            return $saida;
        });

        $html = [];
        foreach ($respostas as $i => $resposta) {
            if ($resposta instanceof Response && $resposta->successful()) {
                $html[(int) $i] = mb_convert_encoding((string) $resposta->body(), 'UTF-8', 'ISO-8859-1');
            }
        }

        return $html;
    }

    /**
     * N sessões novas, pela mesma saída residencial (mesmo IP). Cada uma só visita a página inicial:
     * a ficha abre com `Id_Processo` + o token da busca, sem refazer a busca nem o captcha.
     *
     * @return list<CookieJar>
     */
    private function faixas(int $quantas, string $proxyUrl, string $base): array
    {
        $faixas = [];
        for ($k = 0; $k < max(1, $quantas); $k++) {
            $faixas[] = new CookieJar;
        }

        Http::pool(fn (Pool $pool) => array_map(
            fn (CookieJar $jar) => $pool->withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
                ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
                ->withHeaders(['User-Agent' => $this->userAgent(), 'Referer' => $base.'/'])
                ->get($base.'/'),
            $faixas,
        ));

        return $faixas;
    }

    private function pegar(string $url, CookieJar $jar, string $proxyUrl, string $referer): ?string
    {
        try {
            $r = $this->cliente($jar, $proxyUrl)->withHeaders(['Referer' => $referer])->get($url);

            return $r->successful() ? (string) $r->body() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function cliente(CookieJar $jar, string $proxyUrl)
    {
        return Http::withOptions(['cookies' => $jar, 'allow_redirects' => true, 'proxy' => $proxyUrl])
            ->timeout((int) config('consultas.providers.projudi_tjgo.timeout', 60))
            ->withHeaders(['User-Agent' => $this->userAgent()]);
    }

    private function userAgent(): string
    {
        return (string) config('consultas.providers.projudi_tjgo.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36');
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
