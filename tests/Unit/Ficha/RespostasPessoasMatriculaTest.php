<?php

use App\Support\Ficha\PaginaFicha;

uses(Tests\TestCase::class);

/* As respostas do site dizem o que os relatórios fazem desde 14/12/2026: quem a matrícula mostra é consultado sem custo. */

function respostaDaFicha(string $slug, string $pergunta): string
{
    return (string) (collect(PaginaFicha::de($slug)['faq'])->firstWhere(0, $pergunta)[1] ?? '');
}

it('Posso comprar?: com mais de um dono, a resposta diz que os outros e o cônjuge também são consultados, até 3, sem custo', function () {
    $r = respostaDaFicha('posso-comprar', 'E se o imóvel tiver mais de um dono?');

    expect($r)->toContain('outros donos')->toContain('cônjuge')->toContain('até 3')->toContain('sem custo')->toContain('assinatura de todos')
        ->not->toContain('confere um vendedor')->not->toContain('—');
});

it('Kit: o cônjuge que a matrícula mostra com CPF entra sem custo; pagar por ele só quando ela não mostra ou falta a data de nascimento', function () {
    $r = respostaDaFicha('kit-da-escritura', 'E o cônjuge do vendedor?');

    expect($r)->toContain('sem custo')->toContain('com CPF')->toContain('data de nascimento')->toContain('R$ 29')->not->toContain('—');
});
