<?php

use App\Services\Consultas\Contracts\FonteDocumentoEntrega;
use App\Services\Consultas\Contracts\FonteDocumentoOficialDaOrigem;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\FonteRegistry;

/**
 * O grupo do MEIO da §3.5 de `docs/plataforma/api/precos-por-faixa-e-protestos.md`: a origem emite
 * documento, mas o documento não é a compra. É o único grupo em que o PDF tem taxa própria
 * (R$ 0,10) — nos outros dois ele vai incluso, por razões opostas.
 */
it('marca as fontes cujo pdf vem do orgao', function (string $chave) {
    expect(app(FonteRegistry::class)->get($chave))->toBeInstanceOf(FonteDocumentoOficialDaOrigem::class);
})->with([
    'certidao_tjmg_civel',
    'certidao_tjmg_criminal',
    'certidao_trf6_civel_direta',
    'certidao_trf6_criminal_direta',
    'cnd_estadual_direta_mg',
    'cnd_municipal_direta',
    'cndt',
]);

it('nunca marca fonte que a origem nao documenta', function () {
    foreach (app(FonteRegistry::class)->todas() as $fonte) {
        if ($fonte instanceof FonteSemComprovanteDaOrigem) {
            expect($fonte)->not->toBeInstanceOf(FonteDocumentoOficialDaOrigem::class, $fonte->chave());
        }
    }
});

it('nunca marca fonte cujo documento e a propria compra', function () {
    foreach (app(FonteRegistry::class)->todas() as $fonte) {
        if ($fonte instanceof FonteDocumentoEntrega) {
            expect($fonte)->not->toBeInstanceOf(FonteDocumentoOficialDaOrigem::class, $fonte->chave());
        }
    }
});
