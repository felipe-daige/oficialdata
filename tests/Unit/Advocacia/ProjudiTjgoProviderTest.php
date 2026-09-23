<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * `ProjudiTjgoProvider` pela consulta pública do TJGO — fixtures reais de página 1
 * (`tjgo_projudi_bb.html`, 2026-09-22), e uma fixture SINTÉTICA de página 2
 * (`tjgo_projudi_pagina2_sintetica.html`, mesma estrutura da real, número/Id_Processo trocados —
 * **não é resposta capturada ao vivo**: o TJGO estava fora do ar no dia em que a expansão de
 * página foi implementada, então o reuso de token na página 2+ nunca foi confirmado contra a
 * origem de verdade. Ver docblock de `ProjudiTjgoProvider::executar()`.
 */
beforeEach(function () {
    config()->set('consultas.providers.projudi_tjgo', [
        'habilitado' => true,
        'url' => 'https://projudi.tjgo.jus.br',
        'timeout' => 60,
        'user_agent' => 'teste',
        'custo_captcha' => 0.03,
        'sitekey' => '0x4AAAAAABeYdOewv6AT0dzB',
    ]);
    config()->set('rpa.proxy_residencial', [
        'ativo' => true, 'host' => 'geo.iproyal.com', 'porta' => 12321,
        'usuario' => 'usuario', 'senha' => 'segredo', 'tipo' => 'http',
        'pais' => 'country-br', 'sessao_ttl' => 'lifetime-30m',
    ]);
});

function tjgoFixtureHtml(string $nome): string
{
    return file_get_contents(base_path("tests/Fixtures/Consultas/{$nome}"));
}

function tjgoTurnstileFalso(int $vezes = 1): CapSolver
{
    $m = Mockery::mock(CapSolver::class);
    $m->shouldReceive('resolverTurnstile')
        ->times($vezes)
        ->with('0x4AAAAAABeYdOewv6AT0dzB', Mockery::type('string'), Mockery::type('array'))
        ->andReturn('token-turnstile');

    return $m;
}

it('busca a página 1 e agora declara pagina_atual/paginas para o ExpansaoPaginasService', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    expect($r->status)->toBe('sucesso')
        ->and($r->billable)->toBeFalse()
        ->and($r->price)->toBe(0.03);

    $dados = $r->raw['data'][0];
    expect($dados['pagina_atual'])->toBe(1)
        ->and($dados['paginas'])->toBe(1945)
        ->and($dados['processos'])->toHaveCount(15);
});

it('página 2 refaz login+captcha e reusa o MESMO token num GET, sem comprar 2 Turnstiles', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_pagina2_sintetica.html'), 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 2]);

    expect($r->status)->toBe('sucesso');

    $dados = $r->raw['data'][0];
    expect($dados['pagina_atual'])->toBe(2)
        ->and($dados['paginas'])->toBe(1945)
        ->and($dados['processos'])->toHaveCount(1)
        ->and($dados['processos'][0]['processo'])->toBe('5119739-77.2012.8.09.0051');

    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'PosicaoPaginaAtual=1')
        && str_contains($req->url(), 'g-recaptcha-response=token-turnstile')
        && $req->method() === 'GET');
});

it('página além da 1: resposta inesperada da origem vira retry, não quebra', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200)
        ->push('<html>nem tabela nem nada consta</html>', 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 2]);

    expect($r->status)->toBe('retry')
        ->and($r->mensagem)->toContain('página 2');
});

/**
 * Origem falsa que responde pelo CONTEÚDO do pedido, não pela ordem: as fichas saem em faixas
 * paralelas, e a ordem de chegada deixa de ser determinística.
 *
 * `$fichas`: Id_Processo → HTML da ficha (o hash do form vira o próprio id, para o "Responsáveis"
 * saber de quem é). `$responsaveis`: Id_Processo → lista de respostas, consumida uma por pedido
 * (`null` = página sem tabela). Cada página de "Responsáveis" leva o link com o Id_Processo, como a
 * real.
 */
