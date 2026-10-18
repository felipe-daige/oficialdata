<?php

use App\Services\Consultas\Fontes\Advocacia\TjspEsajSegundoGrauFonte;
use App\Services\Consultas\Providers\EsajProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    config()->set('consultas.providers.esaj.portais.tjsp', [
        'url' => 'https://esaj.test', 'colegio_recursal' => 'cposgcr',
    ]);
    config()->set('consultas.providers.esaj.pausa_ms', 0);
    config()->set('egresso.sobrepor', 'tjsp_esaj_segundo_grau=direto');
});

it('endereça a página própria do Colégio sem consultar as Câmaras nem abrir fichas', function () {
    Http::fake(['*/cposgcr/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposgcr_relacao_documento.html')))]);
    $fonte = new TjspEsajSegundoGrauFonte;
    $params = $fonte->params([
        'documento' => '29979036000140', 'acervo' => 'cposgcr', 'pagina' => 2, 'somente_relacao' => true,
    ]);
    $r = app(EsajProvider::class)->consultar($fonte->slug(), $params);
    expect($r->status)->toBe('sucesso')->and($r->raw['data'][0]['pagina_atual'])->toBe(2);
    Http::assertSentCount(1);
    Http::assertSent(fn ($req) => str_contains($req->url(), '/cposgcr/search.do') && $req['paginaConsulta'] === 2);
});

it('preserva a falha das Câmaras quando o Colégio responde', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response('indisponível', 503),
        '*/cposgcr/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposgcr_relacao_documento.html'))),
    ]);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    $dados = $r->raw['data'][0];
    expect($r->status)->toBe('sucesso')->and($dados['processos'])->toHaveCount(2)
        ->and($dados['parcial'])->toBeTrue()->and($dados['acervos']['cposg']['valida'])->toBeFalse()
        ->and($dados['acervos']['cposgcr']['valida'])->toBeTrue();
});

it('preserva a falha do Colégio quando as Câmaras respondem', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_relacao_documento.html'))),
        '*/cposgcr/search.do*' => Http::response('indisponível', 503),
    ]);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->raw['data'][0]['parcial'])->toBeTrue()
        ->and($r->raw['data'][0]['acervos']['cposgcr']['valida'])->toBeFalse();
});

it('não converte falha e vazio em negativo válido', function () {
    Http::fake([
        '*/cposg/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html'))),
        '*/cposgcr/search.do*' => Http::response('indisponível', 503),
    ]);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140', 'somente_relacao' => true]);
    expect($r->status)->toBe('indeterminado')->and($r->raw['data'][0]['parcial'])->toBeTrue();
    $bloco = (new TjspEsajSegundoGrauFonte)->normalizar($r->raw, $r->status)['tjsp_esaj_segundo_grau'];
    expect($bloco['status'])->toBe('INDETERMINADO')->and($bloco['nada_consta'])->toBeFalse();
});

it('recusa acervo fora do contrato sem rede', function () {
    Http::fake();
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', ['documento' => '29979036000140', 'acervo' => '../eproc']);
    expect($r->status)->toBe('erro_participante');
    Http::assertNothingSent();
});

it('sonda gratuita não cede o portão por timeout e preserva a trava de outro processo', function () {
    Http::fake();
    config()->set('consultas.providers.esaj.portal_exclusivo', false);
    $trava = Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
    $trava->shouldReceive('block')->once()->andThrow(new \Illuminate\Contracts\Cache\LockTimeoutException);
    $trava->shouldNotReceive('release');
    \Illuminate\Support\Facades\Cache::shouldReceive('lock')->once()->withArgs(fn ($chave, $ttl) => $chave === 'consultas:esaj:portal:esaj.test' && $ttl > 0)->andReturn($trava);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '00000000000191', 'acervo' => 'cposg', 'somente_relacao' => true, 'sem_custo' => true,
    ]);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
    Http::assertNothingSent();
});

