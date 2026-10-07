<?php

namespace App\Services\Consultas\Providers;

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Contracts\ConsultaProvider;
use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\Eproc\ParteConsultada;
use App\Services\Consultas\Projudi\ProjudiResultadoParser;
use App\Support\Egresso\Egresso;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Consulta PÚBLICA do Projudi (TJPR), por CPF/CNPJ, nome ou número — a que DESCOBRE processos.
 *
 * ## Por que é um provider próprio, e não a família eproc
 *
 * O TJPR não roda eproc: roda Projudi. O portal é outro sistema (`consultaPublica.do`, frameset
 * com `jsessionid` reescrito na URL, campo `cpfCnpj`, token em `g-recaptcha-response`, recusa
 * `"Verificação do Captcha inválida"`). Nenhuma linha do `EprocProvider` (SEI, `txtInfraCaptcha`,
 * `txaInfraValidacao`) serve aqui. O que se reaproveita é o CONTRATO acima do provider: o `raw`
 * sai no shape `data[0].processos[]`, então `ProcessosDeRelacaoSimples`, a persistência, o teto e a
 * cobrança/estorno funcionam sem mudança.
 *
 * ## O muro, medido em 2026-09-21 (ver docs/provedores/tjpr/scmpp-smokes.md)
 *
 * 🔴 reCAPTCHA **Enterprise por SCORE**. Do IP de datacenter, todo token é recusado — não é tipo de
 * token, é a reputação do egresso que o `createAssessment` do tribunal reprova. Pela SAÍDA
 * RESIDENCIAL o token passa e a relação volta. Por isso a saída residencial é OBRIGATÓRIA (a fonte
 * não fica `pronta()` sem ela) e o form, o captcha e o POST correm na MESMA sessão pegajosa —
 * token emitido num IP e gasto em outro é recusa na certa.
 *
 * ## Página N>1 reaproveita a sessão da busca (medido em 2026-09-24)
 *
 * Os links do `#navigator` reenviam o formulário com `form.submit()`, que PULA o `onSubmit` e,
 * com ele, o reCAPTCHA. Na mesma sessão (cookies + IP residencial) o POST no `_tj` do navegador
 * devolveu as páginas 2, 3 e 4 com 20 processos cada, ~5 s por página e sem captcha, inclusive
 * depois de 70 s parado. A busca completa custa ~19 s e um token, e ~1 em 3 é recusado por score.
 * Sessão que a origem já esqueceu cai na busca completa — nunca vira falha para o cliente.
 */
class ProjudiPublicoProvider implements ConsultaProvider
{
    public function __construct(
        private readonly ProjudiResultadoParser $parser = new ProjudiResultadoParser,
        private ?ParteConsultada $parteConsultada = null,
        private ?CapSolver $capsolver = null,
    ) {}

    public function nome(): string
    {
        return 'projudi';
    }

    /** Ponto de egresso da consulta corrente, para `App\Support\Egresso`. */
    private string $ponto = '';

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
        $resposta = $this->executar($slug, $params);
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

