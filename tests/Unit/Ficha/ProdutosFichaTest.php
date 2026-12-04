<?php

use App\Support\Ficha\ProdutosFicha;

uses(Tests\TestCase::class);

it('tem os seis produtos na ordem da spec', function () {
    expect(array_column(ProdutosFicha::todos(), 'slug'))->toBe([
        'posso-comprar', 'kit-da-escritura', 'posso-alugar', 'pronto-para-anunciar', 'imoveis-da-pessoa', 'vigia-ate-a-escritura',
    ]);
});

it('marca disponível só o que o motor entrega hoje', function () {
    $disponiveis = array_values(array_filter(ProdutosFicha::todos(), fn ($p) => $p['disponivel']));

    expect(array_column($disponiveis, 'slug'))->toBe(['posso-comprar', 'pronto-para-anunciar', 'imoveis-da-pessoa']);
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
        'Matrícula do imóvel', 'Certidão de inteiro teor', 'Pesquisa prévia de imóveis', 'Quem foi dono antes',
    ]);
});

it('nenhum texto tem travessão nem cita leilão', function () {
    $texto = json_encode([ProdutosFicha::todos(), ProdutosFicha::certidoes()], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('—')->not->toContain('eilão');
});

it('não promete prazo que ninguém mediu nem aceitação sem fonte', function () {
    $texto = json_encode([ProdutosFicha::todos(), ProdutosFicha::certidoes()], JSON_UNESCAPED_UNICODE);

    expect($texto)->not->toContain('mesmo dia')->not->toContain('aceita em');
});

it('a pesquisa de imóveis é indício e nunca afirma propriedade', function () {
    $p = ProdutosFicha::buscar('imoveis-da-pessoa');
    $texto = json_encode($p, JSON_UNESCAPED_UNICODE);

    expect($texto)->toContain('indício')->not->toContain('em nome da pessoa')->not->toContain('tem imóvel');
});
