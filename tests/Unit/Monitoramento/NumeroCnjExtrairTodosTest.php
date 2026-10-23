<?php

use App\Models\Processo;
use App\Support\Monitoramento\NumeroCnj;

/** Monta um CNJ válido (DV = 98 - mod 97). Nome único: helper Pest é global. */
function loteCnjValido(string $seq7, string $ano, string $j, string $tr, string $origem): string
{
    $dv = str_pad((string) (98 - (int) bcmod($seq7.$ano.$j.$tr.$origem.'00', '97')), 2, '0', STR_PAD_LEFT);

    return $seq7.$dv.$ano.$j.$tr.$origem;
}

test('acha números formatados, crus, com nº, tab e nbsp, sem repetir', function () {
    $a = loteCnjValido('1008315', '2019', '8', '26', '0019');
    $b = loteCnjValido('0004942', '2024', '8', '26', '0019');
    $texto = 'Processo nº '.Processo::formatarNumero($a)."\n\t{$b};\u{00A0}".Processo::formatarNumero($b)."\n• {$a}";
    expect(NumeroCnj::extrairTodos($texto))->toBe(['numeros' => [$a, $b], 'invalidos' => []]);
});

test('número com DV errado vai para invalidos como foi colado', function () {
    $r = NumeroCnj::extrairTodos('1008315-00.2019.8.26.0019');
    expect($r['numeros'])->toBe([])->and($r['invalidos'])->toBe(['1008315-00.2019.8.26.0019']);
});

test('número curto e texto comum são ignorados', function () {
    expect(NumeroCnj::extrairTodos('Lista do escritório, 21/10/2026, item 3'))->toBe(['numeros' => [], 'invalidos' => []]);
});

test('19 dígitos é inválido, não some', function () {
    expect(NumeroCnj::extrairTodos('1008315792019826001')['invalidos'])->toBe(['1008315792019826001']);
});

test('CPF, CNPJ e telefone colados junto da lista são ignorados, não viram número com erro', function () {
    $a = loteCnjValido('1008315', '2019', '8', '26', '0019');
    $texto = "Cliente CPF 529.982.247-25\nCNPJ 11.222.333/0001-81\n{$a}\nTel. +5567999844366";

    expect(NumeroCnj::extrairTodos($texto))->toBe(['numeros' => [$a], 'invalidos' => []]);
});

test('máscara CNJ com DV errado é inválida mesmo grudada em outro texto', function () {
    $r = NumeroCnj::extrairTodos('proc1008315-00.2019.8.26.0019/0001-123456789');

    expect($r['numeros'])->toBe([])->and($r['invalidos'])->toBe(['proc1008315-00.2019.8.26.0019/0001-123456789']);
});

test('de 18 a 22 dígitos fora do padrão é inválido; 17 ou 23 é ignorado', function () {
    $r = NumeroCnj::extrairTodos("123456789012345678\n1234567890123456789012\n12345678901234567\n12345678901234567890123");

    expect($r['invalidos'])->toBe(['123456789012345678', '1234567890123456789012']);
});