    private function executar(string $slug, array $params): RespostaProvider
    {
        $portal = $this->portalDe($slug);

        if ($portal === null) {
            return $this->falha('Grau do Projudi sem portal configurado.');
        }

        // Ponto de egresso = chave da fonte: projudi/tjpr/primeiro-grau → tjpr_projudi_primeiro_grau.
        $partes = explode('/', trim($slug, '/'));
        $this->ponto = $partes[1].'_projudi_'.str_replace('-', '_', $partes[2]);
        if (! $portal['habilitado']) {
            return $this->falha('A consulta a este grau do TJPR ainda não está habilitada.');
        }

        $numero = preg_replace('/\D/', '', (string) ($params['processo'] ?? '')) ?: null;
        $documento = preg_replace('/\D/', '', (string) ($params['documento'] ?? '')) ?: null;
        $nome = trim((string) ($params['nome_parte'] ?? ''));

        if ($numero === null && $documento === null && $nome === '') {
            return $this->falha('A consulta ao Projudi precisa do número do processo, do CPF/CNPJ ou do nome da parte.');
        }

        $pedida = max(1, (int) ($params['pagina'] ?? 1));
        $base = rtrim((string) $portal['url'], '/');
        // O slug entra na chave: 1º e 2º grau são relações diferentes do mesmo documento.
        $chaveSessao = 'projudi:sessao:'.sha1(json_encode([$slug, $numero, $documento, $nome]));

        if ($pedida > 1 && is_array($guardada = Cache::get($chaveSessao))) {
            $resposta = $this->naSessaoGuardada($guardada, $pedida, $base, $portal, $chaveSessao);
            if ($resposta !== null) {
                return $resposta;
            }
            Cache::forget($chaveSessao);
        }

        // Saída residencial OBRIGATÓRIA: sem ela o reCAPTCHA Enterprise reprova por score e a
        // consulta só saberia dar retry — recusar aqui poupa o token de captcha e a requisição.
        $sessao = Str::random(10);
        $saida = Egresso::para($this->ponto, $sessao);
        $proxyUrl = $saida->url();
        $proxyCampos = $saida->campos();
        if ($saida->recusa() || $proxyUrl === null || $proxyCampos === null) {
            return $this->falha('A consulta ao TJPR exige a saída residencial, que está desligada.');
        }

        $custo = (float) $portal['custo_captcha'];
        $jar = new CookieJar;

        // 1) Home (frameset) → o frame da consulta carrega o jsessionid (reescrito na URL) e o _tj.
        $home = $this->pegar($base.'/projudi_consulta/', $jar, $proxyUrl, $base.'/projudi_consulta/');
        if ($home === null || ! preg_match('#/projudi_consulta/processo/consultaPublica\.do;jsessionid=[^"\']*#', str_replace("\r", '', $home), $mFrame)) {
            return $this->retry('O portal do TJPR não respondeu a página inicial.', 0.0);
        }
        $frameUrl = $base.$mFrame[0];

        // 2) Formulário → o _tj de SUBMIT (renovado por página) e o sitekey/ação do reCAPTCHA.
        $form = $this->pegar($frameUrl, $jar, $proxyUrl, $base.'/projudi_consulta/');
        if ($form === null) {
            return $this->retry('O formulário de consulta do TJPR não respondeu.', 0.0);
        }
        $form = str_replace("\r", '', $form);
        if (! preg_match("#action\\s*=\\s*'(/projudi_consulta/processo/consultaPublica\\.do\\?_tj=[a-f0-9]+)'#", $form, $mTj)) {
            return $this->retry('O TJPR não devolveu o token de formulário esperado.', 0.0);
        }
        $postUrl = $base.$mTj[1];
        $sitekey = preg_match('#enterprise\.js\?render=([A-Za-z0-9_-]+)#', $form, $mSk) ? $mSk[1] : (string) $portal['sitekey'];
        $acao = preg_match('#data-action="([^"]+)"#', $form, $mAc) ? $mAc[1] : (string) $portal['acao_recaptcha'];

        // 3) reCAPTCHA Enterprise POR RESIDENCIAL — a única saída que passa o score.
        $token = $this->capsolver()->resolverRecaptchaV2Enterprise($sitekey, $frameUrl, $acao, $proxyCampos);
        if ($token === null || $token === '') {
            return $this->retry('Não foi possível resolver o reCAPTCHA do TJPR.', 0.0);
        }

        // 4) POST da busca no _tj URL (é onde a origem avalia o captcha — medido).
        $campos = [
            'processoPageSize' => '20',
            'processoPageNumber' => (string) $pedida,
            'processoSortColumn' => 'p.numeroUnico',
            'processoSortOrder' => 'asc',
            'codVaraEscolhida' => '',
            'opcaoConsultaPublica' => $portal['opcao'],
            'flagNumeroUnico' => 'true',
            'numeroProcesso' => $numero ?? '',
            'nomeParte' => $nome,
            'cpfCnpj' => $documento ?? '',
            'oab' => '', 'oabComplemento' => '', 'oabUF' => '', 'nomeAdvogado' => '', 'loginAdvogado' => '',
            'codComarca' => '', 'codVara' => '', 'tipoCompetencia' => '', 'turma' => '', 'codTribunal' => '',
            'g-recaptcha-response' => $token,
        ];

        try {
            $resp = $this->cliente($jar, $proxyUrl)
                ->asForm()
                ->withHeaders(['Referer' => $frameUrl, 'Origin' => $base])
                ->post($postUrl, $campos);
        } catch (\Throwable) {
            return $this->retry('Falha de transporte ao consultar o TJPR.', $custo);
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');

        // O token foi comprado: a partir daqui, todo desfecho carrega o custo do captcha.
        if (stripos($html, 'Captcha inv') !== false) {
            return $this->retry('O TJPR recusou o reCAPTCHA (score). Nova tentativa pela saída residencial.', $custo);
        }

        $temTabela = stripos($html, '>Partes<') !== false || stripos($html, 'processoBuscaForm') !== false && stripos($html, '<tbody>') !== false;
        $vazio = stripos($html, 'nenhum') !== false || stripos($html, 'o foram encontrad') !== false || stripos($html, 'sem resultado') !== false;

        $relacao = $this->parser->processos($html, $base, (int) $portal['opcao']);

        if ($relacao['processos'] === [] && ! $vazio && ! $temTabela) {
            return $this->retry('Resposta inesperada do TJPR (nem relação, nem "nada consta").', $custo);
        }

        // Página pedida ≠ página devolvida: a origem ignorou o `processoPageNumber` (sessão ou
        // `_tj` vencido). Gravar isto como a página N marcaria N como coletada sem os processos
        // dela — a expansão ficaria "completa" com buracos. Retry, nunca sucesso.
        if ($relacao['processos'] !== [] && $relacao['pagina_atual'] !== $pedida) {
            return $this->retry(sprintf('O TJPR devolveu a página %d no lugar da %d.', $relacao['pagina_atual'], $pedida), $custo);
        }

        if ($relacao['total_paginas'] > $relacao['pagina_atual']) {
            $semToken = $campos;
            unset($semToken['g-recaptcha-response']);
            $this->guardarSessao($chaveSessao, $sessao, $jar, $this->acaoDoNavegador($html) ?? $mTj[1], $semToken, $postUrl);
        }

        return $this->sucesso($relacao, $postUrl, $campos, $resp->status(), $bruto, $html, $custo);
    }

    /**
     * Página N pela sessão guardada: o mesmo POST que o link do `#navigator` faz, sem captcha.
     * Devolve null quando a origem não reconhece mais a sessão (sem relação, ou outra página) — o
     * chamador cai na busca completa.
     *
     * @param  array{proxy?: string, cookies?: array, acao?: string, campos?: array, referer?: string}  $guardada
     * @param  array<string, mixed>  $portal
     */
    private function naSessaoGuardada(array $guardada, int $pagina, string $base, array $portal, string $chaveSessao): ?RespostaProvider
    {
        $proxyUrl = Egresso::para($this->ponto, (string) ($guardada['proxy'] ?? ''))->url();
        $acao = (string) ($guardada['acao'] ?? '');
        if ($proxyUrl === null || $acao === '') {
            return null;
        }

        $jar = new CookieJar(false, (array) ($guardada['cookies'] ?? []));
        $url = $base.$acao;
        // O navegador troca página, coluna e ordem (em maiúsculas) e reenvia o resto do form.
        $campos = array_merge((array) ($guardada['campos'] ?? []), [
            'processoPageNumber' => (string) $pagina,
            'processoSortOrder' => 'ASC',
        ]);

        try {
            $resp = $this->cliente($jar, $proxyUrl)
                ->asForm()
                ->withHeaders(['Referer' => (string) ($guardada['referer'] ?? $url), 'Origin' => $base])
                ->post($url, $campos);
        } catch (\Throwable) {
            return null;
        }

        $bruto = (string) $resp->body();
        $html = mb_convert_encoding($bruto, 'UTF-8', 'ISO-8859-1');
        $relacao = $this->parser->processos($html, $base, (int) $portal['opcao']);

        if ($relacao['processos'] === [] || $relacao['pagina_atual'] !== $pagina) {
            return null;
        }

        $this->guardarSessao($chaveSessao, (string) $guardada['proxy'], $jar, $this->acaoDoNavegador($html) ?? $acao, (array) ($guardada['campos'] ?? []), $url);

        // Nenhum captcha comprado nesta chamada: custo de provedor 0.
        return $this->sucesso($relacao, $url, $campos, $resp->status(), $bruto, $html, 0.0);
    }

    /**
     * @param  array{processos: list<array<string, mixed>>, total: ?int, pagina_atual: int, total_paginas: int}  $relacao
     * @param  array<string, string>  $campos
     */
    private function sucesso(array $relacao, string $url, array $campos, int $http, string $bruto, string $html, float $custo): RespostaProvider
    {
        // 🔴 Shape da base e-SAJ (`EsajProcessosFonteBase::mapearSucesso`): `total_encontrado`,
        // `paginas` e `pagina_atual`. Até 2026-09-23 saíam `total`/`tem_mais_paginas`, que a base
        // não lê — a relação da Copel (30.467 processos, 1.524 páginas) chegava como "20 processos",
        // sem oferta de páginas: corte mudo.
        $raw = ['data' => [[
            'processos' => $relacao['processos'],
            'pagina_atual' => $relacao['pagina_atual'],
            'paginas' => $relacao['total_paginas'],
            'total_encontrado' => $relacao['total'] ?? count($relacao['processos']),
            'fichas_truncadas' => 0,
        ]]];

        $paginas = [[
            'url' => $url,
            'metodo' => 'POST',
            'params' => array_key_exists('g-recaptcha-response', $campos)
                ? array_merge($campos, ['g-recaptcha-response' => '[token]'])
                : $campos,
            'http' => $http,
            'bytes' => strlen($bruto),
            'sha256' => hash('sha256', $bruto),
            'html' => $html,
        ]];

        return new RespostaProvider(
            'sucesso', $http, $raw,
            billable: false, price: $custo, paginas: $paginas, origemRespondeu: true,
        );
    }

    /** O `_tj` que os links do `#navigator` usam (`...form.action='...'`), relativo à raiz. */
    private function acaoDoNavegador(string $html): ?string
    {
        return preg_match("#\\.action='(/projudi_consulta/[^']*consultaPublica\\.do\\?_tj=[a-f0-9]+)'#", $html, $m) ? $m[1] : null;
    }

    /**
     * Cookies, `_tj` do navegador, campos do form (sem o token) e a sessão do proxy residencial —
     * o cookie da origem é amarrado ao IP. TTL curto: o que a origem esquecer antes disso cai na
     * busca completa.
     *
     * @param  array<string, string>  $campos
     */
    private function guardarSessao(string $chave, string $sessaoProxy, CookieJar $jar, string $acao, array $campos, string $referer): void
    {
        Cache::put($chave, [
            'proxy' => $sessaoProxy,
            'cookies' => $jar->toArray(),
            'acao' => $acao,
            'campos' => $campos,
            'referer' => $referer,
        ], now()->addMinutes(max(1, (int) config('consultas.providers.projudi.sessao_ttl_min', 15))));
    }

    /** @return array<string, mixed>|null */
    private function portalDe(string $slug): ?array
    {
        // projudi/{tribunal}/{caderno}
        $partes = explode('/', $slug);
        if (count($partes) !== 3 || $partes[0] !== 'projudi') {
            return null;
        }
        $portal = config("consultas.providers.projudi.portais.{$partes[1]}.{$partes[2]}");
        if (! is_array($portal)) {
            return null;
        }

        return [
            'habilitado' => (bool) ($portal['habilitado'] ?? false),
            'url' => (string) ($portal['url'] ?? ''),
            'opcao' => (string) ($portal['opcao'] ?? '1'),
            'sitekey' => (string) ($portal['sitekey'] ?? config('consultas.providers.projudi.sitekey', '')),
            'acao_recaptcha' => (string) ($portal['acao_recaptcha'] ?? config('consultas.providers.projudi.acao_recaptcha', 'actre_consulta_publica')),
            'custo_captcha' => (float) ($portal['custo_captcha'] ?? config('consultas.providers.projudi.custo_captcha', 0.03)),
        ];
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
            ->timeout((int) config('consultas.providers.projudi.timeout', 60))
            ->withHeaders(['User-Agent' => (string) config('consultas.providers.projudi.user_agent',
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
