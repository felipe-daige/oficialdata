<?php

namespace App\Services\Consultas\SefazMg;

use App\Services\Clearance\CertificadoDigitalService;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Sessão autenticada no CDT da SEFAZ-MG — login por **certificado digital A1, via mTLS**.
 *
 * O portal (`cdt.fazenda.mg.gov.br`) é uma SPA por trás de um Keycloak (`acesso.fazenda.mg.gov.br`,
 * realm `extranet`, client público `cdt-frontend`). Ele oferece dois caminhos de login, GOV.BR e
 * Certificado Digital — e o do certificado pede o certificado **no handshake TLS**, não num campo
 * de formulário. Medição completa: `docs/plataforma/camada-consultas/sefaz-mg-cdt.md`.
 *
 * 🔴 **Isto existe porque os dois caminhos pelo provedor estão fechados**, cada um por um motivo,
 * ambos medidos em 2026-08-28: InfoSimples + GOV.BR devolve `620` **faturado** (exige que o titular
 * do login autorize manualmente no portal, uma vez); InfoSimples + A1 devolve `604`, porque eles
 * exigem os `pkcs12_*` cifrados num esquema que não é público. Aqui não há provedor no meio.
 *
 * **Três chamadas para autenticar, e só a segunda usa o certificado:**
 *
 * 1. `GET .../openid-connect/auth` com **PKCE S256** → HTML do "Login Único".
 * 2. `GET` do link `broker/certificate/login` **com `cert`/`ssl_key`** → 3 redirects → `code`.
 * 3. `POST .../token` com o `code_verifier` → `access_token`.
 *
 * ⚠️ **O `code` volta no FRAGMENTO** do `Location` (`response_mode=fragment`), não na query. Cliente
 * HTTP que descarta fragmento perde o código — por isso os redirects são seguidos À MÃO aqui, e a
 * cadeia para no primeiro `Location` que traz `code=`. Seguir até o fim seria uma requisição a mais
 * ao portal sem nada a ganhar.
 *
 * **O token dura 300 s e é reaproveitável** (medido: 4 consultas seguidas sem relogar). Um lote
 * inteiro cabe num login — daí o cache. O `expires_in` da própria resposta define o TTL, com margem;
 * nunca um número escrito à mão, que envelheceria calado se eles encurtarem a sessão.
 */
class SefazMgSessao
{
    private const CACHE_TOKEN = 'sefaz_mg:cdt:token';

    private const CACHE_LOCK = 'sefaz_mg:cdt:login';

    /** Margem sobre o `expires_in` da origem: token que vence no meio da consulta é falha nossa. */
    private const MARGEM_SEGUNDOS = 60;

    /** Teto de saltos na cadeia de redirect do broker. Medido: são 3. */
    private const MAX_REDIRECTS = 8;

    /**
     * A dependência é resolvida no PRIMEIRO USO, nunca aqui.
     *
     * 🔴 O `FonteRegistry` instancia a fonte — e com ela esta sessão — dentro do BOOT. Resolver
     * container no construtor é a receita de derrubar a aplicação inteira em 500 no dia em que a
     * dependência ganhar um construtor que falhe ([[feedback-fonte-nova-derruba-boot]]).
     */
    public function __construct(private ?CertificadoDigitalService $certificados = null) {}

    private function certificados(): CertificadoDigitalService
    {
        return $this->certificados ??= app(CertificadoDigitalService::class);
    }

