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

it('retira Cenprot SP do registro, da oferta, dos exemplos e dos preços sem alterar o rótulo histórico', function () {
    $chave = 'cenprot_sp_protestos';
    expect(app(FonteRegistry::class)->get($chave))->toBeNull()
        ->and(app(FonteRegistry::class)->chavePorSlug('cenprot-sp/protestos', 'infosimples'))->toBeNull()
        ->and(app(CatalogoApisProprias::class)->canonicaDe($chave))->toBeNull()
        ->and(config('consultas.fontes'))->not->toHaveKey($chave)
        ->and(config('consultas.fonte_nome'))->not->toHaveKey($chave)
        ->and(config('advocacia.precos'))->not->toHaveKey($chave)
        ->and(config('consultas.providers.infosimples.timeout_por_slug'))->not->toHaveKey('cenprot-sp/protestos')
        ->and(file_get_contents(public_path('js/estudio-exemplos.js')))->not->toContain($chave)
        ->and(App\Support\NomeFonte::de($chave))->toContain('São Paulo')
        ->and(App\Support\NomeFonte::de('cenprot-sp-protestos'))->toBe(App\Support\NomeFonte::de($chave))
        ->and(App\Support\NomeFonte::de('cenprot-sp/protestos'))->toBe(App\Support\NomeFonte::de($chave));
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
