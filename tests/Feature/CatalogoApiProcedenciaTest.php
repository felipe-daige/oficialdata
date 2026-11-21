<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Publico\CatalogoApiService;
use App\Support\Marca;
use App\Support\ProcedenciaFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('marca no catálogo público só as consultas executadas por fornecedor externo', function () {
    $fontes = app(CatalogoApiService::class)->todas();
    $externas = array_filter($fontes, fn ($f) => $f['origem']['externo'] ?? false);
    $proprias = array_filter($fontes, fn ($f) => ($f['origem'] ?? null) !== null && ! $f['origem']['externo']);

    // Sem as duas pontas o teste não prova nada: catálogo só de revenda passaria com o selo
    // pintado em tudo, e catálogo só de caminho nosso passaria sem selo nenhum.
    expect($externas)->not->toBeEmpty()->and($proprias)->not->toBeEmpty();

    $html = $this->get('/apis')->assertOk()->getContent();

    expect(substr_count($html, 'od-selo-externo'))->toBe(count($externas))
        ->and($html)->toContain(ProcedenciaFonte::aviso());
});

it('põe o nome de cada consulta no tooltip do cartão', function () {
    $fontes = app(CatalogoApiService::class)->todas();
    $html = $this->get('/apis')->assertOk()->getContent();

    foreach (array_slice($fontes, 0, 5) as $fonte) {
        expect($html)->toContain('data-od-tip="'.e($fonte['nome']).'"');
    }
});

it('explica a procedência em texto na página da fonte, fora do tooltip', function () {
    $fontes = app(CatalogoApiService::class)->todas();
    $externa = collect($fontes)->first(fn ($f) => $f['origem']['externo'] ?? false);
    $propria = collect($fontes)->first(fn ($f) => ($f['origem'] ?? null) !== null && ! $f['origem']['externo']);

    $comSelo = $this->get('/apis/'.($externa['slug_publico'] ?? $externa['chave']))->assertOk()->getContent();
    expect($comSelo)->toContain('od-selo-externo')
        // 🔴 A frase inteira em TEXTO: no celular não existe hover, e o tooltip some.
        ->toContain(ProcedenciaFonte::aviso());

    $semSelo = $this->get('/apis/'.($propria['slug_publico'] ?? $propria['chave']))->assertOk()->getContent();
    expect($semSelo)->not->toContain('od-selo-externo');
    expect($semSelo)->toContain(ProcedenciaFonte::LABEL_PROPRIA);
});

it('mostra o mesmo selo no catálogo do portal da API', function () {
    // Mesmo alvo que a view usa: UF fixa da spec + canal API. É o que separa `cnd-estadual-mg`
    // (SEFAZ nossa por este canal) de `cnd-estadual-pa` (revenda) — a chave de fonte é a MESMA.
    $externas = array_filter(
        app(CatalogoApisProprias::class)->publicas(),
        fn ($spec) => ProcedenciaFonte::deFonte(
            $spec->chaveFonte(),
            ((array) (method_exists($spec, 'alvoFixo') ? ($spec->alvoFixo() ?: []) : []))
                + ['canal' => \App\Support\Consultas\MargemOnrResolver::CANAL_API],
        )['externo'] ?? false,
    );
    expect($externas)->not->toBeEmpty();

    $html = $this->get(Marca::urlApi('/docs'))->assertOk()->getContent();

    expect(substr_count($html, 'od-selo-externo'))->toBe(count($externas))
        ->and($html)->toContain(ProcedenciaFonte::aviso());
});

it('põe brasão ou logo oficial em cada cartão do portal, e placa de sigla só sem marca', function () {
    // CND por UF: o brasão do estado, não o vazio da chave `cnd_estadual` (12/11/2026).
    $mg = app(CatalogoApisProprias::class)->porSlug('cnd-estadual-mg');
    expect($mg->orgao()['logo'])->toBe('images/orgaos/territorios/estado-mg.svg');

    // Registro de Imóveis: símbolo do ONR na API, com o nome comercial preservado.
    foreach (['pesquisa-previa-bens', 'visualizacao-matricula', 'certidao-inteiro-teor'] as $slug) {
        $orgao = app(CatalogoApisProprias::class)->porSlug($slug)->orgao();
        expect($orgao['logo'])->toBe('images/orgaos/onr.svg')
            ->and($orgao['nome'])->toBe('Registro de Imóveis');
    }

    // O `/apis` público mostra o mesmo símbolo nos cartões de Registro de Imóveis.
    $ri = collect(app(CatalogoApiService::class)->grupos())->pluck('fontes')->flatten(1)
        ->filter(fn ($f) => \App\Support\RegistroImoveisApresentacao::fonte($f['chave']));
    expect($ri)->not->toBeEmpty()
        ->and($ri->pluck('orgao_logo')->unique()->values()->all())->toBe(['images/orgaos/onr.svg']);

    $html = $this->get(Marca::urlApi('/docs'))->assertOk()->getContent();
    $cartoes = substr_count($html, 'data-api-card');

    expect($cartoes)->toBeGreaterThan(0)
        ->and($html)->toContain(\App\Support\LogoMiniatura::caminho('images/orgaos/territorios/estado-mg.svg'))
        ->and(substr_count($html, 'class="api-ref-logo"') + substr_count($html, 'class="od-marca'))
        ->toBe($cartoes);
});
