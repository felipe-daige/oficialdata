<?php

use App\Services\Captcha\CapSolver;
use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * `ProjudiTjgoProvider` pela consulta pública do TJGO — fixtures reais de página 1
 * (`tjgo_projudi_bb.html`, 2026-09-22), e uma fixture SINTÉTICA de página 2
 * (`tjgo_projudi_pagina2_sintetica.html`, mesma estrutura da real, número/Id_Processo trocados —
 * **não é resposta capturada ao vivo**. A paginação foi homologada posteriormente em
 * 23/09/2026; a fixture sintética testa o contrato, e o ledger mantém a prova operacional.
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

it('formata CNJ com dígitos puros e aceita a ficha direta da origem', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html'), 200);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['processo' => preg_replace('/\D/', '', $numero)]);
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe($numero)
        ->and($r->raw['data'][0]['paginas'])->toBe(1);
    Http::assertSent(fn (Request $req) => $req->method() === 'POST' && $req['ProcessoNumero'] === $numero);
});

it('recusa ficha direta de outro CNJ mesmo com HTTP 200', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push(tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html'), 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['processo' => '0000001-01.2026.8.09.0001']);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.03);
});

it('entrega a ficha única devolvida pela busca documental sem forçar situação arquivada', function (string $documento, string $situacao) {
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $html = preg_replace('/(<div>\s*Status\s*<\/div>\s*<span[^>]*>)Ativo/', '${1}'.$situacao, $html);
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push('[{"desc1":"Arquivado","desc2":"1"}]', 200)
        ->push($html, 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['documento' => $documento, 'status_processo' => 'arquivado']);

    expect($r->status)->toBe('sucesso')
        ->and($r->price)->toBe(0.03)
        ->and($r->raw['data'][0]['processos'])->toHaveCount(1)
        ->and($r->raw['data'][0]['processos'][0]['situacao'])->toBe($situacao)
        ->and($r->raw['data'][0]['processos'][0]['ultimas_movimentacoes'])->not->toBeEmpty()
        ->and($r->raw['data'][0]['pagina_atual'])->toBe(1)
        ->and($r->raw['data'][0]['paginas'])->toBe(1)
        ->and($r->raw['data'][0]['fichas_truncadas'])->toBe(0)
        ->and($r->raw['data'][0]['resultados_restritos'])->toBe(0)
        ->and($r->paginas)->toHaveCount(1);
    Http::assertSent(fn (Request $req) => $req->method() === 'POST'
        && $req['CpfCnpjParte'] === $documento && $req['ProcessoNumero'] === '');
    Http::assertSentCount(4);
})->with([
    ['11144477735', 'Ativo'],
    ['11144477735', 'Arquivado'],
    ['00000000000191', 'Ativo'],
    ['00000000000191', 'Arquivado'],
]);

it('recusa ficha documental restrita incompleta ou repetida em página inexistente', function (string $caso) {
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    if ($caso === 'sigilo') {
        $html = preg_replace('/(<div> Segredo de Justi&ccedil;a<\/div>\s*<span class="span2">).*?(<\/span>)/s', '${1}Sim$2', $html);
    } elseif ($caso === 'sem sigilo') {
        $html = str_replace('Segredo de Justi&ccedil;a', 'Campo removido', $html);
    } elseif ($caso === 'sem situacao') {
        $html = preg_replace('/(<div>\s*)Status(\s*<\/div>)/', '${1}Campo removido$2', $html);
    }
    Http::fakeSequence()->push('landing', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push($html, 200);

    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['documento' => '11144477735', 'pagina' => $caso === 'pagina 2' ? 2 : 1]);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.03)->and($r->raw)->toBe([]);
    Http::assertSentCount(3);
})->with(['sigilo', 'sem sigilo', 'sem situacao', 'pagina 2']);

