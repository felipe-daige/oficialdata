<?php

namespace App\Services\Consultas\Trf6;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Process\Pool as ProcessPool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * Certidão do TRF6 no portal do **eproc** (`certidao.trf6.jus.br`) — a metade do tribunal que a
 * revenda não consulta. HTTP puro, sem navegador.
 *
 * Medido em 2026-09-28 (doc `docs/plataforma/rpa/trf3-trf6-certidao.md`). O portal é Laravel +
 * Inertia, e o contrato sai das rotas Ziggy publicadas na própria página:
 *
 *   GET  /consulta                    → versão do Inertia + cookies (XSRF, sessão)
 *   GET  /captcha/api/default         → {key, img}  (mews/captcha, modo MATEMÁTICO: "14 + 3")
 *   POST /consulta                    → {documento, tipoCertidao, captcha, captchaKey}
 *        302 /certidao/{codigo}       → componente `Certidao/Negativa`  (+ /certidao/download/{codigo})
 *        302 /certidao/{codigo} → 302 /analise/{codigo}  → componente `Analise/FormularioPJ|PF`
 *
 * 🔴 **O captcha se resolve sem OCR e sem custo.** A `key` do mews/captcha é o `bcrypt` da resposta
 * (captcha STATELESS: o servidor confere com `password_verify`), e a resposta de uma soma `x + y`
 * cabe em poucas dezenas de valores. `password_verify` local acha em ~4 s. Autorizado pelo dono em
 * 2026-09-28 junto com o robô.
 *
 * 🔴 **"Análise" é o CONSTA.** O portal só emite a negativa pela internet; havendo registro no nome,
 * ele abre o formulário de pedido de análise manual (com e-mail, telefone…) em vez da certidão. Não
 * preenchemos esse formulário: seria um pedido formal ao tribunal em nome do cliente.
 */
class EprocCertidaoCliente
{
    public const NEGATIVA = 'negativa';

    public const CONSTA = 'consta';

    private const UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/153.0.0.0 Safari/537.36';

    /** Tipo pedido → chave de `tiposCertidao` na origem. */
    public const TIPOS = ['civel', 'criminal', 'eleitoral'];

    /**
     * @return array{situacao: string|null, codigo?: string|null, arquivo?: string|null, erro?: string|null, documento_recusado?: bool}
     *                                                                                                                                  `situacao` null = não se sabe (origem fora, captcha que não fechou, forma nova) — nunca é negativa.
     */
    public function emitir(string $documento, string $tipo): array
    {
        return $this->emitirVarios($documento, [$tipo])[$tipo];
    }

    /**
     * Vários tipos do MESMO documento de uma vez, cada um na PRÓPRIA sessão (o captcha é de uso
     * único — medido em 2026-09-29: a mesma `key` no 2º POST volta "O captcha está incorreto").
     *
     * ⚡ A rede de cada etapa sai em paralelo (`Http::pool`); só o `password_verify` do captcha
     * (0,5–2,7 s por tipo, bcrypt custo 12) segue em série, porque é CPU deste processo.
     *
     * @param  list<string>  $tipos
     * @return array<string, array<string, mixed>> por tipo, no formato de {@see emitir()}
     */
    public function emitirVarios(string $documento, array $tipos): array
    {
        $tipos = array_values(array_unique($tipos));
        $saida = [];
        $pendentes = [];

        foreach ($tipos as $tipo) {
            if (in_array($tipo, self::TIPOS, true)) {
                $pendentes[] = $tipo;
            } else {
                $saida[$tipo] = ['situacao' => null, 'erro' => "tipo de certidão desconhecido: {$tipo}"];
            }
        }

        $base = rtrim((string) config('consultas.providers.trf6_eproc.url', 'https://certidao.trf6.jus.br'), '/');

        // Duas voltas: o captcha é determinístico, mas a sessão pode expirar entre as chamadas.
        for ($volta = 1; $volta <= 2 && $pendentes !== []; $volta++) {
            $repetir = [];

            foreach ($this->tentar($base, $documento, $pendentes) as $tipo => $r) {
                if (($r['repetir'] ?? false) === true) {
                    $repetir[] = $tipo;
                    $r = ['situacao' => null, 'erro' => $r['erro'] ?? 'O eproc do TRF6 não aceitou o pedido.'];
                }

                $saida[$tipo] = $r;
            }

            $pendentes = $repetir;
        }

        return array_combine($tipos, array_map(fn (string $t) => $saida[$t], $tipos));
    }

