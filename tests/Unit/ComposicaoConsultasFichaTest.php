<?php

use App\Support\Ficha\ComposicaoConsultas;
use Illuminate\Validation\ValidationException;
pest()->extend(Tests\TestCase::class);

it('aceita item avulso e mantém cada consulta uma vez na ficha personalizada', function () {
    $permitidas = ['participacao_societaria', 'protestos'];
    expect(ComposicaoConsultas::selecionar(['protestos'], $permitidas))->toBe(['protestos'])
        ->and(ComposicaoConsultas::selecionar([...$permitidas, 'protestos'], $permitidas))->toBe($permitidas);
});

it('recusa fonte fora da liberação da conta', function () {
    ComposicaoConsultas::selecionar(['investigativa_cpf'], ['protestos']);
})->throws(ValidationException::class);
