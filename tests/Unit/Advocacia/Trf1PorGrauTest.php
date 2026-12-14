<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf1PjePrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf1PjeSegundoGrauFonte;
use App\Services\Consultas\Providers\Trf1PjeProvider;
use App\Services\Monitoramento\TribunalRouter;
use Illuminate\Support\Facades\Http;

/*
 * TRF1 separado por grau (Felipe, 01/12/2026: consultas sempre separadas em 1º e 2º grau, cada uma
 * cobrada). Cada grau já era um host e uma busca própria; a fonte de cada grau lê só o seu, por documento
 * e por número. O recurso que mantém o número é lido pelo monitoramento na fonte irmã do outro grau
 * (`VarreduraProcessos::acompanharOutroGrau`), como nas demais fontes separadas por grau.
 */

require_once __DIR__.'/Apoio/trf1Api.php';

beforeEach(function () {
    config(['consultas.providers.trf1_pje.habilitado' => true, 'consultas.providers.trf1_pje.pausa_retentativa_ms' => 0,
        'consultas.providers.trf1_pje.max_fichas' => 0, 'consultas.providers.trf1_pje.max_buscas' => 40,
        'consultas.providers.trf1_pje.buscas_reservadas_2g' => 8]);
    Http::preventStrayRequests();
});

it('a busca por documento lê só o grau da consulta', function (string $slug, string $host, string $outro, int $grau) {
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 12)), TRF1_API_2G => Http::response(trf1ApiRelacao(1, 5))]);

    $r = app(Trf1PjeProvider::class)->consultar($slug, ['documento' => '03467321000199']);

    expect($r->status)->toBe('sucesso')
        ->and(array_unique(array_column($r->raw['data'][0]['processos'], 'grau')))->toBe([$grau]);
    Http::assertSent(fn ($q) => str_starts_with($q->url(), $host));
    Http::assertNotSent(fn ($q) => str_starts_with($q->url(), $outro));
})->with([
    '1º grau' => ['trf1-pje/primeiro-grau', 'https://pje1g-consultapublica.trf1.jus.br/', 'https://pje2g-consultapublica.trf1.jus.br/', 1],
    '2º grau' => ['trf1-pje/segundo-grau', 'https://pje2g-consultapublica.trf1.jus.br/', 'https://pje1g-consultapublica.trf1.jus.br/', 2],
]);

it('o grau sozinho fica com o orçamento inteiro de buscas', function () {
    config(['consultas.providers.trf1_pje.max_buscas' => 3, 'consultas.providers.trf1_pje.buscas_reservadas_2g' => 2]);
    // Toda janela no teto: só o orçamento para a partição.
    Http::fake([TRF1_API_1G => Http::response(trf1ApiRelacao(1, 300, true))]);

    app(Trf1PjeProvider::class)->consultar('trf1-pje/primeiro-grau', ['documento' => '03467321000199']);

    expect(trf1Buscas())->toHaveCount(3);
});

it('o grau sem processo é nada consta e diz o grau', function () {
    Http::fake([TRF1_API_2G => Http::response(trf1ApiRelacao(0, -1))]);

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/segundo-grau', ['documento' => '03467321000199']);

    expect($r->status)->toBe('nao_encontrado')->and($r->mensagem)->toContain('2º grau')->not->toContain('1º e 2º');
});

it('por número a fonte de um grau lê só o seu grau', function () {
    $n = '1002368-87.2025.4.01.3600';
    Http::fake([TRF1_API_1G => Http::response(trf1ApiProcesso($n)), TRF1_API_2G => Http::response(trf1ApiProcesso($n))] + trf1ApiFicha($n));

    $r = app(Trf1PjeProvider::class)->consultar('trf1-pje/segundo-grau', ['processo' => '10023688720254013600']);

    expect(array_column($r->raw['data'][0]['processos'], 'grau'))->toBe([2]);
    Http::assertNotSent(fn ($q) => str_starts_with($q->url(), 'https://pje1g-consultapublica.trf1.jus.br/consultapublica/api/v1/processos?'));
});

it('slug desconhecido é recusado sem sair para a origem', function () {
    Http::fake();

    expect(app(Trf1PjeProvider::class)->consultar('trf1-pje/terceiro-grau', ['documento' => '03467321000199'])->status)->toBe('fatal');
    Http::assertNothingSent();
});

