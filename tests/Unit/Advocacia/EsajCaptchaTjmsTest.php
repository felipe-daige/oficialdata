<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Fontes\Advocacia\TjmsEsajPrimeiroGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;

/**
 * 🔴 O 1º grau do TJMS (`cpopg5`) exige reCAPTCHA v3 — e sem ele responde o FORMULÁRIO.
 *
 * Formulário não é "nada consta", mas o parser não o reconhece e a consulta virava `retry`. Medido
 * em 2026-09-11: com sessão, `_csrf` e `uuidCaptcha` ainda vinha o formulário; com o token do
 * captcha resolvido (7 s, CapSolver), a MESMA busca devolveu **500 processos do Itaú**
 * (`Itaú Unibanco S/A`, 1º: `0016295-73.2008.8.12.0115`).
 *
 * ⚠️ A detecção é por RESPOSTA, não por lista de tribunais: página não reconhecida que traz
 * `recaptcha_response_token` significa "refaça com captcha". Portal que não pede captcha não paga
 * pedágio nenhum, e tribunal que passar a pedir é atendido sem deploy.
 */
class CapSolverDoTesteTjms extends CapSolver
{
    public function resolverRecaptchaV3(string $siteKey, string $pageUrl, string $pageAction = 'submit', ?float $scoreMinimo = null): ?string
    {
        return 'TOKEN-CAPTCHA';
    }
}

function formularioComCaptcha(): string
{
    return '<html><body><form id="formConsulta" method="GET" action="/cpopg5/search.do">'
        .'<input type="hidden" name="_csrf" value="TOKEN-CSRF"/>'
        .'<input type="hidden" name="uuidCaptcha" value=""/>'
        .'<input type="hidden" name="recaptcha_response_token" id="id_recaptcha_response_token"/>'
        ."</form><script>grecaptcha.execute('SITEKEY-TJMS', {action: 'consulta'}).then(function (t) {});</script></body></html>";
}

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjms_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjms', [
        'url' => 'https://tjms.test',
        'captcha_pronto' => true,
        'custo_captcha' => 0.01,
        'cadernos' => ['primeiro-grau' => 'cpopg5'],
    ]);
    config()->set('consultas.providers.esaj.max_fichas', 1);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
});

test('o 1o grau do TJMS resolve o captcha e entrega a relacao', function () {
    Http::fake(function ($request) {
        $url = urldecode($request->url());

        return match (true) {
            str_contains($url, 'captchaControleAcesso.do') => Http::response('{"uuidCaptcha":"sajcaptcha_teste"}'),
            str_contains($url, 'search.do') && str_contains($url, 'recaptcha_response_token=TOKEN-CAPTCHA') => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html'))),
            str_contains($url, 'show.do') => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_ficha.html'))),
            default => Http::response(formularioComCaptcha()),
        };
    });

    $fonte = new TjmsEsajPrimeiroGrauFonte;
    $resposta = (new EsajProvider(capsolver: new CapSolverDoTesteTjms))
        ->consultar('esaj/tjms/primeiro-grau', ['documento' => '60701190000104']);
    $bloco = $fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()];

    expect($resposta->status)->toBe('sucesso')
        ->and($bloco['status'])->toBe('Positiva')
        ->and($bloco['registros'])->not->toBeEmpty()
        // 🔴 O captcha é gasto NOSSO e nasce declarado — `price` é o que vira `provedor_custos`.
        ->and($resposta->price)->toBe(0.01);

    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'search.do')
        && str_contains(urldecode($r->url()), '_csrf=TOKEN-CSRF')
        && str_contains(urldecode($r->url()), 'uuidCaptcha=sajcaptcha_teste'));
});

test('o 1o grau do TJMS resolve o captcha tambem na busca por NUMERO e entrega a ficha', function () {
    // Medido em 2026-09-30: o `cpopg5` passou a pedir captcha também no `NUMPROC`. Sem isto todo
    // processo monitorado do TJMS 1º grau virava `retry` — inclusive o 11446, lido em 24/09.
    Http::fake(function ($request) {
        $url = urldecode($request->url());

        return match (true) {
            str_contains($url, 'captchaControleAcesso.do') => Http::response('{"uuidCaptcha":"sajcaptcha_teste"}'),
            str_contains($url, 'search.do') && str_contains($url, 'NUMPROC') && str_contains($url, 'recaptcha_response_token=TOKEN-CAPTCHA') => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_ficha.html'))),
            default => Http::response(formularioComCaptcha()),
        };
    });

    $resposta = (new EsajProvider(capsolver: new CapSolverDoTesteTjms))
        ->consultar('esaj/tjms/primeiro-grau', ['processo' => '08333631020158120001']);

    expect($resposta->status)->toBe('sucesso')
        ->and($resposta->raw['data'][0]['processos'][0]['ultimas_movimentacoes'] ?? [])->not->toBeEmpty()
        ->and($resposta->price)->toBe(0.01);

    Http::assertSent(fn ($r) => str_contains(urldecode($r->url()), 'NUMPROC')
        && str_contains(urldecode($r->url()), '_csrf=TOKEN-CSRF')
        && str_contains(urldecode($r->url()), 'recaptcha_response_token=TOKEN-CAPTCHA'));
});

test('portal sem captcha nao paga pedagio nenhum', function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['tjsp_esaj_primeiro_grau']);
    config()->set('consultas.providers.esaj.portais.tjsp', ['url' => 'https://esaj.test']);
    Http::fake(['esaj.test/*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html')))]);

    $resposta = (new EsajProvider(capsolver: new CapSolverDoTesteTjms))
        ->consultar('esaj/tjsp/primeiro-grau', ['documento' => '60701190000104']);

    expect($resposta->status)->toBe('sucesso')->and($resposta->price)->toBe(0.0);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'captchaControleAcesso'));
});