    /**
     * Uma volta do fluxo para cada tipo, etapa por etapa. Tipo que cai numa etapa sai do lote com
     * o próprio desfecho; os outros seguem.
     *
     * @param  list<string>  $tipos
     * @return array<string, array<string, mixed>>
     */
    private function tentar(string $base, string $documento, array $tipos): array
    {
        $jars = array_combine($tipos, array_map(fn () => new CookieJar, $tipos));
        $fim = [];

        // ── 1 · formulário (versão do Inertia + cookies) ────────────────────────────────────────
        $paginas = $this->emParalelo($tipos, $jars, fn (PendingRequest $p) => $p->get("{$base}/consulta"));
        $versoes = [];
        foreach ($tipos as $t) {
            $versao = $paginas[$t] ? self::versaoInertia($paginas[$t]->body()) : null;

            if ($versao === null) {
                $fim[$t] = ['situacao' => null, 'erro' => 'O eproc do TRF6 não abriu o formulário de certidão.'];
            } else {
                $versoes[$t] = $versao;
            }
        }

        // ── 2 · captcha: busca e resolve em paralelo ─────────────────────────────────────────────
        $desafios = $this->emParalelo(array_keys($versoes), $jars, fn (PendingRequest $p) => $p->get("{$base}/captcha/api/default"));
        $chaves = array_filter(array_map(fn (?Response $d) => (string) ($d?->json('key') ?? ''), $desafios), fn (string $k) => $k !== '');
        $respostas = self::resolverCaptchas($chaves);
        $captchas = [];
        foreach (array_keys($desafios) as $t) {
            if (($respostas[$t] ?? null) === null) {
                $fim[$t] = ['situacao' => null, 'erro' => 'O captcha do eproc do TRF6 não fechou.', 'repetir' => true];
            } else {
                $captchas[$t] = [$chaves[$t], $respostas[$t]];
            }
        }

        // ── 3 · envio ────────────────────────────────────────────────────────────────────────────
        $envios = $this->emParalelo(array_keys($captchas), $jars, fn (PendingRequest $p, string $t) => $p->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => $versoes[$t],
            'X-Requested-With' => 'XMLHttpRequest',
            'X-XSRF-TOKEN' => urldecode((string) ($jars[$t]->getCookieByName('XSRF-TOKEN')?->getValue() ?? '')),
            'Referer' => "{$base}/consulta",
        ])->asJson()->post("{$base}/consulta", [
            'documento' => $documento,
            'tipoCertidao' => $t,
            'captcha' => (string) $captchas[$t][1],
            'captchaKey' => $captchas[$t][0],
        ]));
        $destinos = [];
        foreach ($envios as $t => $envio) {
            $destino = $envio?->header('Location');

            if (! is_string($destino) || $destino === '') {
                $fim[$t] = ['situacao' => null, 'erro' => 'O eproc do TRF6 não respondeu ao pedido.', 'repetir' => $envio === null];
            } else {
                $destinos[$t] = $destino;
            }
        }

        // ── 4 · até dois saltos: /certidao/{codigo} e, no CONSTA, /analise/{codigo} ──────────────
        // GET NORMAL, sem cabeçalho de Inertia: com ele a origem devolve 409 + `X-Inertia-Location`
        // (recarregue a página inteira). O HTML traz a mesma página no `data-page`.
        $telas = [];
        for ($salto = 0; $salto < 3 && $destinos !== []; $salto++) {
            $respostas = $this->emParalelo(array_keys($destinos), $jars, fn (PendingRequest $p, string $t) => $p->get($destinos[$t]));
            $destinos = [];

            foreach ($respostas as $t => $tela) {
                $telas[$t] = $tela;
                $proximo = $tela?->status() >= 300 && $tela?->status() < 400 ? $tela->header('Location') : null;

                if (is_string($proximo) && $proximo !== '') {
                    $destinos[$t] = $proximo;
                }
            }
        }

        $baixar = [];
        foreach ($telas as $t => $tela) {
            $pagina = self::paginaInertia((string) ($tela?->body() ?? ''));
            $componente = (string) ($pagina['component'] ?? '');
            $props = (array) ($pagina['props'] ?? []);

            if ($componente === 'Certidao/Negativa') {
                $codigo = (string) ($props['certidao']['codigo'] ?? '');

                if ($codigo !== '') {
                    $baixar[$t] = $codigo;
                } else {
                    $fim[$t] = ['situacao' => null, 'erro' => 'O eproc do TRF6 emitiu a negativa sem código.'];
                }
            } elseif (str_starts_with($componente, 'Analise/')) {
                $fim[$t] = ['situacao' => self::CONSTA, 'codigo' => $props['codigo'] ?? null];
            } elseif ($componente === 'Consulta/Index') {
                $fim[$t] = $this->errosDoFormulario((array) ($props['errors'] ?? []));
            } else {
                $fim[$t] = ['situacao' => null, 'erro' => "O eproc do TRF6 mostrou uma tela desconhecida ({$componente})."];
            }
        }

        // ── 5 · o PDF de cada negativa ───────────────────────────────────────────────────────────
        $pdfs = $this->emParalelo(array_keys($baixar), $jars, fn (PendingRequest $p, string $t) => $p->get("{$base}/certidao/download/{$baixar[$t]}"));
        foreach ($baixar as $t => $codigo) {
            $fim[$t] = $this->guardarPdf($pdfs[$t], $codigo, $documento, $t);
        }

        return $fim;
    }

    /**
     * O formulário voltou com erro: captcha (repete) ou documento (a origem recusou o documento).
     *
     * @param  array<string, mixed>  $erros
     * @return array<string, mixed>
     */
    private function errosDoFormulario(array $erros): array
    {
        if (isset($erros['captcha'])) {
            return ['situacao' => null, 'erro' => 'O eproc do TRF6 recusou o captcha.', 'repetir' => true];
        }

        if (isset($erros['documento'])) {
            return ['situacao' => null, 'documento_recusado' => true, 'erro' => trim((string) $erros['documento'])];
        }

        Log::warning('trf6-eproc: formulário voltou com erro desconhecido', ['erros' => array_keys($erros)]);

        return ['situacao' => null, 'erro' => 'O eproc do TRF6 devolveu o formulário sem emitir a certidão.'];
    }

    /** @return array<string, mixed> */
    private function guardarPdf(?Response $pdf, string $codigo, string $documento, string $tipo): array
    {
        $corpo = (string) ($pdf?->body() ?? '');

        if (! str_starts_with($corpo, '%PDF')) {
            // A negativa está emitida e a tela diz isso: o veredito vale, só falta a peça.
            return ['situacao' => self::NEGATIVA, 'codigo' => $codigo, 'arquivo' => null];
        }

        // No volume compartilhado com o nó de RPA, que junta este PDF ao do PJe.
        $relativo = 'rpa/trf6/trf6-eproc-'.$tipo.'-'.$documento.'-'.now()->getTimestampMs().'.pdf';
        $absoluto = storage_path('app/'.$relativo);
        @mkdir(dirname($absoluto), 0775, true);
        file_put_contents($absoluto, $corpo);

        return ['situacao' => self::NEGATIVA, 'codigo' => $codigo, 'arquivo' => $relativo];
    }

    /** A resposta do captcha matemático do mews: o inteiro cujo bcrypt é a `key`. */
    public static function resolverCaptcha(string $chave): ?int
    {
        foreach (self::candidatosCaptcha() as $candidato) {
            if (password_verify((string) $candidato, $chave)) {
                return $candidato;
            }
        }

        return null;
    }

    /**
     * Vários captchas de uma vez, cada um num processo PHP filho — `password_verify` é CPU (bcrypt
     * custo 12, 0,5–2,7 s por captcha), e em série três deles eram metade do tempo do lote.
     * Com um só, ou se os filhos falharem, resolve aqui mesmo: a pressa nunca custa a resposta.
     *
     * @param  array<string, string>  $chaves  por tipo
     * @return array<string, int|null>
     */
    public static function resolverCaptchas(array $chaves): array
    {
        if (count($chaves) < 2) {
            return array_map(fn (string $k) => self::resolverCaptcha($k), $chaves);
        }

        $codigo = 'foreach (['.implode(',', self::candidatosCaptcha()).'] as $c) { if (password_verify((string) $c, $argv[1])) { echo $c; exit; } }';

        try {
            $resultados = Process::concurrently(function (ProcessPool $pool) use ($chaves, $codigo) {
                foreach ($chaves as $t => $chave) {
                    $pool->as((string) $t)->timeout(30)->command([PHP_BINARY, '-r', $codigo, $chave]);
                }
            });
        } catch (\Throwable $e) {
            Log::info('trf6-eproc: captchas em paralelo falharam, resolvendo em série', ['erro' => $e->getMessage()]);

            return array_map(fn (string $k) => self::resolverCaptcha($k), $chaves);
        }

        $saida = [];
        foreach ($chaves as $t => $chave) {
            $lido = trim((string) $resultados[(string) $t]?->output());
            $saida[$t] = ctype_digit($lido) ? (int) $lido : self::resolverCaptcha($chave);
        }

        return $saida;
    }

    /**
     * Soma de `x ∈ [10, 30]` com `y ∈ [1, 9]` no padrão do pacote, então a faixa provável vem
     * primeiro; o resto cobre configuração diferente sem virar laço longo.
     *
     * @return list<int>
     */
    private static function candidatosCaptcha(): array
    {
        return [...range(11, 39), ...range(0, 10), ...range(40, 120)];
    }

    /**
     * O objeto de página do Inertia (`{component, props, url, version}`) que vem no `data-page` do HTML.
     *
     * @return array<string, mixed>|null
     */
    public static function paginaInertia(string $html): ?array
    {
        if (! preg_match('/data-page="([^"]*)"/', $html, $m)) {
            return null;
        }

        $pagina = json_decode(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

        return is_array($pagina) ? $pagina : null;
    }

    /** A versão do Inertia vem no `data-page` do HTML; sem ela o POST volta 409. */
    public static function versaoInertia(string $html): ?string
    {
        return preg_match('/&quot;version&quot;:&quot;([a-f0-9]+)&quot;|"version":"([a-f0-9]+)"/', $html, $m)
            ? ($m[1] !== '' ? $m[1] : $m[2])
            : null;
    }

    /**
     * Um pedido por tipo, todos ao mesmo tempo, cada um com a sessão (cookies) do seu tipo.
     * Falha de conexão vira `null` no lugar daquele tipo — nunca derruba os outros.
     *
     * @param  list<string>  $tipos
     * @param  array<string, CookieJar>  $jars
     * @param  callable(PendingRequest, string): mixed  $pedido
     * @return array<string, Response|null>
     */
    private function emParalelo(array $tipos, array $jars, callable $pedido): array
    {
        if ($tipos === []) {
            return [];
        }

        try {
            $respostas = Http::pool(function (Pool $pool) use ($tipos, $jars, $pedido) {
                foreach ($tipos as $t) {
                    $pedido($this->configurar($pool->as($t), $jars[$t]), $t);
                }
            });
        } catch (\Throwable $e) {
            Log::info('trf6-eproc: chamada falhou', ['erro' => $e->getMessage()]);

            return array_fill_keys($tipos, null);
        }

        $saida = [];
        foreach ($tipos as $t) {
            $r = $respostas[$t] ?? null;

            if ($r instanceof \Throwable) {
                Log::info('trf6-eproc: chamada falhou', ['tipo' => $t, 'erro' => $r->getMessage()]);
            }

            $saida[$t] = $r instanceof Response ? $r : null;
        }

        return $saida;
    }

    private function configurar(PendingRequest $pedido, CookieJar $jar): PendingRequest
    {
        return $pedido->withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html, application/xhtml+xml',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
        ])->withOptions(['cookies' => $jar, 'allow_redirects' => false])
            ->timeout((int) config('consultas.providers.trf6_eproc.timeout', 40));
    }
}
