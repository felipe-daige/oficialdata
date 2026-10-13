<?php

use App\Rules\TelefoneBr;

it('valida telefone informado sem adivinhar dígitos ausentes', function ($valor, $valido) {
    $erros = [];
    (new TelefoneBr)->validate('telefone', $valor, function ($erro) use (&$erros) {
        $erros[] = $erro;
    });
    expect($erros === [])->toBe($valido);
})->with([
    ['55199980929', false],
    ['1191234567', false],
    ['(20) 91234-5678', false],
    ['(11) 81234-5678', false],
    ['(11) 1234-5678', false],
    ['(11) 91234-5678', true],
    ['(11) 3234-5678', true],
    ['+55 (11) 91234-5678', true],
    ['+55 (11) 3234-5678', true],
    ['(55) 91234-5678', true],
    ['551191234567899', false],
    ['11912345678abc', false],
    ['123', false],
    ['', true],
]);
