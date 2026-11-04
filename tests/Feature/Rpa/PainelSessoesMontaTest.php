<?php

use App\Services\Rpa\PainelSessoes;
use App\Support\Rpa\CatalogoSessoes;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O painel `/app/admin/sessoes` é a primeira tela que se abre depois de restart, recreate ou
 * rebuild — é regra do diretório conferir ele antes de declarar normalidade. Montar é, portanto, o
 * caminho que menos pode quebrar.
 *
 * 🔴 `PainelSessoes::montar()` indexa o catálogo com `CatalogoSessoes::chromes()[$sessao['chrome']]`
 * **sem coalescência**: uma sessão apontando para chave inexistente derruba a tela inteira com
 * "Undefined array key", e não há teste que peça a tela. Em 03/11/2026 três sessões tiveram o campo
 * `chrome` corrigido (`pdpj` para `govbr_recuperacao`; `juntas` e `ccc` para nulo) — este teste
 * existe para que a próxima correção dessas não derrube o painel em silêncio.
 */
it('monta o painel inteiro sem explodir, com os Chromes do catálogo resolvidos', function () {
    $painel = app(PainelSessoes::class)->montar();

    expect($painel['sessoes'])->toHaveCount(count(CatalogoSessoes::sessoes()))
        ->and($painel)->toHaveKeys(['sessoes', 'chromes', 'vnc', 'inventario']);

    foreach ($painel['sessoes'] as $sessao) {
        expect($sessao['estado'])->toBeString();

        // Sessão com Chrome declarado traz a definição resolvida; sem Chrome, traz nulo — e nunca
        // uma chave órfã, que é o que derrubaria a tela.
        if ($sessao['chrome'] !== null) {
            expect($sessao['chrome'])->toHaveKeys(['rotulo', 'container', 'perfil', 'vivo']);
        }
    }
});