it('OAB usa o ID de UF da origem sem misturar os campos da busca de parte', function () {
    Http::fakeSequence()
        ->push('<html>landing</html>', 200)
        ->push('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push("<script>var mensagemErro = 'Nenhum Processo foi localizado.';</script>", 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))
        ->consultar('projudi_tjgo/tjgo', ['oab' => '47081A/GO', 'nome_parte' => 'DADO AUXILIAR']);
    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn (Request $req) => $req->method() === 'POST'
        && $req['OabNumero'] === '47081' && $req['OabComplemento'] === 'A'
        && $req['OabUf'] === '1' && $req['SituacaoAdvogadoProcesso'] === '3'
        && ! isset($req['BuscaPublica']) && ! isset($req['NomeParte']));
});

it('não compra captcha para OAB sem UF', function () {
    Http::fake();
    $r = (new ProjudiTjgoProvider)->consultar('projudi_tjgo/tjgo', ['oab' => '47081']);
    expect($r->status)->not->toBe('sucesso');
    Http::assertNothingSent();
});

it('abre ficha de número curto mesmo sem enriquecimento opcional e entrega CNJ completo', function () {
    config(['consultas.providers.projudi_tjgo.abrir_fichas' => false,
        'consultas.providers.projudi_tjgo.fichas_paralelas' => 1,
        'consultas.providers.projudi_tjgo.pausa_ms' => 0]);
    $ficha = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($ficha)['processo'];
    $curto = explode('.', $numero)[0];
    $relacao = '<tbody id="tabListaProcesso"><tr class="TabelaLinha1"><td>'.$curto.'</td><button onclick="AlterarValue(\'Id_Processo\',\'123\')"></button></tr></tbody>';
    Http::fakeSequence()->push('landing', 200)
        ->push('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push($relacao, 200)->push('faixa', 200)->push($ficha, 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['oab' => 'GO47081A']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['processo'])->toBe($numero);
});

it('registra segredo de justiça sem abrir a ficha restrita nem declarar nada consta', function () {
    $relacao = '<tbody id="tabListaProcesso"><tr class="TabelaLinha1"><td>5987210-23</td><button onclick="AlterarValue(\'Id_Processo\',\'123\')"></button></tr><tr id="segredojus123"><td>Processo em segredo de justiça.</td></tr></tbody>';
    Http::fakeSequence()->push('landing', 200)
        ->push('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)->push($relacao, 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['oab' => 'GO47081A']);
    $f = new \App\Services\Consultas\Fontes\Advocacia\TjgoProjudiProcessosFonte;
    $bloco = $f->normalizar($r->raw)['tjgo_projudi_processos'];
    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['resultados_restritos'])->toBe(1)
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['status'])->toBe('Indeterminado');
    Http::assertSentCount(3);
});

it('CPF mantém zeros à esquerda e usa o campo documental da origem', function () {
    Http::fakeSequence()->push('landing', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push("<script>var mensagemErro = 'Nenhum Processo foi localizado.';</script>", 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['documento' => '012.345.678-90']);
    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn (Request $req) => $req->method() === 'POST' && $req['CpfCnpjParte'] === '01234567890');
});

it('recusa OAB sem complemento cadastrado e documento incompleto antes de comprar captcha', function () {
    Http::fake();
    foreach ([['oab' => 'GO47081'], ['documento' => '123'], ['processo' => 'texto']] as $params) {
        expect((new ProjudiTjgoProvider)->consultar('projudi_tjgo/tjgo', $params)->status)->not->toBe('sucesso');
    }
    Http::assertNothingSent();
});

