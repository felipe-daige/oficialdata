<?php

use Illuminate\Support\Facades\Blade;

/**
 * Logo de tribunal no tema escuro: o retrofit do `dark-theme.css` casa SUBSTRING de `style=` e
 * troca `background:#fff` por cinza escuro. A placa branca da marca é deliberada (o raster traz
 * canvas branco), então o componente não pode escrever o branco literal.
 */
it('a placa do logo não é pega pelo retrofit de fundo branco do tema escuro', function () {
    $html = Blade::render('<x-logo-tribunal sigla="TJSP" />');

    expect($html)->toContain('data-logo-tribunal="TJSP"')
        ->toContain('background:var(--logo-fundo)')
        ->not->toMatch('/background(-color)?:\s*#fff/i');
});

it('o tema escuro dá à placa do logo o mesmo relevo da marca no catálogo', function () {
    $css = file_get_contents(resource_path('css/dark-theme.css'));

    expect($css)->toContain('[data-theme="dark"] [data-logo-tribunal]');
});
