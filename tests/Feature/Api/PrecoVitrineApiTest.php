<?php

use App\Services\Api\CatalogoApisProprias;
use App\Support\Api\PrecoVitrineApi;

/*
 * O par avulso × assinante que a documentação publica (Felipe, 11/11/2026). O defeito que este
 * arquivo trava: o cartão do inteiro teor anunciava emolumento + taxa (R$ 54,20) como o nosso
 * preço, e nenhuma página dizia o que o assinante paga.
 */

it('no cartório publica a TAXA da requisição, nunca o emolumento somado', function () {
    $catalogo = app(CatalogoApisProprias::class);

    foreach ([
        'pesquisa-previa-bens' => 'pesquisa_previa_bens',
        'visualizacao-matricula' => 'registradores_matricula',
        'certidao-inteiro-teor' => 'registradores_certidao',
    ] as $slug => $chave) {
        $par = PrecoVitrineApi::de($catalogo->porSlug($slug));

        expect($par)->not->toBeNull()
            ->and($par['emolumento'])->toBeTrue()
            // Avulso da API = preço da tela do Gratuito (Felipe, 25/11/2026), não `api.onr_taxas`.
            ->and($par['avulso'])->toBe((float) config("planos.onr.taxas.{$chave}"))
            ->and($par['assinante'])->toBe((float) config("planos.integradores.integrador.taxas.{$chave}"))
            ->and($par['assinante'])->toBeLessThan($par['avulso']);
    }
});

it('fora do cartório o avulso do par é o preço de tabela que a spec já anuncia', function () {
    $pares = 0;

    foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
        $par = PrecoVitrineApi::de($spec);

        if ($par === null || $par['emolumento']) {
            continue;
        }

        $tabela = array_filter($spec->precos(), fn ($p) => $p !== null);

        expect(min($tabela))->toEqualWithDelta($par['avulso'], 0.004, $spec->slug())
            ->and($par['assinante'])->toBeLessThanOrEqual($par['avulso']);
        $pares++;
    }

    expect($pares)->toBeGreaterThan(0);
});

it('API de porta fechada não publica par', function () {
    foreach (app(CatalogoApisProprias::class)->publicas() as $spec) {
        if (! $spec->integravel()) {
            expect(PrecoVitrineApi::de($spec))->toBeNull();
        }
    }
});

it('a página pública do inteiro teor mostra avulso e assinante, com emolumento à parte', function () {
    $html = view('api_docs.index', ['specs' => app(CatalogoApisProprias::class)->publicas()])->render();

    expect($html)->toContain('R$ 40,00')->toContain('R$ 4,90')->not->toContain('R$ 19,90')->toContain('emolumento do cartório')
        ->not->toContain('R$ 54,20');
});
