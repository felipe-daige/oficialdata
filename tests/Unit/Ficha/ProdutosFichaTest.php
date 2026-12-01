<?php

use App\Support\Ficha\ProdutosFicha;

it('tem os seis produtos na ordem da spec', function () {
    expect(array_column(ProdutosFicha::todos(), 'slug'))->toBe([
        'posso-comprar', 'kit-da-escritura', 'posso-alugar', 'pronto-para-anunciar', 'imoveis-da-pessoa', 'vigia-ate-a-escritura',
    ]);
});

it('marca disponível só o que o motor entrega hoje', function () {
    $disponiveis = array_values(array_filter(ProdutosFicha::todos(), fn ($p) => $p['disponivel']));

    expect(array_column($disponiveis, 'slug'))->toBe(['posso-comprar', 'imoveis-da-pessoa']);
});

it('cada produto tem nome, pergunta, prazo e de 2 a 4 itens', function () {
    foreach (ProdutosFicha::todos() as $p) {
        expect($p['nome'])->not->toBe('')
            ->and($p['pergunta'])->toEndWith('?')
            ->and($p['prazo'])->not->toBe('')
            ->and(count($p['recebe']))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(4);
    }
});

it('busca por slug e devolve null para desconhecido', function () {
    expect(ProdutosFicha::buscar('posso-alugar')['nome'])->toBe('Posso alugar?')
        ->and(ProdutosFicha::buscar('leilao'))->toBeNull();
});

it('tem quatro certidões avulsas', function () {
    expect(array_column(ProdutosFicha::certidoes(), 'nome'))->toBe([
        'Matrícula do imóvel', 'Certidão de inteiro teor', 'Quem foi dono antes', 'Certidão de IPTU',
    ]);
});

it('nenhum texto tem travessão nem cita leilão', function () {
    $texto = json_encode([ProdutosFicha::todos(), ProdutosFicha::certidoes()], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('—')->not->toContain('eilão');
});
