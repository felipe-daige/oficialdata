<?php

use App\Services\Consultas\Dto\CndtConsultaV1;

/**
 * `CndtConsultaV1` — DTO de ENTRADA da fonte `cndt` (o `entradaDto` do manifesto). Publica os
 * parâmetros que o cliente de API manda: um documento e o tipo de pessoa.
 */
it('de() extrai o documento em dígitos a partir de cnpj/cpf/documento do alvo', function () {
    expect(CndtConsultaV1::de(['cnpj' => '19.131.243/0001-97'])->documento)->toBe('19131243000197')
        ->and(CndtConsultaV1::de(['cpf' => '390.533.447-05'])->documento)->toBe('39053344705')
        ->and(CndtConsultaV1::de(['documento' => '19131243000197'])->documento)->toBe('19131243000197');
});

it('de() infere o tipo de pessoa pelo tamanho quando o alvo não diz', function () {
    expect(CndtConsultaV1::de(['cnpj' => '19131243000197'])->tipoPessoa)->toBe('PJ')
        ->and(CndtConsultaV1::de(['cpf' => '39053344705'])->tipoPessoa)->toBe('PF');
});

it('de() respeita o tipo de pessoa quando o alvo o informa', function () {
    expect(CndtConsultaV1::de(['documento' => '39053344705', 'tipo_pessoa' => 'PF'])->tipoPessoa)->toBe('PF');
});

it('documentoValido() distingue CPF/CNPJ de lixo', function () {
    expect(CndtConsultaV1::de(['cnpj' => '19131243000197'])->documentoValido())->toBeTrue()
        ->and(CndtConsultaV1::de(['cnpj' => '123'])->documentoValido())->toBeFalse();
});
