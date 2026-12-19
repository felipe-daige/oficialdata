<?php

use App\Support\Cartorio\EmissaoMatricula;

it('reconhece somente datas de emissão e prazos escritos', function (string $texto, ?string $data, ?int $prazo) {
    $this->travelTo(now()->setDate(2026, 12, 18));
    expect(EmissaoMatricula::extrair($texto, '12/10/2026'))->toBe(['emitido_em' => $data, 'validade_dias' => $prazo]);
})->with([
    ['Campo Grande/MS, 19 de outubro de 2026', '2026-10-19', null],
    ['emitida em 19/10/2026 CERTIDÃO VÁLIDA POR 30 DIAS', '2026-10-19', 30],
    ["emitida em 19/10/2026\nCampinas/SP, 20 de outubro de 2026\nCertidão válida por 7 dias", '2026-10-20', 7],
    ['emitida em 19/10/2027', null, null],
    ['emitida em 10/10/2026', null, null],
    ['R.7 Campinas/SP, 19 de outubro de 2026', null, null],
    ['AV.4, 19/10/2026', null, null],
    ['emitida em 31/11/2026', null, null],
    ['', null, null],
]);

it('exige emissão literal e concordância entre leituras do escaneado', function () {
    $a = ['documento' => ['emitido_em' => '19/10/2026', 'validade_dias' => '30', 'trecho' => 'emitida em 19/10/2026']];
    $b = ['documento' => ['emitido_em' => '20/10/2026', 'trecho' => 'emitida em 20/10/2026']];
    $this->travelTo(now()->setDate(2026, 12, 18));
    expect(EmissaoMatricula::doEscaneado([$a, $a], null))->toBe(['emitido_em' => '2026-10-19', 'validade_dias' => null])
        ->and(EmissaoMatricula::doEscaneado([$a, $b], null)['emitido_em'])->toBeNull();
    $a['documento']['emitido_em'] = '11/10/2026';
    expect(EmissaoMatricula::doEscaneado([$a], null)['emitido_em'])->toBeNull();
});