it('sonda sem custo não faz controle extra para zero inicial nem afirma negativo', function () {
    Http::fake(['*/cposg/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_sem_resultado.html')))]);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '00000000000191', 'acervo' => 'cposg', 'somente_relacao' => true, 'sem_custo' => true,
    ]);
    expect($r->raw['data'][0]['documento_nao_indexado'])->toBeTrue()->and($r->price)->toBe(0.0);
    Http::assertSentCount(1);
});

it('sonda gratuita só lê com trava obtida mesmo com exclusividade legada desligada', function (bool $obtida) {
    Http::fake(['*/cposg/search.do*' => Http::response(file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cposg_relacao_documento.html')))]);
    config()->set('consultas.providers.esaj.portal_exclusivo', false);
    $trava = Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
    $trava->shouldReceive('block')->once()->andReturn($obtida);
    if ($obtida) {
        $trava->shouldReceive('release')->once();
    } else {
        $trava->shouldNotReceive('release');
    }
    \Illuminate\Support\Facades\Cache::shouldReceive('lock')->once()->andReturn($trava);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '29979036000140', 'acervo' => 'cposg', 'somente_relacao' => true, 'sem_custo' => true,
    ]);
    expect($r->status)->toBe($obtida ? 'sucesso' : 'retry')->and($r->price)->toBe(0.0);
    Http::assertSentCount($obtida ? 1 : 0);
})->with([true, false]);

it('sonda gratuita recusa portal sem host antes de qualquer leitura', function () {
    Http::fake();
    config()->set('consultas.providers.esaj.portais.tjsp.url', '/portal-sem-host');
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '29979036000140', 'acervo' => 'cposg', 'somente_relacao' => true, 'sem_custo' => true,
    ]);
    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('sonda sem custo recusa proxy antes de tocar a rede', function () {
    Http::fake();
    config()->set('consultas.providers.esaj.portais.tjsp.via_proxy', true);
    config()->set('egresso.sobrepor', 'tjsp_esaj_segundo_grau=residencial');
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'proxy.test', 'porta' => 1234]);
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/segundo-grau', [
        'documento' => '29979036000140', 'acervo' => 'cposg', 'somente_relacao' => true, 'sem_custo' => true,
    ]);
    expect($r->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('envia filtro comprovado em cada página e recusa confirmação divergente da origem', function () {
    $html = file_get_contents(base_path('tests/Fixtures/Esaj/tjsp_cpopg_relacao.html'));
    Http::fake(['*/cpopg/search.do*' => Http::sequence()
        ->push('<input id="comboForo" value="506">'.$html)
        ->push('<input id="comboForo" value="53">'.$html)]);
    $provider = app(EsajProvider::class);
    $params = ['documento' => '63025530000104', 'acervo' => 'cpopg', 'somente_relacao' => true, 'sem_custo' => true, 'foro_relacao' => 506];
    $a = $provider->consultar('esaj/tjsp/primeiro-grau', $params + ['pagina' => 1]);
    $b = $provider->consultar('esaj/tjsp/primeiro-grau', $params + ['pagina' => 2]);
    expect($a->status)->toBe('sucesso')->and($b->status)->toBe('retry');
    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => $r['cdForo'] === 506 && $r['paginaConsulta'] === 2);
    Http::assertNotSent(fn ($r) => str_contains($r->url(), 'capsolver') || str_contains($r->url(), 'show.do'));
});

it('não permite filtro por foro em caminho comercial ou sem prova', function (array $alteracao) {
    Http::fake();
    $r = app(EsajProvider::class)->consultar('esaj/tjsp/primeiro-grau', $alteracao + [
        'documento' => '63025530000104', 'acervo' => 'cpopg', 'somente_relacao' => true, 'sem_custo' => true, 'foro_relacao' => 506,
    ]);
    expect($r->status)->toBe('erro_participante');
    Http::assertNothingSent();
})->with([[['foro_relacao' => 53]], [['sem_custo' => false]]]);