it('deduplica o mesmo CNJ quando a origem repete linhas na página', function () {
    $html = tjgoFixtureHtml('tjgo_projudi_bb.html');
    preg_match('/<tr class="TabelaLinha.*?<\/tr>/s', $html, $linha);
    $html = str_replace('</tbody>', $linha[0].'</tbody>', $html);
    Http::fakeSequence()->push('landing', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)->push($html, 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'])->toHaveCount(15)
        ->and($r->raw['data'][0]['registros_duplicados'])->toBe(1);
});

it('confere o dígito verificador de uma posição contra o CNJ da ficha', function () {
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    $html = str_replace($numero, '5286076-07.2022.8.09.0051', $html);
    Http::fakeSequence()->push('landing', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)->push($html, 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['processo' => '5286076-7']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['processos'][0]['processo'])->toBe('5286076-07.2022.8.09.0051');
});

it('consulta ficha pública por CNJ sem comprar captcha e guarda evidência estruturada', function () {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true]);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $parser = new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser;
    $numero = $parser->ficha($html)['processo'];
    Http::fakeSequence()->push($html, 200);
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverTurnstile');
    $r = (new ProjudiTjgoProvider(capsolver: $solver))->consultar('projudi_tjgo/tjgo', ['processo' => preg_replace('/\D/', '', $numero), 'somente_gratuito' => true]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0)
        ->and($r->raw['data'][0]['consulta_numero_direta'])->toBeTrue()
        ->and($r->raw['data'][0]['processos'][0]['segredo_justica'])->toBe('Não')
        ->and($r->paginas[0]['html'])->toContain('span_proc_numero');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $req) => $req->method() === 'GET' && $req['ProcessoNumero'] === $numero && $req['PaginaAtual'] === '2');
});

it('não confirma resposta inconclusiva no modo gratuito e não inicia fluxo pago', function (string $caso) {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true]);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    if ($caso === 'outro numero') {
        $html = str_replace($numero, '0000001-01.2026.8.09.0001', $html);
    } elseif ($caso === 'sigilo') {
        $html = preg_replace('/(<div> Segredo de Justi&ccedil;a<\/div>\s*<span class="span2">).*?(<\/span>)/s', '$1Sim$2', $html);
    } elseif ($caso === 'sem declaracao de sigilo') {
        $html = str_replace('Segredo de Justi&ccedil;a', 'Campo removido', $html);
    } elseif ($caso === 'formulario') {
        $html = '<form>captcha</form>';
    }
    Http::fakeSequence()->push($html, $caso === 'http 403' ? 403 : 200);
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverTurnstile');
    $r = (new ProjudiTjgoProvider(capsolver: $solver))->consultar('projudi_tjgo/tjgo', ['processo' => $numero, 'somente_gratuito' => true]);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0)->and($r->raw)->toBe([]);
    Http::assertSentCount(1);
})->with(['outro numero', 'sigilo', 'sem declaracao de sigilo', 'formulario', 'http 403']);

it('respeita bloqueio do egresso gratuito sem tentar rede ou solver', function () {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true, 'egresso.sobrepor' => 'tjgo_ficha_publica_numero=bloqueado']);
    Http::fake();
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverTurnstile');
    $r = (new ProjudiTjgoProvider(capsolver: $solver))->consultar('projudi_tjgo/tjgo', ['processo' => '5119738-92.2012.8.09.0051', 'somente_gratuito' => true]);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('mantém o fluxo contratado quando a ficha gratuita é inconclusiva', function () {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true]);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    Http::fakeSequence()
        ->push('<form>captcha</form>', 200)
        ->push('<html>landing</html>', 200)
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200)
        ->push($html, 200);
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['processo' => $numero]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.03)
        ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe($numero);
    Http::assertSentCount(4);
});

it('confirma linha pública curta pela ficha direta sem entrar na sessão que devolve formulário', function () {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true]);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    $curto = explode('.', $numero)[0];
    Http::fakeSequence()->push($html, 200);
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverTurnstile');
    $provider = new ProjudiTjgoProvider(capsolver: $solver);
    $metodo = new ReflectionMethod($provider, 'comFichas');
    [$processos, $truncadas] = $metodo->invoke($provider, [['processo' => $curto, 'id_processo' => '123', 'polo_ativo' => 'PÚBLICO']], 'https://proxy.test', 'https://projudi.tjgo.jus.br', 'token', new \GuzzleHttp\Cookie\CookieJar);
    expect($processos[0]['processo'])->toBe($numero)->and($processos[0]['polo_ativo'])->toBe('PÚBLICO')
        ->and($processos[0]['segredo_justica'])->toBe('Não')->and($processos[0])->not->toHaveKey('leitura_rasa')
        ->and($truncadas)->toBe(0);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $req) => $req->method() === 'GET' && $req['ProcessoNumero'] === $curto);
});

