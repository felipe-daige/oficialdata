<?php

use App\Services\Consultas\Providers\ProjudiTjgoProvider;
use App\Services\Consultas\Tjgo\ResponsaveisPublicosTjgo;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // A saída residencial é do `.env` de produção; no CI ela não existe e a fonte recusa sair
    // direto. O host é sintético e o HTTP é falso: nada sai daqui.
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'proxy-sintetico.example', 'porta' => 8080, 'usuario' => '', 'senha' => '']);
    config(['egresso.sobrepor' => '', 'consultas.providers.projudi_tjgo.url' => 'https://projudi.tjgo.jus.br']);
    Http::preventStrayRequests();
});

function tjgoXmlFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/TjgoServicosPublicos/'.$nome.'.xml'));
}

it('confirma CNJ público na operação 74 e lê magistrado da operação 77 gratuitamente', function () {
    Http::fakeSequence()->push(tjgoXmlFixture('dados-arquivado'))->push(tjgoXmlFixture('responsaveis-1g'));
    $r = app(ResponsaveisPublicosTjgo::class)->consultar('5255279-33.2021.8.09.0035');
    expect($r['magistrados'])->toBe(['juiz' => 'Nome público sanitizado'])->and($r['paginas'])->toHaveCount(2);
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['PaginaAtual'] === '2' && $r['a'] === '5255279-33.2021');
    Http::assertSent(fn ($r) => $r['PaginaAtual'] === '6' && $r['a'] === '5793577' && $r['b'] === '275613645554803633561107472732884966018');
    expect($r['paginas'][0]['html'])->toContain('&lt;resposta')->not->toContain('<resposta');
});

it('preserva relator e não transforma juiz leigo em juiz do processo', function ($relator) {
    $responsaveis = $relator ? tjgoXmlFixture('responsaveis-2g')
        : str_replace('<cargo>Desembargador - Relator</cargo>', '<cargo>Juiz Leigo</cargo>', tjgoXmlFixture('responsaveis-2g'));
    Http::fakeSequence()->push(tjgoXmlFixture('dados-arquivado'))->push($responsaveis);
    expect(app(ResponsaveisPublicosTjgo::class)->consultar('5255279-33.2021.8.09.0035')['magistrados'])
        ->toBe($relator ? ['relator' => 'Nome público sanitizado'] : []);
})->with([true, false]);

it('não consulta responsáveis de identidade, sigilo ou envelope inconclusivo', function ($mutacao) {
    $xml = tjgoXmlFixture('dados-arquivado');
    $xml = match ($mutacao) {
        'cnj' => str_replace('5255279-33.2021.8.09.0035', '5255279-33.2021.8.09.0001', $xml),
        'sigilo' => str_replace('<segredoJustica>Não</segredoJustica>', '<segredoJustica>Sim</segredoJustica>', $xml),
        'operacao' => str_replace('operacao="74"', 'operacao="75"', $xml),
        'versao' => str_replace('versao="1"', 'versao="2"', $xml),
        'hash' => str_replace('275613645554803633561107472732884966018', '', $xml),
        'dtd' => '<!DOCTYPE resposta [<!ENTITY x "externo">]>'.$xml,
        'formulario' => '<html>Formulario</html>',
    };
    Http::fakeSequence()->push($xml);
    expect(app(ResponsaveisPublicosTjgo::class)->consultar('5255279-33.2021.8.09.0035')['magistrados'])->toBe([]);
    Http::assertSentCount(1);
})->with(['cnj', 'sigilo', 'operacao', 'versao', 'hash', 'dtd', 'formulario']);

it('recusa saída bloqueada ou paga antes de qualquer requisição', function ($saida) {
    config(['egresso.sobrepor' => 'tjgo_servicos_publicos='.$saida]);
    expect(app(ResponsaveisPublicosTjgo::class)->consultar('5255279-33.2021.8.09.0035')['magistrados'])->toBe([]);
    Http::assertNothingSent();
})->with(['bloqueado', 'residencial']);

it('não inventa magistrado com formulário ou operação errada na segunda resposta', function () {
    Http::fakeSequence()->push(tjgoXmlFixture('dados-arquivado'))->push(tjgoXmlFixture('dados-arquivado'));
    expect(app(ResponsaveisPublicosTjgo::class)->consultar('5255279-33.2021.8.09.0035')['magistrados'])->toBe([]);
});

it('complementa ficha gratuita e preserva sucesso se responsável opcional não confirma', function ($confirmado) {
    config(['consultas.providers.projudi_tjgo.habilitado' => true,
        'consultas.providers.projudi_tjgo.numero_direto' => true,
        'consultas.providers.projudi_tjgo.abrir_responsaveis' => true]);
    Http::fake(['*BuscaProcesso*' => Http::response(file_get_contents(base_path('tests/Fixtures/Consultas/tjgo_projudi_ficha_1grau.html')))]);
    $this->mock(ResponsaveisPublicosTjgo::class)->shouldReceive('consultar')->once()->andReturn([
        'magistrados' => $confirmado ? ['juiz' => 'Juiz confirmado XML'] : [], 'paginas' => []]);
    $html = file_get_contents(base_path('tests/Fixtures/Consultas/tjgo_projudi_ficha_1grau.html'));
    $numero = app(App\Services\Consultas\Projudi\ProjudiTjgoResultadoParser::class)->ficha($html)['processo'];
    $r = app(ProjudiTjgoProvider::class)->consultar('projudi_tjgo/tjgo', ['processo' => $numero, 'somente_gratuito' => true]);
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.0);
    if ($confirmado) {
        expect($r->raw['data'][0]['processos'][0]['juiz'])->toBe('Juiz confirmado XML');
    } else {
        expect($r->raw['data'][0]['processos'][0])->not->toHaveKey('juiz');
    }
    Http::assertSentCount(1);
})->with([true, false]);
