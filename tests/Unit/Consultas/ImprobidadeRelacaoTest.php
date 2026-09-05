<?php

use App\Services\Consultas\Fontes\Advocacia\ImprobidadeFonte;

/**
 * Shape do CNJ medido no smoke pago de 2026-09-02 (`cnj/improbidade`, CPF 592.023.436-91):
 * `registros` é o CONTADOR e `registros_lista` é a relação. Ler `registros` como se fosse a
 * relação indeterminava TODO `200` — 16 consultas pagas sem veredito.
 */
it('lê o "nada consta" do CNJ: registros é contador, registros_lista é a relação', function () {
    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [[
        'certidao_negativa' => true,
        'certidao_positiva' => false,
        'primeiro_registro' => [],
        'registros' => 0,
        'registros_lista' => [],
        'site_receipt' => 'https://exemplo/improbidade.pdf',
    ]]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['nada_consta'])->toBeTrue();
    expect($bloco['total_registros'])->toBe(0);
    expect($bloco['comprovante'])->toBe('https://exemplo/improbidade.pdf');
});

it('conta pelo contador da origem, não pelo tamanho da relação', function () {
    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [[
        'certidao_negativa' => false,
        'certidao_positiva' => true,
        'registros' => 3,
        'registros_lista' => [
            ['cpf_cnpj' => '592.023.436-91', 'nome' => 'FULANO DE TAL',
                'processo' => '0001234-56.2020.8.26.0100', 'condenacao' => 'Ato de improbidade — art. 11'],
        ],
    ]]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('Positiva');
    expect($bloco['nada_consta'])->toBeFalse();
    // A origem diz 3; a relação trouxe 1. O total é o da ORIGEM.
    expect($bloco['total_registros'])->toBe(3);
    expect($bloco['registros'][0])->toBe([
        'cpf_cnpj' => '592.023.436-91',
        'nome' => 'FULANO DE TAL',
        'processo' => '0001234-56.2020.8.26.0100',
        'condenacao' => 'Ato de improbidade — art. 11',
    ]);
});

it('200 sem contador e sem relação NÃO absolve', function () {
    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [['outra_coisa' => 'x']]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('INDETERMINADO');
    expect($bloco['nada_consta'] ?? null)->not->toBeTrue();
});

it('certidao_negativa false com relação vazia é resposta, não ausência', function () {
    // Presença, não valor: `false` é a origem respondendo, e o contador confirma.
    $bloco = (new ImprobidadeFonte)->normalizar(['data' => [[
        'certidao_negativa' => false,
        'registros' => 0,
    ]]], 'sucesso')['improbidade'];

    expect($bloco['status'])->toBe('Negativa');
    expect($bloco['total_registros'])->toBe(0);
});