it('as fontes são uma por grau, com o slug do grau, e respondem ao roteador no grau delas', function () {
    config(['advocacia.fontes_publicas_liberadas' => ['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau']]);

    foreach ([[new Trf1PjePrimeiroGrauFonte, 'trf1_pje_primeiro_grau', 'trf1-pje/primeiro-grau', [1]],
        [new Trf1PjeSegundoGrauFonte, 'trf1_pje_segundo_grau', 'trf1-pje/segundo-grau', [2]]] as [$f, $chave, $slug, $graus]) {
        expect($f->chave())->toBe($chave)->and($f->slug())->toBe($slug)->and($f->provider())->toBe('trf1_pje')
            ->and($f->grausAtendidos())->toBe($graus)->and($f->tribunaisAtendidos())->toBe(['4.01'])
            ->and($f->custoCreditos())->toBe(0.0)->and($f->aceitaNumeroProcesso())->toBeTrue()
            ->and($f->pronta())->toBeTrue();
    }

    $registro = app(FonteRegistry::class);
    expect($registro->get('trf1_pje_primeiro_grau'))->toBeInstanceOf(Trf1PjePrimeiroGrauFonte::class)
        ->and($registro->get('trf1_pje_segundo_grau'))->toBeInstanceOf(Trf1PjeSegundoGrauFonte::class)
        ->and(collect($registro->todas())->map->chave()->all())->not->toContain('trf1_pje_processos')
        ->and(app(TribunalRouter::class)->resolver('1004895-11.2026.4.01.0000', 2)?->chave())->toBe('trf1_pje_segundo_grau')
        ->and(app(TribunalRouter::class)->resolver('1080004-50.2025.4.01.3400', 1)?->chave())->toBe('trf1_pje_primeiro_grau');
});

it('o resultado diz a instância e o grau gravado é o do processo', function () {
    $f = new Trf1PjeSegundoGrauFonte;
    $raw = ['data' => [['processos' => [['processo' => '1004895-11.2026.4.01.0000', 'grau' => 2, 'classe' => 'AGRAVO']],
        'pagina_atual' => 1, 'paginas' => 1, 'total_encontrado' => 1, 'periodos_pendentes' => []]]];

    expect($f->normalizar($raw)['trf1_pje_segundo_grau']['registros'][0]['instancia'])->toBe('2º grau')
        ->and($f->dadosProcessoDe($raw['data'][0]['processos'][0])['grau'])->toBe(2);
});

it('está publicada por grau na tela, na busca nacional e na API', function () {
    foreach (['trf1_pje_primeiro_grau', 'trf1_pje_segundo_grau'] as $chave) {
        expect(config('advocacia.fontes_publicas_liberadas'))->toContain($chave)
            ->and(config('advocacia.grupos.processual.fontes'))->toContain($chave)
            ->and(config("advocacia.catalogo_fontes.{$chave}.uf_escopo"))->toContain('DF', 'MT', 'BA')
            ->and(config("advocacia.esferas.{$chave}"))->toBe('federal')
            ->and(config("advocacia.precos_por_plano.{$chave}.essencial"))->toBe(0.60)
            ->and(config('planos.ordinarias'))->toContain($chave)
            ->and(config("orgaos.por_fonte.{$chave}"))->toBe('trf1')
            ->and(config("varredura_judicial.fontes.{$chave}.pessoas"))->toBe(['PF', 'PJ']);
    }
    $catalogo = app(CatalogoApisProprias::class)->todas();

    expect(config('advocacia.fontes_publicas_liberadas'))->not->toContain('trf1_pje_processos')
        ->and($catalogo)->toHaveKeys(['processos-trf1-primeiro-grau', 'processos-trf1-segundo-grau'])
        ->and($catalogo)->not->toHaveKey('processos-trf1')
        ->and($catalogo['processos-trf1-primeiro-grau']->chaveFonte())->toBe('trf1_pje_primeiro_grau')
        ->and($catalogo['processos-trf1-segundo-grau']->nome())->toContain('2º grau')
        ->and($catalogo['processos-trf1-segundo-grau']->integravel())->toBeTrue();
});
