<?php

use App\Services\Djen\DjenTexto;

it('tira HTML, decodifica entidades e colapsa espaços', function () {
    expect(DjenTexto::limpar("<p>Intima&ccedil;&atilde;o</p>\n<b>prazo</b>  de 15 dias"))
        ->toBe('Intimação prazo de 15 dias');
});

it('corta no teto', function () {
    expect(mb_strlen(DjenTexto::limpar(str_repeat('a', 30000))))->toBe(DjenTexto::TETO);
});

it('nulo vira vazio', fn () => expect(DjenTexto::limpar(null))->toBe(''));
