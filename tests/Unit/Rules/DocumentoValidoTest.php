<?php

use App\Rules\DocumentoValido;

/**
 * Regra do campo `documento` do cadastro (CPF ou CNPJ da empresa).
 *
 * Antes desta regra o signup só media `strlen ∈ {11,14}`: entrou na produção o cliente #497
 * com `27845163000104`, cujo DV não fecha. Documento com DV quebrado não é só dado feio —
 * origem paga cobra por ele (`606`/`607` da InfoSimples são billable), então quem não valida
 * na porta paga depois. Ver o docblock de `Documento::valido()`.
 */
function falhasDe(mixed $valor): array
{
    $falhas = [];
    (new DocumentoValido)->validate('documento', $valor, function (string $mensagem) use (&$falhas) {
        $falhas[] = $mensagem;
    });

    return $falhas;
}

it('aceita CNPJ com dígito verificador correto', function () {
    expect(falhasDe('11222333000181'))->toBe([]);
});

it('aceita CPF com dígito verificador correto', function () {
    expect(falhasDe('09940862709'))->toBe([]);
});

it('aceita documento formatado com pontuação', function () {
    expect(falhasDe('11.222.333/0001-81'))->toBe([]);
});

it('recusa o CNPJ que entrou na base com DV quebrado', function () {
    expect(falhasDe('27845163000104'))->toBe(['Informe um CPF ou CNPJ válido.']);
});

it('recusa CPF com DV quebrado', function () {
    expect(falhasDe('12345678901'))->toBe(['Informe um CPF ou CNPJ válido.']);
});

it('recusa documento com quantidade de dígitos fora de 11 e 14', function () {
    expect(falhasDe('123456'))->toBe(['Informe um CPF ou CNPJ válido.']);
});

it('deixa a obrigatoriedade para o required do chamador', function () {
    expect(falhasDe(''))->toBe([]);
});