    /**
     * Bearer válido, do cache ou de um login novo. `null` quando não há como autenticar — e aí a
     * fonte fica INDISPONÍVEL sem cobrar, em vez de devolver um erro que parece do alvo.
     */
    public function token(bool $forcarNovo = false): ?string
    {
        if ($forcarNovo) {
            $this->esquecer();
        } else {
            $cache = Cache::get(self::CACHE_TOKEN);

            if (is_string($cache) && $cache !== '') {
                return $cache;
            }
        }

        // Vários workers do mesmo lote chegam aqui juntos. Sem trava, cada um abre uma sessão no
        // Keycloak da SEFAZ para jogar fora em seguida — barulho num portal público por nada.
        $lock = Cache::lock(self::CACHE_LOCK, 60);

        try {
            if (! $lock->block(25)) {
                return null;
            }
        } catch (\Throwable $e) {
            // Driver de cache sem suporte a lock não pode virar "não autentica": segue sem trava.
            return $this->autenticarEGuardar();
        }

        try {
            $cache = Cache::get(self::CACHE_TOKEN);

            if (! $forcarNovo && is_string($cache) && $cache !== '') {
                return $cache;
            }

            return $this->autenticarEGuardar();
        } finally {
            $lock->release();
        }
    }

    /** Descarta o token guardado — usado quando a origem responde `401` no meio do lote. */
    public function esquecer(): void
    {
        Cache::forget(self::CACHE_TOKEN);
    }

    /** Há material de certificado configurado? Sem isto a fonte nem se anuncia. */
    public function temCertificado(): bool
    {
        return $this->caminhoPfx() !== null;
    }

    private function autenticarEGuardar(): ?string
    {
        $resposta = $this->autenticar();

        if ($resposta === null) {
            return null;
        }

        $ttl = max(30, (int) ($resposta['expires_in'] ?? 300) - self::MARGEM_SEGUNDOS);

        Cache::put(self::CACHE_TOKEN, $resposta['access_token'], $ttl);

        return $resposta['access_token'];
    }

    /**
     * O login inteiro. Devolve `['access_token' => …, 'expires_in' => …]` ou `null`.
     *
     * @return array{access_token: string, expires_in: int}|null
     */
    private function autenticar(): ?array
    {
        $pem = $this->materialPem();

        if ($pem === null) {
            return null;
        }

        // 🔴 A chave privada precisa existir COMO ARQUIVO: o Guzzle recebe `cert`/`ssl_key` por
        // caminho, não por string. Fica `0600` e é apagada no `finally`, inclusive em exceção.
        $arquivo = tempnam(sys_get_temp_dir(), 'mtls');

        if ($arquivo === false) {
            return null;
        }

        try {
            file_put_contents($arquivo, $pem);
            chmod($arquivo, 0o600);

            $verifier = bin2hex(random_bytes(40));
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

            $jar = new CookieJar;
            $cliente = Http::withOptions([
                'cookies' => $jar,
                'cert' => $arquivo,
                'ssl_key' => $arquivo,
                'allow_redirects' => false,
            ])
                ->withHeaders(['User-Agent' => $this->userAgent()])
                ->timeout($this->timeout());

            $linkCertificado = $this->paginaDeLogin($cliente, $challenge);

            if ($linkCertificado === null) {
                return null;
            }

            $code = $this->codeDoBroker($cliente, $linkCertificado);

            if ($code === null) {
                return null;
            }

            return $this->trocarCodePorToken($cliente, $code, $verifier);
        } catch (\Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($arquivo);
        }
    }

