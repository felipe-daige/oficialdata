<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjapPjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmaPjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjmaPjeSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjpePjeSegundoGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjroPjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjroPjeSegundoGrauFonte;
use App\Services\Consultas\Providers\PjeLegadoPortaisProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use App\Support\Egresso\Catalogo;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * PJe 1.x de AP, MA e RO por config (14/11/2026). As três telas são a do TJCE — medido em produção —,
 * então as fixtures reais do TJCE servem trocando contexto e segmento do CNJ.
 */

if (! function_exists('pjeLegadoFixture')) {
    function pjeLegadoFixture(string $nome, string $contexto = '/pje2g', string $segmento = '8.10'): string
    {
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.$nome));

        return str_replace(['/pje1grau', '.8.06.'], [$contexto, '.'.$segmento.'.'], $html);
    }
}

beforeEach(function () {
    foreach (['tjap', 'tjma', 'tjro'] as $t) {
        config([
            "consultas.providers.pje_legado.portais.{$t}.habilitado" => true,
            "consultas.providers.pje_legado.portais.{$t}.busca_documento" => true,
            "consultas.providers.pje_legado.portais.{$t}.max_fichas" => 0,
            "consultas.providers.pje_legado.portais.{$t}.pausa_retentativa_ms" => 0,
            "consultas.providers.pje_legado.portais.{$t}.pausa_entre_requisicoes_ms" => 0,
        ]);
    }
    Http::preventStrayRequests();
});

it('busca por CNPJ no 2º grau do TJMA vai ao host e contexto do grau, com o documento pontuado', function () {
    Http::fakeSequence()
        ->push(pjeLegadoFixture('formulario-1g.html'))
        ->push(pjeLegadoFixture('relacao-documento-1g.html'));

    $r = app(PjeLegadoPortaisProvider::class)->consultar('tjma-pje/segundo-grau', ['documento' => '00000000000191']);
    $urls = collect(Http::recorded())->map(fn ($par) => $par[0]->url());
    $post = collect(Http::recorded())->map(fn ($par) => $par[0])->first(fn (Request $r) => $r->method() === 'POST');
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($urls->first())->toStartWith('https://pje2.tjma.jus.br/pje2g/ConsultaPublica/listView.seam')
        ->and($post['fPP:dpDec:documentoParte'])->toBe('00.000.000/0001-91')
        ->and($r->raw['data'][0]['total_encontrado'])->toBe(11)
        ->and($p['processo'])->toBe('3001434-31.2026.8.10.6173')
        ->and($p['grau'])->toBe(2)
        ->and($p['url'])->toStartWith('https://pje2.tjma.jus.br/pje2g/ConsultaPublica/DetalheProcessoConsultaPublica');
});

it('relação cortada divide por data e o card avisa a lista incompleta com o nome do estado', function () {
    config(['consultas.providers.pje_legado.portais.tjap.max_buscas' => 2]);
    Http::fakeSequence()
        ->push(pjeLegadoFixture('formulario-1g.html', '/1gconsulta', '8.03'))
        ->push(pjeLegadoFixture('relacao-documento-cheia-1g.html', '/1gconsulta', '8.03'))
        ->push(pjeLegadoFixture('formulario-1g.html', '/1gconsulta', '8.03'))
        ->push(pjeLegadoFixture('relacao-documento-cheia-1g.html', '/1gconsulta', '8.03'));

    $r = app(PjeLegadoPortaisProvider::class)->consultar('tjap-pje/primeiro-grau', ['documento' => '00000000000191']);
    $card = (new TjapPjePrimeiroGrauFonte)->normalizar($r->raw, $r->status)['tjap_pje_primeiro_grau'];

    expect($r->status)->toBe('sucesso')
        ->and($r->raw['data'][0]['relacao_truncada'])->toBeTrue()
        ->and($card['mensagem'])->toContain('Lista incompleta')->toContain('PJe do Amapá')
        ->and($card['relacao_limitada'])->toBeTrue();
});

it('aviso desconhecido nunca vira nada consta', function () {
    Http::fake(fn (Request $req) => $req->method() === 'GET'
        ? Http::response(pjeLegadoFixture('formulario-1g.html', '/consulta', '8.22'))
        : Http::response(str_replace('somente os 30 primeiros', 'serviço indisponível', pjeLegadoFixture('relacao-documento-cheia-1g.html', '/consulta', '8.22'))));

    expect(app(PjeLegadoPortaisProvider::class)->consultar('tjro-pje/segundo-grau', ['documento' => '00000000000191'])->status)->toBe('retry');
});

it('número de outro tribunal, portal desconhecido e busca desligada não saem para a origem', function () {
    Http::fake();
    $p = app(PjeLegadoPortaisProvider::class);

    expect($p->consultar('tjma-pje/primeiro-grau', ['processo' => '30363764920248060001'])->status)->toBe('fatal')
        ->and($p->consultar('tjxx-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('fatal');

    config(['consultas.providers.pje_legado.portais.tjma.busca_documento' => false]);
    expect($p->consultar('tjma-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('fatal')
        ->and((new TjmaPjePrimeiroGrauFonte)->aceitaBuscaPorDocumento())->toBeFalse();
    Http::assertNothingSent();
});

it('as fontes derivam chave, slug, tribunal e grau da config, e entram na varredura de CPF e CNPJ; RO 1º grau só por número', function () {
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    $fonte = new TjmaPjeSegundoGrauFonte;
    $regra = new ElegibilidadeVarreduraJudicial;

    expect($fonte->chave())->toBe('tjma_pje_segundo_grau')
        ->and($fonte->slug())->toBe('tjma-pje/segundo-grau')
        ->and($fonte->provider())->toBe('pje_legado')
        ->and($fonte->tribunaisAtendidos())->toBe(['8.10'])
        ->and($fonte->grausAtendidos())->toBe([2])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->reconheceNumero('0000002-40.1990.8.10.0139'))->toBeTrue()
        ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and($regra->evidencia($fonte, 'PF'))->not->toBeNull()
        ->and((new TjroPjePrimeiroGrauFonte)->aceitaBuscaPorDocumento())->toBeFalse()
        ->and((new TjroPjeSegundoGrauFonte)->tribunaisAtendidos())->toBe(['8.22']);
});

it('as oito fontes estão no registro', function () {
    $chaves = array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas());

    foreach (['tjap', 'tjma', 'tjro', 'tjpe'] as $t) {
        expect($chaves)->toContain("{$t}_pje_primeiro_grau")->toContain("{$t}_pje_segundo_grau");
    }
});

it('TJPE sai só pelo residencial (o AWS WAF desafia o datacenter); os demais portais seguem direto', function () {
    config(['consultas.providers.pje_legado.portais.tjpe.via_proxy_residencial' => true]);

    $pe = Catalogo::declaracao('tjpe_pje_segundo_grau');
    $ma = Catalogo::declaracao('tjma_pje_segundo_grau');

    expect($pe->cadeia)->toBe(['residencial'])
        ->and($pe->semSaida)->toBe('recusa')
        ->and($ma->cadeia)->toBe([])
        ->and((new TjpePjeSegundoGrauFonte)->tribunaisAtendidos())->toBe(['8.17']);
});
