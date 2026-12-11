<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Api\DocumentosPessoaApi;
use App\Services\Consultas\FonteRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/* Consultas avulsas de pessoa para parceiro isento (docs/plataforma/api/relatorios.md, "Consultas avulsas de pessoa").
 * Nenhuma chamada paga: a disponibilidade e o preço saem de um catálogo falso; o registro de fontes é o de verdade. */

/** Todas as chaves que as 6 consultas podem pedir, em qualquer estado. */
function chavesPessoaTodas(): array
{
    $tj = (array) config('relatorios.tj');
    $chaves = ['cndt', 'certidao_trf', 'cnd_federal', ...(array) config('relatorios.composicao.protestos')];
    foreach ($tj as $uf) {
        $chaves = [...$chaves, ...(array) ($uf['processos'] ?? []), ...(array) ($uf['certidoes']['civel'] ?? [])];
    }
    foreach ((array) config('relatorios.trf_processos') as $lista) {
        $chaves = [...$chaves, ...(array) $lista];
    }

    return array_values(array_unique($chaves));
}

/** Catálogo falso: o que está no ar, o preço do Gratuito (4,90; processos 3,90) e o custo (1,00). */
function catalogoPessoa(?array $disponiveis = null, array $precos = []): void
{
    $disponiveis ??= chavesPessoaTodas();
    // O CPF de cada fonte com ramo PF abre por env em produção; aqui, o das fontes no ar.
    config(['advocacia.fontes_pf_liberadas' => $disponiveis]);
    $processos = array_merge(...array_map(fn ($uf) => (array) ($uf['processos'] ?? []), array_values((array) config('relatorios.tj'))),
        ...array_values((array) config('relatorios.trf_processos')));
    $cat = Mockery::mock(CatalogoFontesAvulsas::class, [app(FonteRegistry::class)])->makePartial();
    $cat->shouldReceive('chavesDisponiveis')->andReturn($disponiveis);
    $cat->shouldReceive('precoGratuitoDe')->andReturnUsing(fn (string $c) => $precos[$c] ?? (in_array($c, $processos, true) ? 3.90 : 4.90));
    $cat->shouldReceive('custoDe')->andReturn(1.00);
    app()->instance(CatalogoFontesAvulsas::class, $cat);
}

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
    catalogoPessoa();
});

it('cada consulta monta as chaves do estado e do tipo', function () {
    $api = app(DocumentosPessoaApi::class);
    $mg = $api->chaves('processos', 'PF', 'MG');

    expect($mg)->toContain(...array_values(array_intersect((array) config('relatorios.tj.MG.processos'), $mg)))
        ->and(array_intersect((array) config('relatorios.trf_processos.MG'), $mg))->not->toBeEmpty()
        ->and(array_intersect((array) config('relatorios.tj.MG.processos'), $mg))->not->toBeEmpty()
        ->and(array_intersect(array_merge(...array_values((array) config('relatorios.trf_processos'))), $api->chaves('processos', 'PF', 'SP')))->toBe([])
        ->and($api->chaves('certidao-trabalhista', 'PJ', 'SP'))->toBe(['cndt'])
        ->and($api->chaves('certidao-justica-federal', 'PF', 'SP'))->toBe(['certidao_trf'])
        ->and($api->chaves('protestos', 'PF', 'SP'))->toBe(['protestos'])
        ->and($api->chaves('debitos-federais', 'PJ', 'SP'))->toBe(['cnd_federal'])
        ->and(DocumentosPessoaApi::DOCS)->toBe(['certidao-trabalhista', 'certidao-civel-tj', 'certidao-justica-federal', 'protestos', 'debitos-federais', 'processos'])
        ->and(DocumentosPessoaApi::ehPessoa('protestos'))->toBeTrue()
        ->and(DocumentosPessoaApi::ehPessoa('matricula'))->toBeFalse();
});

it('protestos é a primeira candidata no ar', function () {
    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['protestos'])));

    expect(app(DocumentosPessoaApi::class)->chaves('protestos', 'PF', 'SP'))->toBe([((array) config('relatorios.composicao.protestos'))[1]]);
});

it('cível do TJ no CPF só entra quando sai com nome e nascimento', function () {
    $civel = (array) config('relatorios.tj.MG.certidoes.civel');
    $chave = $civel[0];
    config(["advocacia.requisitos_alvo.{$chave}" => [], "advocacia.requisitos_pf.{$chave}" => ['birthdate'], "advocacia.requisitos_pf_alternativos.{$chave}" => []]);
    expect(app(DocumentosPessoaApi::class)->chaves('certidao-civel-tj', 'PF', 'MG'))->toContain($chave);

    config(["advocacia.requisitos_pf.{$chave}" => ['nome_mae']]);
    $api = app(DocumentosPessoaApi::class);
    expect($api->chaves('certidao-civel-tj', 'PF', 'MG'))->not->toContain($chave)
        ->and($api->chaves('certidao-civel-tj', 'PJ', 'MG'))->toContain($chave);
});

it('preço é a soma do Gratuito, sem cartório, com piso no custo', function () {
    $p = app(DocumentosPessoaApi::class)->preco(['a', 'b', 'c', 'd']);

    expect($p['total'])->toBe(19.6)->and($p['taxa'])->toBe(19.6)->and($p['nosso'])->toBe(19.6)->and($p['desconto_sobre'])->toBe(19.6)
        ->and($p['emolumento'])->toBe(0.0)->and($p['execucao'])->toBe(0.0)->and($p['piso'])->toBe(4.0)
        ->and($p['por_chave'])->toBe(['a' => 4.9, 'b' => 4.9, 'c' => 4.9, 'd' => 4.9]);
});

it('o mapa publica o preço por estado e tipo, e null onde não vende', function () {
    $mapa = app(DocumentosPessoaApi::class)->mapa();
    expect(array_keys($mapa))->toBe(DocumentosPessoaApi::DOCS)
        ->and(array_keys($mapa['protestos']))->toBe(App\Services\Relatorios\ComposicaoEssencial::UFS)
        ->and($mapa['certidao-trabalhista']['SP'])->toBe(['PF' => 4.9, 'PJ' => 4.9]);

    catalogoPessoa(array_values(array_diff(chavesPessoaTodas(), ['cndt'])));
    expect(app(DocumentosPessoaApi::class)->mapa()['certidao-trabalhista']['SP'])->toBe(['PF' => null, 'PJ' => null]);
});
