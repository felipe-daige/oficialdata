<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf5PjeSegundoGrauFonte;
use App\Services\Consultas\Providers\PjeLegadoPortaisProvider;
use App\Services\Monitoramento\ElegibilidadeVarreduraJudicial;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/*
 * TRF5 pelo PJe 1.x, 2º grau (15/11/2026): a consulta pública mudou para `/pjeconsulta` e é a tela
 * do TJCE, com o captcha desligado. O 1º grau fica de fora — a origem declara 30 resultados e
 * renderiza só a primeira linha, inclusive no navegador. Medição em docs/provedores/trf5/smokes.md.
 */

if (! function_exists('pjeTrf5Fixture')) {
    function pjeTrf5Fixture(string $nome): string
    {
        $html = file_get_contents(base_path('tests/Fixtures/TjcePje/'.$nome));

        return str_replace(['/pje1grau', '.8.06.'], ['/pjeconsulta', '.4.05.'], $html);
    }
}

beforeEach(function () {
    config([
        'consultas.providers.pje_legado.portais.trf5.habilitado' => true,
        'consultas.providers.pje_legado.portais.trf5.busca_documento' => true,
        'consultas.providers.pje_legado.portais.trf5.max_fichas' => 0,
        'consultas.providers.pje_legado.portais.trf5.pausa_retentativa_ms' => 0,
        'consultas.providers.pje_legado.portais.trf5.pausa_entre_requisicoes_ms' => 0,
    ]);
    Http::preventStrayRequests();
});

it('busca por CNPJ no 2º grau do TRF5 vai ao pje2g, contexto /pjeconsulta, com o documento pontuado', function () {
    Http::fakeSequence()
        ->push(pjeTrf5Fixture('formulario-1g.html'))
        ->push(pjeTrf5Fixture('relacao-documento-1g.html'));

    $r = app(PjeLegadoPortaisProvider::class)->consultar('trf5-pje/segundo-grau', ['documento' => '00000000000191']);
    $urls = collect(Http::recorded())->map(fn ($par) => $par[0]->url());
    $post = collect(Http::recorded())->map(fn ($par) => $par[0])->first(fn (Request $r) => $r->method() === 'POST');
    $p = $r->raw['data'][0]['processos'][0];

    expect($r->status)->toBe('sucesso')
        ->and($urls->first())->toStartWith('https://pje2g.trf5.jus.br/pjeconsulta/ConsultaPublica/listView.seam')
        ->and($post['fPP:dpDec:documentoParte'])->toBe('00.000.000/0001-91')
        ->and($p['processo'])->toContain('.4.05.')
        ->and($p['grau'])->toBe(2);
});

it('1º grau do TRF5 só por número: documento é recusado sem tocar a origem (a relação da origem quebra)', function () {
    Http::fake();

    expect(app(PjeLegadoPortaisProvider::class)->consultar('trf5-pje/primeiro-grau', ['documento' => '00000000000191'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('1º grau do TRF5 por número vai ao pje1g /pjeconsulta e lê a ficha', function () {
    $seq = Http::fakeSequence()->push(pjeTrf5Fixture('formulario-1g.html'))->push(pjeTrf5Fixture('relacao-numero-1g.html'));
    foreach (range(1, 6) as $pagina) {
        $seq->push(pjeTrf5Fixture("ficha-1g-p{$pagina}.html"));
    }

    $r = app(PjeLegadoPortaisProvider::class)->consultar('trf5-pje/primeiro-grau', ['processo' => '30363764920244050001']);
    $urls = collect(Http::recorded())->map(fn ($par) => $par[0]->url());

    expect($r->status)->toBe('sucesso')
        ->and($urls->first())->toStartWith('https://pje1g.trf5.jus.br/pjeconsulta/ConsultaPublica/listView.seam')
        ->and($r->raw['data'][0]['processos'][0]['grau'])->toBe(1);
});

it('a fonte do 1º grau fica no motor por número, fora da vitrine e da varredura', function () {
    $fonte = new \App\Services\Consultas\Fontes\Advocacia\Trf5PjePrimeiroGrauFonte;

    expect($fonte->chave())->toBe('trf5_pje_primeiro_grau')
        ->and($fonte->tribunaisAtendidos())->toBe(['4.05'])
        ->and($fonte->grausAtendidos())->toBe([1])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeFalse()
        ->and($fonte->origemPorExtenso())->toBe('O Tribunal Regional Federal da 5ª Região (TRF5)')
        ->and(config('advocacia.fontes_publicas_liberadas'))->toContain('trf5_pje_primeiro_grau')
        ->and(config('advocacia.grupos.processual.fontes'))->not->toContain('trf5_pje_primeiro_grau')
        ->and(config('advocacia.esferas.trf5_pje_primeiro_grau'))->toBe('federal');
});

it('a fonte do 2º grau é federal da 5ª Região, busca por documento e entra na varredura de CPF e CNPJ', function () {
    $fonte = new Trf5PjeSegundoGrauFonte;
    $regra = new ElegibilidadeVarreduraJudicial;

    expect($fonte->chave())->toBe('trf5_pje_segundo_grau')
        ->and($fonte->slug())->toBe('trf5-pje/segundo-grau')
        ->and($fonte->provider())->toBe('pje_legado')
        ->and($fonte->tribunaisAtendidos())->toBe(['4.05'])
        ->and($fonte->grausAtendidos())->toBe([2])
        ->and($fonte->aceitaBuscaPorDocumento())->toBeTrue()
        ->and($fonte->reconheceNumero('0807282-54.2019.4.05.8200'))->toBeTrue()
        ->and($fonte->origemPorExtenso())->toBe('O Tribunal Regional Federal da 5ª Região (TRF5)')
        ->and($regra->evidencia($fonte, 'PJ'))->not->toBeNull()
        ->and($regra->evidencia($fonte, 'PF'))->not->toBeNull()
        ->and(config('advocacia.esferas.trf5_pje_segundo_grau'))->toBe('federal')
        ->and(config('orgaos.por_fonte.trf5_pje_segundo_grau'))->toBe('trf5');
});

it('relação cortada avisa a lista incompleta com o nome da região, não de um estado', function () {
    config(['consultas.providers.pje_legado.portais.trf5.max_buscas' => 2]);
    Http::fakeSequence()
        ->push(pjeTrf5Fixture('formulario-1g.html'))
        ->push(pjeTrf5Fixture('relacao-documento-cheia-1g.html'))
        ->push(pjeTrf5Fixture('formulario-1g.html'))
        ->push(pjeTrf5Fixture('relacao-documento-cheia-1g.html'));

    $r = app(PjeLegadoPortaisProvider::class)->consultar('trf5-pje/segundo-grau', ['documento' => '00000000000191']);
    $card = (new Trf5PjeSegundoGrauFonte)->normalizar($r->raw, $r->status)['trf5_pje_segundo_grau'];

    expect($card['mensagem'])->toContain('Lista incompleta')->toContain('PJe da 5ª Região')
        ->and($card['relacao_limitada'])->toBeTrue();
});

it('a fonte está no registro', function () {
    $chaves = array_map(fn ($f) => $f->chave(), app(FonteRegistry::class)->todas());

    expect($chaves)->toContain('trf5_pje_segundo_grau')->toContain('trf5_pje_primeiro_grau');
});