it('preserva a tentativa de responsáveis e recupera por GET a ficha que a sessão não confirma', function () {
    config(['consultas.providers.projudi_tjgo.numero_direto' => true,
        'consultas.providers.projudi_tjgo.abrir_responsaveis' => true,
        'consultas.providers.projudi_tjgo.fichas_paralelas' => 1,
        'consultas.providers.projudi_tjgo.pausa_ms' => 0]);
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    $curto = explode('.', $numero)[0];
    Http::fake(fn (Request $r) => Http::response($r->method() === 'GET' && ($r->data()['ProcessoNumero'] ?? null) === $curto ? $html : '<form>Busca</form>', 200));
    $provider = new ProjudiTjgoProvider(capsolver: Mockery::mock(CapSolver::class));
    [$processos] = (new ReflectionMethod($provider, 'comFichas'))->invoke($provider, [['processo' => $curto, 'id_processo' => '123']], 'https://proxy.test', 'https://projudi.tjgo.jus.br', 'token', new \GuzzleHttp\Cookie\CookieJar);
    expect($processos[0]['processo'])->toBe($numero)->and($processos[0])->not->toHaveKey('leitura_rasa');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['Id_Processo'] === '123');
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && ($r->data()['ProcessoNumero'] ?? null) === $curto);
});

it('carteira OAB confirma fichas nas duas páginas sem responsáveis e preserva o padrão avulso', function () {
    config(['cache.default' => 'array',
        'consultas.providers.projudi_tjgo.numero_direto' => true,
        'consultas.providers.projudi_tjgo.abrir_responsaveis' => true,
        'consultas.providers.projudi_tjgo.fichas_paralelas' => 1,
        'consultas.providers.projudi_tjgo.pausa_ms' => 0]);
    \Illuminate\Support\Facades\Cache::purge();
    $html = tjgoFixtureHtml('tjgo_projudi_ficha_1grau.html');
    $numero = (new \App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser)->ficha($html)['processo'];
    $curto = explode('.', $numero)[0];
    $relacao = '<tbody id="tabListaProcesso"><tr class="TabelaLinha1"><td>'.$curto.'</td><button onclick="AlterarValue(\'Id_Processo\',\'123\')"></button></tr></tbody><a onclick="buscaPublica(1)">2</a>';
    Http::fake(function (Request $r) use ($html, $relacao) {
        if ($r->method() === 'GET' && ($r['ProcessoNumero'] ?? '') !== '') {
            return Http::response($html, 200);
        }
        if ($r->method() === 'POST' || ($r['Paginacao'] ?? '') === 'true') {
            return Http::response($relacao, 200);
        }

        return Http::response('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>', 200);
    });
    $provider = new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso());
    foreach ([1, 2] as $pagina) {
        $r = $provider->consultar('projudi_tjgo/tjgo', ['oab' => 'GO47081A', 'pagina' => $pagina, 'carteira_oab' => true]);
        expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['pagina_atual'])->toBe($pagina)
            ->and($r->raw['data'][0]['processos'][0]['processo'])->toBe($numero);
    }
    Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && isset($r['Id_Processo']));
    expect(config('consultas.providers.projudi_tjgo.abrir_responsaveis'))->toBeTrue();
    // Outra chamada no MESMO provider mantém as tentativas de ficha/responsáveis do avulso.
    (new ReflectionMethod($provider, 'comFichas'))->invoke($provider, [['processo' => $curto, 'id_processo' => '123']], 'https://proxy.test', 'https://projudi.tjgo.jus.br', 'token', new \GuzzleHttp\Cookie\CookieJar);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && ($r['Id_Processo'] ?? '') === '123');
});

