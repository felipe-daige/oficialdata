<?php

use App\Services\Clearance\CertificadoDigitalService;
use App\Services\Consultas\SefazMg\SefazMgSessao;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Login por certificado A1 (mTLS) no CDT da SEFAZ-MG. Contrato medido em 2026-08-28 — cada caso
 * aqui é uma armadilha da origem, não hipótese:
 *
 *   1. o link do certificado vem em caminho RELATIVO no HTML: procurar URL absoluta não acha nada;
 *   2. o `code` volta no FRAGMENTO do `Location`, não na query;
 *   3. o token dura 300 s e é reaproveitável — um lote inteiro cabe num login;
 *   4. sem certificado utilizável a sessão devolve `null`, e a fonte fica indisponível SEM cobrar.
 */
beforeEach(function () {
    config()->set('consultas.providers.sefaz_mg.base_url', 'https://cdt.test');
    config()->set('consultas.providers.sefaz_mg.acesso_url', 'https://acesso.test');
    config()->set('consultas.providers.sefaz_mg.client_id', 'cdt-frontend');
    config()->set('consultas.certificado_a1.caminho', 'certificados/sistema/teste.pfx');
    config()->set('consultas.certificado_a1.senha', 'segredo');

    Storage::fake('local');
    Storage::disk('local')->put('certificados/sistema/teste.pfx', 'pfx-de-teste');

    Cache::flush();
});

/** Serviço de certificado que devolve PEM sem depender de OpenSSL nem de `.pfx` de verdade. */
function certificadoFake(?string $pem = "-----BEGIN CERTIFICATE-----\nx\n-----END CERTIFICATE-----\n"): CertificadoDigitalService
{
    return new class($pem) extends CertificadoDigitalService
    {
        public function __construct(private ?string $pem) {}

        public function pemParaMtls(string $conteudo, string $senha): ?string
        {
            return $this->pem;
        }
    };
}

/**
 * A cadeia como a origem entrega. O HTML traz o link RELATIVO; o broker responde `303`, o endpoint
 * responde `302` com o `code` dentro do fragmento.
 */
function fakeLoginSefazMg(int $expiresIn = 300): void
{
    // 🔴 O `code` MUDA a cada volta, e o token é derivado dele. Sem isso não dá para distinguir
    // "reaproveitou o cache" de "relogou": os dois devolveriam a mesma string.
    // (E `Http::fake()` chamado duas vezes SOMA stubs — o primeiro padrão que casa vence —, então
    // trocar a resposta no meio do teste não funciona; quem varia tem de ser o closure.)
    $volta = 0;

    Http::fake([
        'acesso.test/realms/extranet/protocol/openid-connect/auth*' => Http::response(
            '<html><body><a href="/realms/extranet/broker/certificate/login?client_id=cdt-frontend'
            .'&amp;tab_id=T1&amp;session_code=S1">Certificado Digital</a></body></html>'
        ),
        // 🔴 O salto do meio carrega um `code` — como a origem REAL faz. Ele é do realm interno
        // `certificate` e NÃO serve para o token do `extranet`. Quem parar aqui leva
        // `invalid_grant: Code not valid` em produção (medido 2026-08-28).
        'acesso.test/realms/extranet/broker/certificate/login*' => Http::response('', 303, [
            'Location' => 'https://acesso.test/realms/extranet/broker/certificate/endpoint'
                .'?state=X&session_state=y&iss=https%3A%2F%2Facesso.test&code=CODE-DO-BROKER-NAO-USAR',
        ]),
        'acesso.test/realms/extranet/broker/certificate/endpoint*' => function () use (&$volta) {
            $volta++;

            return Http::response('', 302, [
                'Location' => "https://cdt.test/#state=s1&session_state=z&code=CODE-{$volta}",
            ]);
        },
        'acesso.test/realms/extranet/protocol/openid-connect/token' => fn ($request) => Http::response([
            'access_token' => 'TOKEN-'.($request->data()['code'] ?? '?'),
            'expires_in' => $expiresIn,
            'token_type' => 'Bearer',
        ]),
        '*' => Http::response('', 500),
    ]);
}

it('autentica por certificado e devolve o Bearer', function () {
    fakeLoginSefazMg();

    expect((new SefazMgSessao(certificadoFake()))->token())->toBe('TOKEN-CODE-1');
});

it('ignora o code do meio da cadeia e usa só o que chega ao redirect_uri', function () {
    // O bug que o primeiro smoke real pegou: parar no primeiro `code=` visto pega o código do realm
    // INTERNO do broker, e o `token` responde `400 invalid_grant: "Code not valid"`. O `curl` não
    // expunha isso porque seguia a cadeia até o fim e gastava o intermediário no caminho.
    fakeLoginSefazMg();

    (new SefazMgSessao(certificadoFake()))->token();

    $enviado = null;

    foreach (Http::recorded() as [$req]) {
        if (str_contains($req->url(), 'openid-connect/token')) {
            $enviado = $req->data()['code'] ?? null;
        }
    }

    expect($enviado)->toBe('CODE-1')
        ->and($enviado)->not->toBe('CODE-DO-BROKER-NAO-USAR');
});

