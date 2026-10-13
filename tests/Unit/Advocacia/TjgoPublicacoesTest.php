<?php

use App\Services\Consultas\Tjgo\PublicacoesTjgoParser;
use App\Services\Consultas\Tjgo\PublicacoesTjgoTransporte;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function tjgoPublicacaoFixture(int $pagina = 1): string
{
    return file_get_contents(base_path('tests/Fixtures/TjgoPublicacoes/pagina'.$pagina.'.html'));
}

it('lê metadados reais e diferencia texto da relação de original', function () {
    $r = (new PublicacoesTjgoParser)->parse(tjgoPublicacaoFixture(), '7085858-12.2011.8.09.0051', 1);
    expect($r['status'])->toBe('confirmado')->and($r['publicacoes'])->toHaveCount(2)
        ->and($r['publicacoes'][0]['id_arquivo'])->toBe('558916425')
        ->and($r['publicacoes'][0]['unidade'])->toBe('3ª Câmara Cível')
        ->and($r['publicacoes'][0]['tipo'])->toBe('Decisão Monocrática')
        ->and($r['originais_obtidos'])->toBeFalse()->and($r['paginas'])->toBe(2)
        ->and($r['tem_mais_paginas'])->toBeTrue();
});

it('preserva quebras da origem para não juntar cabeçalhos e parágrafos do ato', function () {
    $html = str_replace('Texto público da relação, sanitizado na fixture.',
        'Tribunal<br>Decisão<br><strong>Texto</strong> público.', tjgoPublicacaoFixture(2));
    $r = (new PublicacoesTjgoParser)->parse($html, '7085858-12.2011.8.09.0051', 2);
    expect($r['status'])->toBe('confirmado')
        ->and($r['publicacoes'][0]['texto_relacao'])->toBe("Tribunal\nDecisão\nTexto público.");
});

it('confirma a última página da origem sem repetir a primeira', function () {
    $r = (new PublicacoesTjgoParser)->parse(tjgoPublicacaoFixture(2), '7085858-12.2011.8.09.0051', 2);
    expect($r['status'])->toBe('confirmado')->and($r['publicacoes'])->toHaveCount(1)
        ->and($r['publicacoes'][0]['id_arquivo'])->toBe('162012208')
        ->and($r['pagina_atual'])->toBe(2)->and($r['tem_mais_paginas'])->toBeFalse();
});

it('preserva acentos quando o HTML convertido ainda declara Latin-1', function () {
    $html = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=iso-8859-1"></head><body>'.tjgoPublicacaoFixture().'</body></html>';
    $r = (new PublicacoesTjgoParser)->parse($html, '7085858-12.2011.8.09.0051', 1);
    expect($r['status'])->toBe('confirmado')->and($r['publicacoes'][0]['tipo'])->toBe('Decisão Monocrática')
        ->and($r['publicacoes'][0]['unidade'])->toBe('3ª Câmara Cível');
});

it('não confirma acervo parcial, formulário vazio ou identidade/página divergente', function (string $defeito) {
    $html = tjgoPublicacaoFixture();
    $html = match ($defeito) {
        'vazio' => '<form id="Formulario" action="ConsultaPublicacao"></form>',
        'cnj da ficha' => str_replace('7085858-12.2011.8.09.0051<span', '5255279-33.2021.8.09.0035<span', $html),
        'criterio' => str_replace('value="7085858-12.2011.8.09.0051"', 'value="5255279-33.2021.8.09.0035"', $html),
        'pagina' => str_replace('name="PosicaoPaginaAtual" value="0"', 'name="PosicaoPaginaAtual" value="1"', $html),
        'duplicado' => str_replace('543288327', '558916425', $html),
        'sem id' => str_replace('558916425', 'invalido', $html),
        'sem texto' => str_replace('Texto público da relação, sanitizado na fixture.', '', $html),
        'captcha' => $html."<script>var mensagemErro = 'Captcha inválida';</script>",
    };
    $r = (new PublicacoesTjgoParser)->parse($html, '7085858-12.2011.8.09.0051', 1);
    expect($r['status'])->toBe('inconclusivo')->and($r['publicacoes'])->toBe([])
        ->and($r)->not->toHaveKey('nada_consta');
})->with(['vazio', 'cnj da ficha', 'criterio', 'pagina', 'duplicado', 'sem id', 'sem texto', 'captcha']);

it('coleta a página pedida por GET direto sem captcha nem fallback pago', function () {
    config(['egresso.sobrepor' => '', 'consultas.providers.projudi_tjgo.url' => 'https://projudi.tjgo.jus.br']);
    Http::fakeSequence()->push(mb_convert_encoding(tjgoPublicacaoFixture(2), 'ISO-8859-1', 'UTF-8'), 200);
    $r = (new PublicacoesTjgoTransporte)->consultar('70858581220118090051', 2);
    expect($r['status'])->toBe('confirmado')->and($r['custo_provedor'])->toBe(0.0)
        ->and($r['evidencia']['metodo'])->toBe('GET')->and($r['publicacoes'])->toHaveCount(1);
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r['PosicaoPaginaAtual'] === '1'
        && $r['ProcessoNumero'] === '7085858-12.2011.8.09.0051');
});

it('recusa egresso bloqueado ou pago sem chegar à rede', function (string $egresso) {
    config(['egresso.sobrepor' => 'tjgo_publicacoes_cnj='.$egresso,
        'rpa.proxy_residencial.ativo' => true, 'rpa.proxy_residencial.host' => 'proxy.test',
        'rpa.proxy_residencial.porta' => 12321]);
    Http::fake();
    expect((new PublicacoesTjgoTransporte)->consultar('70858581220118090051')['status'])->toBe('inconclusivo');
    Http::assertNothingSent();
})->with(['bloqueado', 'residencial']);

it('valida entrada e não transforma recusa da origem em ausência', function () {
    config(['egresso.sobrepor' => '', 'consultas.providers.projudi_tjgo.url' => 'https://projudi.tjgo.jus.br']);
    Http::fakeSequence()->push('WAF', 403);
    expect(fn () => (new PublicacoesTjgoTransporte)->consultar('70858581220118090051', 0))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new PublicacoesTjgoTransporte)->consultar('10007440420268260022'))->toThrow(InvalidArgumentException::class);
    $r = (new PublicacoesTjgoTransporte)->consultar('70858581220118090051');
    expect($r['status'])->toBe('inconclusivo')->and($r['evidencia']['http'])->toBe(403)
        ->and($r['publicacoes'])->toBe([])->and($r)->not->toHaveKey('nada_consta');
    Http::assertSentCount(1);
});
