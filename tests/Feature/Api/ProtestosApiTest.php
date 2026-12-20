<?php

use App\Services\Api\CatalogoApisProprias;
use App\Services\Consultas\FonteRegistry;
use App\Support\Api\EscoposApi;
use App\Support\Api\FaixaPrecoApi;
use Illuminate\Support\Facades\Route;

it('retira o resumo sem data do registro, catálogo, escopos e preços', function () {
    $catalogo = app(CatalogoApisProprias::class);
    expect($catalogo->porSlug('protestos-resumo'))->toBeNull()
        ->and($catalogo->canonicaDe('protestos_resumo'))->toBeNull()
        ->and(app(FonteRegistry::class)->get('protestos_resumo'))->toBeNull()
        ->and(app(EscoposApi::class)->chavesEmissiveis())->toContain('consultas:protestos')
        ->not->toContain('consultas:protestos-resumo')
        ->and(config('api.precos_por_fonte'))->not->toHaveKey('protestos_resumo')
        ->and(config('advocacia.precos'))->not->toHaveKey('protestos_resumo')
        ->and(config('consultas.fontes'))->not->toHaveKey('protestos_resumo')
        ->and(array_intersect(array_keys(config('consultas.providers.sollos.precos')), [39, 40]))->toBe([])
        ->and(array_intersect(config('consultas.providers.sollos.consultas'), ['39', '40']))->toBe([]);

    foreach (['orcamento', 'consultas'] as $operacao) {
        expect(Route::has("api.v1.{$operacao}.protestos"))->toBeTrue()
            ->and(Route::has("api.v1.{$operacao}.protestos-resumo"))->toBeFalse();
    }
});

it('mantém a consulta com datas sem oferecer a antiga nem prometer documento ou credor', function () {
    $spec = app(CatalogoApisProprias::class)->porSlug('protestos');
    $campos = array_column($spec->camposResposta(), 'caminho');
    $publicado = strtolower(json_encode([
        $spec->nome(), $spec->resumo(), $spec->descricao(), $spec->parametros(),
        $spec->camposResposta(), $spec->exemploResposta(), $spec->notas(), $spec->orgao(),
    ], JSON_UNESCAPED_UNICODE));

    expect($spec->chaveFonte())->toBe('protestos')
        ->and($spec->integravel())->toBeTrue()
        ->and(FaixaPrecoApi::precoDe('protestos'))->toBe(4.49)
        ->and($campos)->toContain('registros[].data_protesto')
        ->and(array_intersect($campos, ['documento_url', 'registros[].credor', 'registros[].apresentante']))->toBe([])
        ->and($publicado)->not->toMatch('/sollos|infosimples|direct data|de resumo|sem datas/');
});
