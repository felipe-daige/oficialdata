<?php

use App\Services\Captcha\TwoCaptcha;
use App\Services\Consultas\Eproc\NavegadorTransporte;
use App\Services\Consultas\Fontes\Advocacia\Trf6EprocSegundoGrauFonte;
use App\Services\Consultas\Providers\EprocProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['trf6_eproc_processos', 'trf6_eproc_segundo_grau']);
    config()->set('consultas.providers.eproc.portais.trf6.segundo-grau', [
        'habilitado' => true, 'url' => 'https://eproc2g.trf6.jus.br', 'app' => 'eproc',
        'navegador_honesto' => true, 'teto_relacao' => 1000, 'completar_fichas' => false,
    ]);
});

it('roteia o segundo grau apenas quando gate e atendente estão vivos', function () {
    Storage::fake('local');
    $fonte = new Trf6EprocSegundoGrauFonte;
    expect($fonte->pronta())->toBeFalse();
    Storage::disk('local')->put('rpa/eproc-transporte/status.json', json_encode(['ts' => now()->toIso8601String()]));
    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->tribunaisAtendidos())->toBe(['4.06'])
        ->and($fonte->grausAtendidos())->toBe([2])
        ->and($fonte->tetoDaRelacao())->toBe(1000)
        ->and($fonte->slug())->toBe('eproc/trf6/segundo-grau');
    expect(app(TribunalRouter::class)->resolver('60000198920234060000', 2)?->chave())->toBe($fonte->chave());
    config()->set('consultas.providers.eproc.portais.trf6.segundo-grau.habilitado', false);
    expect($fonte->pronta())->toBeFalse()
        ->and(app(TribunalRouter::class)->cobre('60000198920234060000', 2))->toBeFalse();
});

it('não oferece segundo grau com batimento vencido ou inválido', function () {
    Storage::fake('local');
    foreach (['not-a-date', now()->subMinutes(2)->toIso8601String()] as $ts) {
        Storage::disk('local')->put('rpa/eproc-transporte/status.json', json_encode(['ts' => $ts]));
        expect((new Trf6EprocSegundoGrauFonte)->pronta())->toBeFalse();
    }
});

it('lê a fixture real com trilha completa, prazo e relator pelo transporte honesto', function () {
    Http::preventStrayRequests();
    $bridge = Mockery::mock(NavegadorTransporte::class);
    $i = 0;
    $nomes = ['trf6_2g_formulario', 'trf6_2g_ficha', 'trf6_2g_ficha_completa'];
    $bridge->shouldReceive('requisitar')->andReturnUsing(function ($sessao, $url, $metodo = 'GET', $campos = []) use (&$i, $nomes) {
        if ($metodo === 'POST') {
            expect($campos['txtNumProcesso'])->toBe('60000198920234060000');
        }

        return new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], file_get_contents(base_path('tests/Fixtures/Eproc/'.$nomes[$i++].'.html'))));
    });
    $bridge->shouldReceive('fechar')->once();
    app()->instance(NavegadorTransporte::class, $bridge);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverImagem')->once()->andReturn('abcd');
    $r = (new EprocProvider(solver: $solver))->consultar('eproc/trf6/segundo-grau', ['processo' => '60000198920234060000']);
    $p = $r->raw['data'][0]['processos'][0];
    expect($r->status)->toBe('sucesso')->and($r->price)->toBe(0.015)
        ->and($p['processo'])->toBe('6000019-89.2023.4.06.0000')
        ->and($p['juiz'])->toBe('EDILSON VITORELLI DINIZ LIMA')
        ->and($p['ultimas_movimentacoes'])->toHaveCount(16)
        ->and($p['janela_movimentacoes'] ?? null)->toBeNull();
    expect(implode(' ', array_column($p['ultimas_movimentacoes'], 'movimento')))->toContain('Data inicial da contagem do prazo');
});

it('encerra a sessão e não gasta captcha quando o navegador não responde', function () {
    $bridge = Mockery::mock(NavegadorTransporte::class);
    $bridge->shouldReceive('requisitar')->once()->andReturnNull();
    $bridge->shouldReceive('fechar')->once();
    app()->instance(NavegadorTransporte::class, $bridge);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldNotReceive('resolverImagem');
    $r = (new EprocProvider(solver: $solver))->consultar('eproc/trf6/segundo-grau', ['processo' => '60000198920234060000']);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
});

it('o CNPJ lê mil linhas reais com autor e réu, sem inventar ausência', function () {
    $bridge = Mockery::mock(NavegadorTransporte::class);
    $bridge->shouldReceive('requisitar')->once()->withArgs(fn ($sessao, $url, $metodo = 'GET') => $metodo === 'GET')->andReturn(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'text/html; charset=UTF-8'], file_get_contents(base_path('tests/Fixtures/Eproc/trf6_2g_formulario.html')))));
    $bridge->shouldReceive('requisitar')->once()->withArgs(function ($sessao, $url, $metodo, $campos) {
        return $metodo === 'POST' && $campos['rdoTipo'] === 'CNPJ' && $campos['txtCpfCnpj'] === '29979036000140';
    })->andReturn(new Illuminate\Http\Client\Response(new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'text/html; charset=ISO-8859-1'], file_get_contents(base_path('tests/Fixtures/Eproc/trf6_2g_relacao.html')))));
    $bridge->shouldReceive('fechar')->once();
    app()->instance(NavegadorTransporte::class, $bridge);
    $solver = Mockery::mock(TwoCaptcha::class);
    $solver->shouldReceive('resolverImagem')->once()->andReturn('abcd');
    $r = (new EprocProvider(solver: $solver))->consultar('eproc/trf6/segundo-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $ps = $r->raw['data'][0]['processos'];
    expect($r->status)->toBe('sucesso')->and($ps)->toHaveCount(1000)
        ->and($ps[0]['autor'])->toContain('ANTONIO CARLOS FRANCO')
        ->and($ps[0]['reu'])->toContain('INSTITUTO NACIONAL DO SEGURO SOCIAL');
});