function tjgoOrigemFalsa(array $fichas, array $responsaveis = []): void
{
    Http::fake(function (Request $req) use (&$fichas, &$responsaveis) {
        $dados = $req->data();

        if ($req->method() === 'GET' && str_contains($req->url(), 'PosicaoPaginaAtual=')) {
            return Http::response(tjgoFixtureHtml('tjgo_projudi_pagina2_sintetica.html'));
        }
        if ($req->method() === 'GET' && str_contains($req->url(), 'TipoConsultaProcesso=24')) {
            return Http::response('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>');
        }
        if ($req->method() === 'GET') {
            return Http::response('<html>landing</html>');
        }
        if (isset($dados['CpfCnpjParte'])) {
            return Http::response(tjgoFixtureHtml('tjgo_projudi_bb.html'));
        }
        if (($dados['PaginaAtual'] ?? null) === '-1') {
            $id = (string) $dados['Id_Processo'];
            // Lista = uma resposta por pedido (`null` = falha); string = sempre a mesma.
            if (is_array($fichas[$id] ?? null)) {
                $html = array_shift($fichas[$id]) ?? '<html>erro</html>';
            } else {
                $html = $fichas[$id] ?? '<html>erro</html>';
            }

            return Http::response(str_replace(
                'name="CodigoHashEOutros" type="hidden" value="0"',
                'name="CodigoHashEOutros" type="hidden" value="'.$id.'"',
                $html,
            ));
        }
        if (($dados['PaginaAtual'] ?? null) === '-4') {
            $id = (string) $dados['CodigoHashEOutros'];
            $fila = $responsaveis[$id] ?? [];
            $proxima = array_shift($fila);
            $responsaveis[$id] = $fila;

            if ($proxima === null) {
                return Http::response('<html>instável</html>');
            }
            [$idDaPagina, $fixture] = is_array($proxima) ? $proxima : [$id, $proxima];

            return Http::response(
                '<span><a href="BuscaProcesso?PaginaAtual=-1&Id_Processo='.$idDaPagina.'&PassoBusca=2">x</a></span>'
                .tjgoFixtureHtml($fixture),
            );
        }

        return Http::response('<html>?</html>', 404);
    });
}

function tjgoFichasLigadas(int $max = 3): void
{
    config()->set('consultas.providers.projudi_tjgo.abrir_fichas', true);
    config()->set('consultas.providers.projudi_tjgo.abrir_responsaveis', true);
    config()->set('consultas.providers.projudi_tjgo.max_fichas', $max);
    config()->set('consultas.providers.projudi_tjgo.pausa_ms', 0);
    config()->set('consultas.providers.projudi_tjgo.fichas_paralelas', 5);
}

// Linhas da BB: 0 = 5119738 (ficha `1grau`), 2 = 5389361 (ficha `julgado_2grau`).
const TJGO_ID_0 = '109187675432015873962630313';
const TJGO_ID_1 = '109687635432015873962549008';
const TJGO_ID_2 = '109387645432015873962874686';

it('abre fichas e magistrado em FAIXAS paralelas, sem captcha novo, e marca o grau por processo', function () {
    tjgoFichasLigadas(3);
    tjgoOrigemFalsa(
        [TJGO_ID_0 => tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html'), TJGO_ID_2 => tjgoFixtureHtml('tjgo_projudi_ficha_julgado_2grau.html')],
        [TJGO_ID_0 => ['tjgo_projudi_responsaveis_1grau.html'], TJGO_ID_2 => [null, null]],
    );

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    expect($r->status)->toBe('sucesso');

    $dados = $r->raw['data'][0];
    [$primeiro, $segundo, $terceiro] = $dados['processos'];

    expect($primeiro['grau'])->toBe(1)
        ->and($primeiro['classe'])->toBe('Execução Fiscal')
        ->and($primeiro['juiz'])->toBe('Vinícius Caldas da Gama e Abreu')
        // A linha da relação continua valendo: polo e distribuição não são trocados pela ficha.
        ->and($primeiro['polo_ativo'])->toBe('MUNICIPIO DE GOIANIA')
        ->and($primeiro)->not->toHaveKey('leitura_rasa')
        // Ficha que não abre não derruba a consulta: a linha só sai rasa.
        ->and($segundo['leitura_rasa'])->toBeTrue()
        ->and($segundo)->not->toHaveKey('grau')
        // "Responsáveis" que não abre (2×) não derruba a ficha: ela fica, só sem magistrado.
        ->and($terceiro['julgado_segundo_grau'])->toBeTrue()
        ->and($terceiro)->not->toHaveKey('juiz')
        ->and($dados['processos'][3]['leitura_rasa'])->toBeTrue()
        ->and($dados['fichas_truncadas'])->toBe(12);

    Http::assertSent(fn (Request $req) => ($req->data()['Id_Processo'] ?? null) === TJGO_ID_0
        && ($req->data()['PaginaAtual'] ?? null) === '-1'
        && ($req->data()['g-recaptcha-response'] ?? null) === 'token-turnstile');
});

it('"Responsáveis" de OUTRO processo é recusado — a página mostra o último aberto NA SESSÃO', function () {
    // 🔴 Medido em 2026-09-23: pedido em paralelo numa sessão só, 15/15 voltaram com o processo
    // errado. Por isso cada faixa tem sessão própria — e a resposta é conferida pelo Id_Processo.
    tjgoFichasLigadas(1);
    tjgoOrigemFalsa(
        [TJGO_ID_0 => tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html')],
        [TJGO_ID_0 => [[TJGO_ID_2, 'tjgo_projudi_responsaveis_upj.html'], [TJGO_ID_2, 'tjgo_projudi_responsaveis_upj.html']]],
    );

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    expect($r->raw['data'][0]['processos'][0])->not->toHaveKey('juiz');
});

it('"Responsáveis" que volta sem a tabela é pedido de novo UMA vez', function () {
    tjgoFichasLigadas(1);
    tjgoOrigemFalsa(
        [TJGO_ID_0 => tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html')],
        [TJGO_ID_0 => [null, 'tjgo_projudi_responsaveis_upj.html']],
    );

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    expect($r->raw['data'][0]['processos'][0]['juiz'])->toBe('Mariuccia Benicio Soares Miguel');
});

it('ficha de OUTRO processo nunca é colada na linha', function () {
    tjgoFichasLigadas(1);
    tjgoOrigemFalsa([TJGO_ID_0 => tjgoFixtureHtml('tjgo_projudi_ficha_julgado_2grau.html')]);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    $primeiro = $r->raw['data'][0]['processos'][0];

    expect($primeiro['processo'])->toBe('5119738-92.2012.8.09.0051')
        ->and($primeiro['leitura_rasa'])->toBeTrue()
        ->and($primeiro)->not->toHaveKey('classe');
});

it('sem abrir_fichas, a relação sai como antes, sem request de ficha', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    expect($r->status)->toBe('sucesso');
    Http::assertSentCount(3);
});

it('ficha que falha é pedida de novo UMA vez — medido: 2 de 15 falharam na 1ª rodada paralela', function () {
    tjgoFichasLigadas(1);
    tjgoOrigemFalsa(
        [TJGO_ID_0 => [null, tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html')]],
        [TJGO_ID_0 => ['tjgo_projudi_responsaveis_1grau.html']],
    );

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    $primeiro = $r->raw['data'][0]['processos'][0];

    expect($primeiro['grau'])->toBe(1)
        ->and($primeiro['juiz'])->toBe('Vinícius Caldas da Gama e Abreu')
        ->and($primeiro)->not->toHaveKey('leitura_rasa');
});

it('página seguinte REAPROVEITA a sessão da busca: sem página inicial, sem captcha, sem custo de captcha', function () {
    // Medido em 2026-09-23 (Estado de Goiás): com a MESMA sessão e o MESMO token, páginas 2–6 vieram
    // com 15 processos novos cada, ~8 s por página, e continuaram vindo depois de 60 s parado. Refazer
    // página inicial + formulário + captcha + busca custava ~19 s e um Turnstile por página.
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_pagina2_sintetica.html'), 200);

    $provider = new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1));
    $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);
    $r = $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 2]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['pagina_atual'])->toBe(2)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe('5119739-77.2012.8.09.0051');

    // 3 da busca + 1 da página 2 — nenhuma página inicial nem formulário repetidos.
    Http::assertSentCount(4);
});