it('consulta arquivados OAB com o código oficial e isola a paginação da busca sem filtro', function () {
    config(['cache.default' => 'array']);
    \Illuminate\Support\Facades\Cache::purge();
    $relacao = tjgoFixtureHtml('tjgo_projudi_bb.html');
    Http::fake(function (Request $r) use ($relacao) {
        if (str_contains($r->url(), '/ProcessoStatus?')) {
            return Http::response([['id' => '2', 'desc1' => 'Arquivado', 'desc2' => '1'],
                ['id' => '4', 'desc1' => 'Arquivado Provisoriamente', 'desc2' => '3']]);
        }
        if ($r->method() === 'POST' || ($r['Paginacao'] ?? '') === 'true') {
            return Http::response($relacao);
        }

        return Http::response('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>');
    });
    $provider = new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso(2));
    $base = ['oab' => 'GO47081A', 'carteira_oab' => true];
    expect($provider->consultar('projudi_tjgo/tjgo', $base)->status)->toBe('sucesso');
    expect($provider->consultar('projudi_tjgo/tjgo', $base + ['status_processo' => 'arquivado'])->status)->toBe('sucesso');
    $r = $provider->consultar('projudi_tjgo/tjgo', $base + ['status_processo' => 'arquivado', 'pagina' => 2]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['ProcessoStatus'] === 'Arquivado'
        && $r['ProcessoStatusCodigo'] === '1' && $r['SituacaoAdvogadoProcesso'] === '3');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['ProcessoStatus'] === ''
        && $r['ProcessoStatusCodigo'] === '');
    expect(\Illuminate\Support\Facades\Cache::get('tjgo_projudi:sessao:'.sha1(json_encode([null, null, '', 'GO47081A']))))->toBeArray()
        ->and(\Illuminate\Support\Facades\Cache::get('tjgo_projudi:sessao:'.sha1(json_encode([null, null, '', 'GO47081A'])).':arquivado'))->toBeArray();
});

it('não compra captcha sem um código de arquivado confirmado na origem', function ($status) {
    Http::fakeSequence()->push('landing')->push('<select id="OabUf"><option value="1">GO</option></select><script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>')->push($status);
    $solver = Mockery::mock(CapSolver::class);
    $solver->shouldNotReceive('resolverTurnstile');
    $r = (new ProjudiTjgoProvider(capsolver: $solver))->consultar('projudi_tjgo/tjgo', ['oab' => 'GO47081A', 'status_processo' => 'arquivado']);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
})->with([
    'sessão inválida' => ['<html>sessão expirada</html>'],
    'apenas provisório' => [[['id' => '4', 'desc1' => 'Arquivado Provisoriamente', 'desc2' => '3']]],
    'código não numérico' => [[['id' => '2', 'desc1' => 'Arquivado', 'desc2' => 'x']]],
    'ambíguo' => [[['id' => '2', 'desc1' => 'Arquivado', 'desc2' => '1'], ['id' => '9', 'desc1' => 'Arquivado', 'desc2' => '8']]],
]);

it('rejeita filtro de arquivados para critérios não homologados sem chamar a rede', function ($params) {
    Http::fake();
    $r = (new ProjudiTjgoProvider(capsolver: Mockery::mock(CapSolver::class)))->consultar('projudi_tjgo/tjgo', $params);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
})->with([
    [['nome_parte' => 'Controle sintético', 'status_processo' => 'arquivado']],
    [['oab' => 'GO47081A', 'status_processo' => 'ativo']],
]);

it('leva o filtro oficial também à pública processual por documento sem descartá-lo', function () {
    Http::fakeSequence()->push('landing')
        ->push('<script>sitekey: "0x4AAAAAABeYdOewv6AT0dzB"</script>')
        ->push([['id' => '2', 'desc1' => 'Arquivado', 'desc2' => '1']])
        ->push(tjgoFixtureHtml('tjgo_projudi_bb.html'));
    $r = (new ProjudiTjgoProvider(capsolver: tjgoTurnstileFalso()))->consultar('projudi_tjgo/tjgo', ['documento' => '00000000000191', 'status_processo' => 'arquivado']);
    expect($r->status)->toBe('sucesso');
    Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r['CpfCnpjParte'] === '00000000000191'
        && $r['TipoConsultaProcesso'] === '24' && $r['ProcessoStatusCodigo'] === '1');
});
