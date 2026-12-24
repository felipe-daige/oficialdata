<?php

use App\Services\Consultas\FonteRegistry;
use App\Support\Kyc\ComposicaoKycEmpresa;

uses(Tests\TestCase::class);

it('lista o cadastro, as três fontes pagas e um PDPJ de dois graus por tribunal', function () {
    $fontes = ComposicaoKycEmpresa::fontes();

    expect(array_slice($fontes, 0, 4))->toBe(['cadastro', 'pgfn_devedores', 'quod_restritivo_acoes', 'cndt'])
        ->and($fontes)->toHaveCount(42) // 4 + 27 TJs, TRF1 a 6, STJ, TSE e 3 TJMs
        ->and($fontes[4])->toBe('pdpj_processos_tjes')
        ->and(preg_grep('/_g[12]$/', $fontes))->toBe([]);

    foreach ($fontes as $chave) {
        $fonte = app(FonteRegistry::class)->get($chave);
        expect($fonte)->not->toBeNull("fonte {$chave} fora do registro");
    }

    expect(app(FonteRegistry::class)->get('pdpj_processos_tjsp')->grausAtendidos())->toBe([1, 2]);
});

it('inclui só as fontes das partes pedidas, sempre com o cadastro', function () {
    expect(ComposicaoKycEmpresa::fontes(['trabalhista', 'dividas']))->toBe(['cadastro', 'pgfn_devedores', 'cndt'])
        ->and(ComposicaoKycEmpresa::fontes(['processos']))->toHaveCount(39);
});

it('recusa parte e fonte desconhecidas', function () {
    expect(fn () => ComposicaoKycEmpresa::fontes(['protestos']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ComposicaoKycEmpresa::blocoDe('protestos'))->toThrow(InvalidArgumentException::class);
});

it('diz o bloco de cada fonte', function () {
    expect(ComposicaoKycEmpresa::blocoDe('cadastro'))->toBe('cadastro')
        ->and(ComposicaoKycEmpresa::blocoDe('pgfn_devedores'))->toBe('dividas')
        ->and(ComposicaoKycEmpresa::blocoDe('quod_restritivo_acoes'))->toBe('cobrancas')
        ->and(ComposicaoKycEmpresa::blocoDe('cndt'))->toBe('trabalhista')
        ->and(ComposicaoKycEmpresa::blocoDe('pdpj_processos_trf6'))->toBe('processos');
});

it('rateia o pacote pelo peso dos blocos e fecha a soma exata, bloco a bloco', function () {
    $precos = ComposicaoKycEmpresa::ratear(2.90, ComposicaoKycEmpresa::fontes());
    $processos = array_filter($precos, fn (string $c) => ComposicaoKycEmpresa::blocoDe($c) === 'processos', ARRAY_FILTER_USE_KEY);

    expect(round(array_sum($precos), 4))->toBe(2.90)
        ->and($precos['cadastro'])->toBe(0.0)
        ->and($precos['pgfn_devedores'])->toBe(0.29)
        ->and($precos['quod_restritivo_acoes'])->toBe(1.16)
        ->and($precos['cndt'])->toBe(0.435)
        ->and($precos['pdpj_processos_tjsp'])->toBe(0.0267)
        // O resto do arredondamento fica na primeira fonte do bloco, e o bloco fecha no próprio valor.
        ->and($precos['pdpj_processos_tjes'])->toBe(0.0271)
        ->and(round(array_sum($processos), 4))->toBe(1.015);
});

it('não passa o peso de uma fonte ausente para as outras', function () {
    $todas = ComposicaoKycEmpresa::fontes();
    $semCndt = ComposicaoKycEmpresa::ratear(2.90, array_values(array_diff($todas, ['cndt'])));
    $umTribunal = ComposicaoKycEmpresa::ratear(2.90, ['pdpj_processos_tjsp']);

    expect(round(array_sum($semCndt), 4))->toBe(2.465)
        ->and(round($semCndt['quod_restritivo_acoes'], 2))->toBe(1.16)
        ->and($umTribunal['pdpj_processos_tjsp'])->toBe(0.0267);
});
