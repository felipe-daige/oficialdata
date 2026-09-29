<?php

namespace App\Services\Consultas\Trf6;

use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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
        if (! in_array($tipo, self::TIPOS, true)) {
            return ['situacao' => null, 'erro' => "tipo de certidão desconhecido: {$tipo}"];
        }

        $base = rtrim((string) config('consultas.providers.trf6_eproc.url', 'https://certidao.trf6.jus.br'), '/');

        // Duas voltas: o captcha é determinístico, mas a sessão pode expirar entre as chamadas.
        for ($volta = 1; $volta <= 2; $volta++) {
            $r = $this->tentar($base, $documento, $tipo);

            if (($r['repetir'] ?? false) !== true) {
                return $r;
            }
        }

        return ['situacao' => null, 'erro' => $r['erro'] ?? 'O eproc do TRF6 não aceitou o pedido.'];
    }

    /** @return array<string, mixed> */
    private function tentar(string $base, string $documento, string $tipo): array
    {
        $jar = new CookieJar;
        $cliente = $this->cliente($jar, $base);

        $pagina = $this->chamar(fn () => $cliente->get("{$base}/consulta"));
        $versao = $pagina ? self::versaoInertia($pagina->body()) : null;
        if ($versao === null) {
            return ['situacao' => null, 'erro' => 'O eproc do TRF6 não abriu o formulário de certidão.'];
        }

        $desafio = $this->chamar(fn () => $cliente->get("{$base}/captcha/api/default"));
        $chave = (string) ($desafio?->json('key') ?? '');
        $resposta = $chave !== '' ? self::resolverCaptcha($chave) : null;
        if ($resposta === null) {
            return ['situacao' => null, 'erro' => 'O captcha do eproc do TRF6 não fechou.', 'repetir' => true];
        }

        $xsrf = urldecode((string) ($jar->getCookieByName('XSRF-TOKEN')?->getValue() ?? ''));
        $inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest'];

        $envio = $this->chamar(fn () => $cliente->withHeaders($inertia + [
            'X-XSRF-TOKEN' => $xsrf,
            'Referer' => "{$base}/consulta",
        ])->asJson()->post("{$base}/consulta", [
            'documento' => $documento,
            'tipoCertidao' => $tipo,
            'captcha' => (string) $resposta,
            'captchaKey' => $chave,
        ]));

        $destino = $envio?->header('Location');
        if (! is_string($destino) || $destino === '') {
            return ['situacao' => null, 'erro' => 'O eproc do TRF6 não respondeu ao pedido.', 'repetir' => $envio === null];
        }

        // Até dois saltos: /certidao/{codigo} e, no CONSTA, /analise/{codigo}.
        $tela = null;
        for ($salto = 0; $salto < 3 && is_string($destino) && $destino !== ''; $salto++) {
            // GET NORMAL, sem cabeçalho de Inertia: com ele a origem devolve 409 +
            // `X-Inertia-Location` (recarregue a página inteira). O HTML traz a mesma página no `data-page`.
            $tela = $this->chamar(fn () => $this->cliente($jar, $base)->get($destino));
            $destino = $tela?->status() >= 300 && $tela?->status() < 400 ? $tela->header('Location') : null;
        }

        $pagina = self::paginaInertia((string) ($tela?->body() ?? ''));
        $componente = (string) ($pagina['component'] ?? '');
        $props = (array) ($pagina['props'] ?? []);

        return match (true) {
            $componente === 'Certidao/Negativa' => $this->baixar($cliente, $base, (string) ($props['certidao']['codigo'] ?? ''), $documento, $tipo),
            str_starts_with($componente, 'Analise/') => ['situacao' => self::CONSTA, 'codigo' => $props['codigo'] ?? null],
            $componente === 'Consulta/Index' => $this->errosDoFormulario((array) ($props['errors'] ?? [])),
            default => ['situacao' => null, 'erro' => "O eproc do TRF6 mostrou uma tela desconhecida ({$componente})."],
        };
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
    private function baixar(PendingRequest $cliente, string $base, string $codigo, string $documento, string $tipo): array
    {
        if ($codigo === '') {
            return ['situacao' => null, 'erro' => 'O eproc do TRF6 emitiu a negativa sem código.'];
        }

        $pdf = $this->chamar(fn () => $cliente->get("{$base}/certidao/download/{$codigo}"));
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

    /**
     * A resposta do captcha matemático do mews: o inteiro cujo bcrypt é a `key`.
     *
     * Soma de `x ∈ [10, 30]` com `y ∈ [1, 9]` no padrão do pacote, então a faixa provável vem
     * primeiro; o resto cobre configuração diferente sem virar laço longo.
     */
    public static function resolverCaptcha(string $chave): ?int
    {
        foreach ([...range(11, 39), ...range(0, 10), ...range(40, 120)] as $candidato) {
            if (password_verify((string) $candidato, $chave)) {
                return $candidato;
            }
        }

        return null;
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

    /** @param  callable(): Response  $chamada */
    private function chamar(callable $chamada): ?Response
    {
        try {
            return $chamada();
        } catch (\Throwable $e) {
            Log::info('trf6-eproc: chamada falhou', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    private function cliente(CookieJar $jar, string $base): PendingRequest
    {
        return Http::withHeaders([
            'User-Agent' => self::UA,
            'Accept' => 'text/html, application/xhtml+xml',
            'Accept-Language' => 'pt-BR,pt;q=0.9',
        ])->withOptions(['cookies' => $jar, 'allow_redirects' => false])
            ->timeout((int) config('consultas.providers.trf6_eproc.timeout', 40));
    }
}
