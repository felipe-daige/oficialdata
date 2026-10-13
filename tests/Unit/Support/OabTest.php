<?php

use App\Support\Oab;

it('lê a OAB nas grafias que o cliente e o DJEN usam', function (string $entrada) {
    $oab = Oab::de($entrada);

    expect($oab)->not->toBeNull()
        ->and($oab->numero)->toBe('14290')
        ->and($oab->uf)->toBe('SC');
})->with([
    'UF na frente' => 'SC14290',
    'UF atrás' => '14290SC',
    'barra' => '14290/SC',
    'hífen e espaço' => 'SC - 14290',
    'minúscula' => 'sc14290',
    'zeros à esquerda' => 'SC014290',
    'rótulo OAB' => 'OAB/SC 14.290',
]);

it('escreve no formato de cada portal', function () {
    $oab = Oab::de('SC14290');

    // e-SAJ: número + UF, como o próprio formulário pede (medido em 2026-09-29 no TJSP/TJCE/TJAC/TJAL).
    expect($oab->paraEsaj())->toBe('14290SC')
        // 🔴 eproc: UF + número com zeros até 6 dígitos. `SC14290` devolve "Nenhum registro
        // encontrado"; `SC014290` devolve 1.000 processos (TJSC, 2026-09-29).
        ->and($oab->paraEproc())->toBe('SC014290')
        ->and(Oab::de('MG125867')->paraEproc())->toBe('MG125867')
        ->and(Oab::de('SP1234567')->paraEproc())->toBe('SP1234567');
});

it('recusa o que não é OAB em vez de consultar lixo', function (?string $entrada) {
    expect(Oab::de($entrada))->toBeNull();
})->with([
    'vazio' => '',
    'nulo' => null,
    'sem UF' => '14290',
    'UF inexistente' => 'XX14290',
    'sem número' => 'SC',
    'zero' => 'SC0',
    'CPF' => '12345678901',
]);

it('preserva complemento explícito sem habilitar grafias não homologadas nos outros portais', function (string $entrada) {
    $oab = Oab::completa($entrada);
    expect($oab->numero)->toBe('47081')->and($oab->uf)->toBe('GO')
        ->and($oab->complemento)->toBe('A')->and($oab->paraDjen())->toBe('GO47081A')
        ->and(Oab::de($entrada))->toBeNull();
})->with(['GO47081A', '47081A/GO', 'OAB/GO 47.081-A', 'go047081a']);

it('não inventa o complemento e recusa letras desconhecidas', function () {
    expect(Oab::completa('GO47081')->complemento)->toBe('')
        ->and(Oab::completa('GO47081X'))->toBeNull()
        ->and(Oab::completa('GO47081AS'))->toBeNull();
});