    /**
     * Passo 1 — a página do "Login Único", de onde sai o link do certificado.
     *
     * ⚠️ O link vem em caminho **RELATIVO** no HTML (`/realms/extranet/broker/certificate/login?…`).
     * Procurar por URL absoluta não acha nada, e o sintoma é indistinguível de "o portal mudou".
     * `tab_id` e `session_code` são efêmeros: só valem dentro da sessão que este GET acabou de abrir.
     */
    private function paginaDeLogin(\Illuminate\Http\Client\PendingRequest $cliente, string $challenge): ?string
    {
        $resposta = $cliente->get($this->acesso().'/realms/extranet/protocol/openid-connect/auth', [
            'client_id' => $this->clientId(),
            'redirect_uri' => $this->portal().'/',
            'response_type' => 'code',
            'response_mode' => 'fragment',
            'scope' => 'openid',
            'state' => bin2hex(random_bytes(8)),
            'nonce' => bin2hex(random_bytes(8)),
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        if (! $resposta->successful()) {
            $this->avisar('a página de login do CDT não abriu', ['http' => $resposta->status()]);

            return null;
        }

        if (! preg_match('#/?realms/extranet/broker/certificate/login[^"\'<>\s]+#', $resposta->body(), $m)) {
            $this->avisar('o link de login por certificado não está na página do CDT');

            return null;
        }

        return $this->acesso().'/'.ltrim(html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5), '/');
    }

    /**
     * Passo 2 — o handshake mTLS e a cadeia de redirect até o `code`.
     *
     * É aqui que o certificado é apresentado. Sem ele o Keycloak recusa a conexão no próprio TLS;
     * com ele a cadeia medida é `303 → 302 → 302` e termina no `redirect_uri` com `#state=…&code=…`.
     *
     * 🔴 **NÃO se pode parar no primeiro `code=` da cadeia.** O salto do meio
     * (`.../broker/certificate/endpoint?…&code=…`) TAMBÉM carrega um `code`, e ele é do realm
     * INTERNO `certificate` — existe para o próprio endpoint consumir e trocar pela identidade.
     * Mandá-lo ao `token` do realm `extranet` devolve `400 invalid_grant: "Code not valid"`. Custou
     * o primeiro smoke real (2026-08-28): o `curl` passava porque seguia a cadeia até o fim e
     * gastava o intermediário no caminho.
     *
     * Por isso a condição de parada é o DESTINO, não a presença do parâmetro: o único `code` que é
     * nosso é o que chega ao `redirect_uri` — que é literalmente o que o OIDC promete.
     */
    private function codeDoBroker(\Illuminate\Http\Client\PendingRequest $cliente, string $url): ?string
    {
        for ($salto = 0; $salto < self::MAX_REDIRECTS; $salto++) {
            $resposta = $cliente->get($url);
            $destino = $resposta->header('Location');

            if ($destino === '' || $destino === null) {
                $this->avisar('o broker do certificado parou sem redirect', [
                    'http' => $resposta->status(),
                    'salto' => $salto,
                ]);

                return null;
            }

            if (! $this->ehRedirectUri($destino)) {
                $url = str_starts_with($destino, 'http') ? $destino : $this->acesso().'/'.ltrim($destino, '/');

                continue;
            }

            $campos = $this->camposDe($destino);

            if (($campos['code'] ?? '') !== '') {
                return (string) $campos['code'];
            }

            $this->avisar('o portal do CDT respondeu sem code', [
                'erro' => (string) ($campos['error'] ?? ''),
                'descricao' => (string) ($campos['error_description'] ?? ''),
            ]);

            return null;
        }

        $this->avisar('a cadeia de redirect do CDT não terminou no portal');

        return null;
    }

    /** O redirect voltou para a NOSSA aplicação (o `redirect_uri` do fluxo)? */
    private function ehRedirectUri(string $destino): bool
    {
        return str_starts_with($destino, $this->portal().'/') || $destino === $this->portal();
    }

    /**
     * Parâmetros de um destino de redirect.
     *
     * ⚠️ Lê o FRAGMENTO junto com a query: o fluxo é `response_mode=fragment`, então `code` e
     * `error` voltam depois do `#`. Ler só a query devolveria vazio sempre.
     *
     * @return array<string, mixed>
     */
    private function camposDe(string $destino): array
    {
        $partes = parse_url($destino);
        $campos = [];
        parse_str(($partes['fragment'] ?? '').'&'.($partes['query'] ?? ''), $campos);

        return $campos;
    }

    /** Passo 3 — o `code` vira Bearer. Sem client secret: `cdt-frontend` é client PÚBLICO. */
    private function trocarCodePorToken(
        \Illuminate\Http\Client\PendingRequest $cliente,
        string $code,
        string $verifier,
    ): ?array {
        $resposta = $cliente->asForm()->post(
            $this->acesso().'/realms/extranet/protocol/openid-connect/token',
            [
                'grant_type' => 'authorization_code',
                'client_id' => $this->clientId(),
                'code' => $code,
                'redirect_uri' => $this->portal().'/',
                'code_verifier' => $verifier,
            ],
        );

        $token = (string) $resposta->json('access_token', '');

        if (! $resposta->successful() || $token === '') {
            // 🔴 O motivo vem no CORPO (`error` + `error_description` do OAuth2), não no código: um
            // `400` seco não distingue PKCE errado de `redirect_uri` divergente de code expirado.
            // Sem estes dois campos o diagnóstico exige refazer o login com instrumentação — foi o
            // que custou uma volta no primeiro smoke real (2026-08-28).
            $this->avisar('o CDT não trocou o code por token', [
                'http' => $resposta->status(),
                'erro' => (string) $resposta->json('error', ''),
                'descricao' => (string) $resposta->json('error_description', ''),
            ]);

            return null;
        }

        return [
            'access_token' => $token,
            'expires_in' => (int) $resposta->json('expires_in', 300),
        ];
    }

    /** Certificado + chave em PEM, do `.pfx` de sistema. `null` quando não há material utilizável. */
    private function materialPem(): ?string
    {
        $caminho = $this->caminhoPfx();
        $senha = (string) config('consultas.certificado_a1.senha', '');

        if ($caminho === null || $senha === '') {
            return null;
        }

        try {
            $disco = Storage::disk('local');

            if (! $disco->exists($caminho)) {
                $this->avisar('certificado A1 de sistema não encontrado', ['caminho' => $caminho]);

                return null;
            }

            $pem = $this->certificados()->pemParaMtls((string) $disco->get($caminho), $senha);

            if ($pem === null) {
                // Aqui o sintoma engana: OpenSSL 3 recusa a cifra legada da ICP-Brasil e reporta
                // "senha incorreta" para senha certa. O fallback `-legacy` já roda lá dentro — se
                // nem ele abriu, o problema é outro.
                $this->avisar('não foi possível abrir o certificado A1 para mTLS');
            }

            return $pem;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * O `.pfx` de sistema, do mesmo lugar que a `CredencialGovBr` lê.
     *
     * ⚠️ **Não passa por `certificado_a1.ativo`.** Aquele gate liga o envio do `.pfx` à InfoSimples,
     * que está bloqueado pela cifra deles e por isso nasceu desligado. Aqui o certificado vai
     * direto ao órgão, num caminho que foi medido funcionando — amarrar os dois deixaria esta fonte
     * refém de uma trava que existe por outro motivo. Quem liga e desliga ESTA fonte é
     * `advocacia.fontes_publicas_liberadas`.
     */
    private function caminhoPfx(): ?string
    {
        $caminho = trim((string) config('consultas.certificado_a1.caminho', ''));

        return $caminho !== '' ? $caminho : null;
    }

    private function acesso(): string
    {
        return rtrim((string) config('consultas.providers.sefaz_mg.acesso_url', 'https://acesso.fazenda.mg.gov.br'), '/');
    }

    private function portal(): string
    {
        return rtrim((string) config('consultas.providers.sefaz_mg.base_url', 'https://cdt.fazenda.mg.gov.br'), '/');
    }

    private function clientId(): string
    {
        return (string) config('consultas.providers.sefaz_mg.client_id', 'cdt-frontend');
    }

    private function timeout(): int
    {
        return (int) config('consultas.providers.sefaz_mg.timeout', 45);
    }

    private function userAgent(): string
    {
        return (string) config(
            'consultas.providers.sefaz_mg.user_agent',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
        );
    }

    private function avisar(string $mensagem, array $contexto = []): void
    {
        Log::warning('CDT SEFAZ-MG: '.$mensagem, $contexto);
    }
}