it('sessão guardada que não serve mais cai no fluxo completo, com captcha novo', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200)
        // Página 2 pela sessão guardada: a origem já a esqueceu.
        ->push('<html>sessão expirada</html>', 200)
        // Fluxo completo de novo.
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'), 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_pagina2_sintetica.html'), 200);

    $provider = new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 2));
    $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);
    $r = $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 2]);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.03)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe('5119739-77.2012.8.09.0051');
});

it('página seguinte reaproveita também as FAIXAS já validadas — faixa nova não abre ficha com token vencido', function () {
    // Medido em 2026-09-23: 6 min depois da compra do token, faixa NOVA volta o formulário de busca
    // em vez da ficha; faixa já validada e a sessão principal continuam abrindo.
    tjgoFichasLigadas(2);
    tjgoOrigemFalsa(
        [TJGO_ID_0 => tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html'), TJGO_ID_1 => '<html>erro</html>'],
        [TJGO_ID_0 => ['tjgo_projudi_responsaveis_1grau.html']],
    );

    $provider = new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1));
    $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);
    $landings = fn () => collect(Http::recorded())->filter(fn ($par) => $par[0]->method() === 'GET' && rtrim($par[0]->url(), '/') === 'https://projudi.tjgo.jus.br')->count();
    $antes = $landings();

    $provider->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'pagina' => 2]);

    // Nenhuma página inicial na página 2: nem da sessão principal, nem de faixa nova.
    expect($landings())->toBe($antes);
});

it('ficha que as faixas não abrem é aberta na sessão PRINCIPAL, ficha → "Responsáveis" em sequência', function () {
    tjgoFichasLigadas(1);
    tjgoOrigemFalsa(
        // 2 tentativas nas faixas falham; a 3ª (sessão principal) abre.
        [TJGO_ID_0 => [null, null, tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html')]],
        [TJGO_ID_0 => ['tjgo_projudi_responsaveis_1grau.html']],
    );

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(vezes: 1)))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);

    $primeiro = $r->raw['data'][0]['processos'][0];

    expect($primeiro['grau'])->toBe(1)
        ->and($primeiro['juiz'])->toBe('Vinícius Caldas da Gama e Abreu')
        ->and($primeiro)->not->toHaveKey('leitura_rasa');
});
