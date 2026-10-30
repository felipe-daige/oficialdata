<?php

use App\Support\Consultas\Cnm;

it('lê CNS e matrícula curta de CNM com e sem pontuação', function (string $entrada) {
    expect(Cnm::de($entrada))->toBe(['cns' => '062661', 'matricula' => '19097']);
})->with(['062661.2.0019097-45', '0626612001909745', '  062661.2.0019097-45 ']);

it('devolve null para o que não é CNM', function (string $entrada) {
    expect(Cnm::de($entrada))->toBeNull();
})->with([
    '21916',
    '',
    '062661.2.0019097',
    'abc',
    '06266120019097451',
    'CNM 0626 6120 0190 9745 (cópia)',
    'abc0626612001909745',
    '000000.0.0000000-00',
    // 🔴 Matrícula preenchida com zeros à esquerda até 16 casas — payload LEGÍTIMO, porque o
    // contrato do `imovel_matricula` aceita zeros à esquerda. Lida como CNM, `0000000000021916`
    // viraria "serventia 000000, matrícula 219": a matrícula do cliente trocada e o emolumento
    // pago por outro documento. CNS zerado não é serventia, é preenchimento.
    '0000000000021916',
    '0000000000000219',
    '000000.0.0021916-00',
]);
