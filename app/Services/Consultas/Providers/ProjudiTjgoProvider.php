<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;
use App\Support\ProxyResidencial;
use GuzzleHttp\Cookie\CookieJar;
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
 * 🔴 **Só página 1.** A paginação da origem (`buscaPublica(N)`) faz um NOVO `GET` reaproveitando
 * o `g-recaptcha-response` do DOM — não medido se o token sobrevive a um segundo uso ou se cada
 * página pede solve novo. Buscar demais páginas é `FonteTetoDeRelacao`/expansão paga, gap aberto
 * até medir.
 */
class ProjudiTjgoProvider implements ConsultaProvider
{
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

        $sessao = Str::random(10);
        $proxyUrl = ProxyResidencial::url($sessao);
        $proxyCampos = ProxyResidencial::campos($sessao);
        if ($proxyUrl === null || $proxyCampos === null) {
            return $this->falha('A consulta ao TJGO exige a saída residencial, que está desligada.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;
        $nome = trim((string) ($params['nome_parte'] ?? ''));

        if ($numero === null && $documento === null && $nome === '') {
            return $this->falha('A consulta ao Projudi (TJGO) precisa do número do processo, do CPF/CNPJ ou do nome da parte.');
        }

        $custo = (float) $config['custo_captcha'];
        $base = rtrim((string) $config['url'], '/');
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
        $sitekey = $mSk[1];

        // 3) Turnstile pela saída residencial — proxy-bound por default (padrão seguro, TJSP).
        $token = $this->capsolver()->resolverTurnstile($sitekey, $formUrl, $proxyCampos);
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

        $raw = ['data' => [array_filter([
            'processos' => $relacao['processos'],
            'tem_mais_paginas' => $relacao['tem_mais_paginas'],
        ], fn ($v) => $v !== null)]];

        $paginas = [[
            'url' => $base.'/BuscaProcesso',
            'metodo' => 'POST',
            'params' => array_merge($campos, ['g-recaptcha-response' => '[token]']),
            'http' => $resp->status(),
            'bytes' => strlen($bruto),
            'sha256' => hash('sha256', $bruto),
            'html' => $html,
        ]];

        return new RespostaProvider(
            'sucesso', $resp->status(), $raw,
            billable: false, price: $custo, paginas: $paginas, origemRespondeu: true,
        );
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
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.projudi_tjgo.user_agent',
                'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36')]);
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
