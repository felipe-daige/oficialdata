<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Eproc\TjtoFichaParser;
use App\Services\Consultas\Eproc\TjtoTransporte;
use App\Services\Consultas\Fontes\Advocacia\TjtoEprocPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjtoEprocSegundoGrauFonte;
use App\Services\Consultas\Providers\TjtoEprocProvider;
use Illuminate\Support\Facades\Storage;

function tjtoFixture(string $nome): string
{
    return file_get_contents(base_path('tests/Fixtures/Eproc/'.$nome));
}

it('lê a capa partes e todos os eventos reais do primeiro grau', function () {
    $p = app(TjtoFichaParser::class)->ficha(tjtoFixture('tjto_1g_capa.html'), tjtoFixture('tjto_1g_partes.html'), tjtoFixture('tjto_1g_eventos.html'));
    expect($p['processo'])->toBe('0000001-02.2008.8.27.2742')->and($p['classe'])->toContain('Cumprimento de Sentença')->and($p['requerente'])->toContain('SALOMÃO PEREIRA')->and(count($p['ultimas_movimentacoes']))->toBe(94)->and($p)->not->toHaveKey('janela_movimentacoes');
});
it('lê o relator e evento real do segundo grau', function () {
    $p = app(TjtoFichaParser::class)->ficha(tjtoFixture('tjto_2g_capa.html'), tjtoFixture('tjto_2g_partes.html'), tjtoFixture('tjto_2g_eventos.html'));
    expect($p['processo'])->toBe('0000059-23.2025.8.27.2705')->and($p['relator'])->toContain('VILLAS BOAS')->and($p['apelado'])->toContain('INSS')->and(count($p['ultimas_movimentacoes']))->toBe(1);
});
it('não reconhece login ou mensagem ambígua como ficha', function () {
    expect(app(TjtoFichaParser::class)->ficha('<p>O processo não existe ou exige chave</p>', '', ''))->toBeNull();
});
it('declara janela quando um evento intermediário está ausente', function () {
    $html = preg_replace('/<tr id="50">.*?<\/tr>/s', '', tjtoFixture('tjto_1g_eventos.html'));
    $p = app(TjtoFichaParser::class)->ficha(tjtoFixture('tjto_1g_capa.html'), tjtoFixture('tjto_1g_partes.html'), $html);
    expect($p)->toHaveKey('janela_movimentacoes');
});
it('exige gate e sessão recente de cada grau', function () {
    Storage::fake('local');
    config(['advocacia.fontes_publicas_liberadas' => ['tjto_eproc_primeiro_grau', 'tjto_eproc_segundo_grau'], 'consultas.providers.eproc.portais.tjto.primeiro-grau.habilitado' => true, 'consultas.providers.eproc.portais.tjto.segundo-grau.habilitado' => true]);
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->toIso8601String(), 'graus' => [1 => true, 2 => false]]));
    expect((new TjtoEprocPrimeiroGrauFonte)->pronta())->toBeTrue()->and((new TjtoEprocSegundoGrauFonte)->pronta())->toBeFalse();
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->subMinutes(4)->toIso8601String(), 'graus' => [1 => true]]));
    expect((new TjtoEprocPrimeiroGrauFonte)->pronta())->toBeFalse();
});
it('não chama solver com gate desligado', function () {
    config(['consultas.providers.eproc.portais.tjto.primeiro-grau.habilitado' => false]);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverRecaptchaV2');
    $r = (new TjtoEprocProvider(Mockery::mock(TjtoTransporte::class), new TjtoFichaParser, $solver))->consultar('eproc/tjto/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry');
});
it('sem a sessão de volta não gasta captcha nem abre o formulário', function () {
    config(['consultas.providers.eproc.portais.tjto.primeiro-grau.habilitado' => true]);
    $t = Mockery::mock(TjtoTransporte::class);
    $t->shouldReceive('disponivel')->andReturn(true);
    $t->shouldReceive('garantirSessao')->once()->with(1)->andReturn(false);
    $t->shouldNotReceive('requisitar');
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverRecaptchaV2');
    $r = (new TjtoEprocProvider($t, new TjtoFichaParser, $solver))->consultar('eproc/tjto/primeiro-grau', ['documento' => '29979036000140']);
    expect($r->status)->toBe('retry')->and($r->mensagem)->toContain('sessão');
});
it('documento inválido não acorda o relogin', function () {
    config(['consultas.providers.eproc.portais.tjto.primeiro-grau.habilitado' => true]);
    $t = Mockery::mock(TjtoTransporte::class);
    $t->shouldReceive('disponivel')->andReturn(true);
    $t->shouldNotReceive('garantirSessao');
    $r = (new TjtoEprocProvider($t, new TjtoFichaParser, Mockery::mock(TwoCaptcha::class)))->consultar('eproc/tjto/primeiro-grau', ['documento' => '123']);
    expect($r->status)->toBe('retry');
});
it('garantir a sessão lê a resposta do atendente', function (array $resposta, bool $esperado) {
    Storage::fake('local');
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => now()->toIso8601String(), 'graus' => [1 => true]]));
    $id = '11111111-1111-4111-8111-111111111111';
    Illuminate\Support\Str::createUuidsUsing(fn () => Ramsey\Uuid\Uuid::fromString($id));
    Storage::disk('local')->put("rpa/tjto/respostas/{$id}.json", json_encode($resposta));
    expect((new TjtoTransporte)->garantirSessao(1))->toBe($esperado);
    Illuminate\Support\Str::createUuidsNormally();
})->with([[['sessao' => true], true], [['erro' => 'TJTO indisponível ou sessão expirada.'], false]]);
it('preserva total real e truncamento na relação por CNPJ', function (int $grau, int $total) {
    config(['consultas.providers.eproc.portais.tjto.'.($grau === 1 ? 'primeiro-grau' : 'segundo-grau').'.habilitado' => true]);
    $t = Mockery::mock(TjtoTransporte::class);
    $t->shouldReceive('disponivel')->with($grau)->andReturn(true);
    $t->shouldReceive('garantirSessao')->once()->with($grau)->andReturn(true);
    $t->shouldReceive('requisitar')->with($grau, 'PREPARAR')->andReturn(['sitekey' => '6LeU9DIpAAAAAA1cd41V-SIHh7owOwzeBQ4i3724', 'url' => 'https://eproc'.$grau.'.tjto.jus.br/']);
    $t->shouldReceive('requisitar')->with($grau, 'BUSCAR', Mockery::type('array'))->andReturn(['http' => 200, 'corpo' => tjtoFixture('tjto_'.$grau.'g_relacao.json')]);
    $t->shouldReceive('requisitar')->with($grau, 'FICHA', Mockery::type('array'))->andReturn(['erro' => 'indisponivel']);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverRecaptchaV2')->andReturn('token');
    $r = (new TjtoEprocProvider($t, new TjtoFichaParser, $solver))->consultar('eproc/tjto/'.($grau === 1 ? 'primeiro-grau' : 'segundo-grau'), ['documento' => '29979036000140']);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['total_resultados'])->toBe($total)->and($r->raw['data'][0]['consulta_truncada'])->toBeTrue()->and(count($r->raw['data'][0]['processos']))->toBe(25);
})->with([[1, 24636], [2, 142]]);

it('normaliza partes e relator sem perder o total ou oferecer falso corte', function () {
    $p = app(TjtoFichaParser::class)->ficha(tjtoFixture('tjto_2g_capa.html'), tjtoFixture('tjto_2g_partes.html'), tjtoFixture('tjto_2g_eventos.html'));
    $b = (new TjtoEprocSegundoGrauFonte)->normalizar(['data' => [['processos' => [$p], 'total_encontrado' => 142, 'pagina_atual' => 1, 'paginas' => 2]]]);
    $bloco = array_values($b)[0];
    expect(json_encode($b))->toContain('VILLAS BOAS')->toContain('RIGOLBERTO');
    expect($bloco['total_registros'])->toBe(142)
        ->and($bloco['relacao_limitada'])->toBeFalse()
        ->and($bloco['tem_mais_paginas'])->toBeTrue()
        ->and($bloco['registros'][0]['relator'])->toContain('VILLAS BOAS');
});