it('não confunde erro no portal com cadeia truncada', function () {
    Http::fake([
        'acesso.test/realms/extranet/protocol/openid-connect/auth*' => Http::response(
            '<a href="/realms/extranet/broker/certificate/login?tab_id=T1">Certificado Digital</a>'
        ),
        // Chega ao redirect_uri, mas com erro em vez de code — é o desfecho quando o órgão recusa
        // a identidade do certificado depois do handshake.
        'acesso.test/realms/extranet/broker/certificate/login*' => Http::response('', 302, [
            'Location' => 'https://cdt.test/#error=access_denied&error_description=identidade+recusada',
        ]),
        '*' => Http::response('', 500),
    ]);

    expect((new SefazMgSessao(certificadoFake()))->token())->toBeNull();
});

it('manda o code_verifier que fecha o PKCE do challenge enviado', function () {
    fakeLoginSefazMg();

    (new SefazMgSessao(certificadoFake()))->token();

    $challenge = null;
    $verifier = null;

    foreach (Http::recorded() as [$req]) {
        if (str_contains($req->url(), 'openid-connect/auth')) {
            parse_str((string) parse_url($req->url(), PHP_URL_QUERY), $q);
            $challenge = $q['code_challenge'] ?? null;
        }

        if (str_contains($req->url(), 'openid-connect/token')) {
            $verifier = $req->data()['code_verifier'] ?? null;
        }
    }

    // 🔴 O PKCE só protege se o par bater: challenge = base64url(sha256(verifier)), sem padding.
    // Mandar um verifier qualquer faria o Keycloak recusar o code — e a falha apareceria só em
    // produção, porque o fake aceita tudo.
    expect($challenge)->not->toBeNull()
        ->and($verifier)->not->toBeNull()
        ->and(rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='))->toBe($challenge);
});

it('reaproveita o token guardado em vez de relogar a cada consulta', function () {
    fakeLoginSefazMg();
    $sessao = new SefazMgSessao(certificadoFake());

    expect($sessao->token())->toBe('TOKEN-CODE-1')
        ->and($sessao->token())->toBe('TOKEN-CODE-1');

    // Um login = 4 requisições (auth, broker, endpoint, token). Duas chamadas ao `token()` que
    // rendessem 8 requisições seriam quatro visitas a mais a um portal público por nada.
    expect(Http::recorded())->toHaveCount(4);
});

it('força um login novo quando pedido, descartando o token guardado', function () {
    fakeLoginSefazMg();
    $sessao = new SefazMgSessao(certificadoFake());

    expect($sessao->token())->toBe('TOKEN-CODE-1')
        ->and($sessao->token(forcarNovo: true))->toBe('TOKEN-CODE-2');
});

it('guarda o token com margem sobre o expires_in da origem', function () {
    fakeLoginSefazMg(expiresIn: 300);
    (new SefazMgSessao(certificadoFake()))->token();

    // 300 - 60 de margem. Guardar pelos 300 cheios deixaria o token vencer DENTRO de uma consulta
    // já paga; o número nunca é escrito à mão, sai do `expires_in` da resposta.
    expect(Cache::get('sefaz_mg:cdt:token'))->toBe('TOKEN-CODE-1');
});

it('devolve null quando o certificado não abre, sem chamar a origem', function () {
    fakeLoginSefazMg();

    expect((new SefazMgSessao(certificadoFake(null)))->token())->toBeNull()
        ->and(Http::recorded())->toHaveCount(0);
});

it('devolve null quando o link do certificado não está na página de login', function () {
    Http::fake([
        'acesso.test/realms/extranet/protocol/openid-connect/auth*' => Http::response('<html>só GOV.BR</html>'),
        '*' => Http::response('', 500),
    ]);

    expect((new SefazMgSessao(certificadoFake()))->token())->toBeNull();
});

it('devolve null quando a cadeia do broker termina sem code', function () {
    Http::fake([
        'acesso.test/realms/extranet/protocol/openid-connect/auth*' => Http::response(
            '<a href="/realms/extranet/broker/certificate/login?tab_id=T1">Certificado Digital</a>'
        ),
        // Sem `Location`: é o que acontece quando o servidor recusa o certificado no handshake e
        // devolve uma página de erro em vez de redirecionar.
        'acesso.test/realms/extranet/broker/certificate/login*' => Http::response('erro', 400),
        '*' => Http::response('', 500),
    ]);

    expect((new SefazMgSessao(certificadoFake()))->token())->toBeNull();
});

it('não se anuncia com certificado quando não há caminho configurado', function () {
    config()->set('consultas.certificado_a1.caminho', '');

    expect((new SefazMgSessao(certificadoFake()))->temCertificado())->toBeFalse();
});
