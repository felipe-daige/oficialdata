<?php

use Illuminate\Support\Facades\Blade;

// `x-cockpit.secao` é o wrapper dos blocos do perfil. Ganhou colapso para o perfil deixar de
// empilhar sete cartões de peso idêntico. O toggle segue o MESMO contrato do `x-card-retratil`
// (rótulo com verbo, seta `.detalhe-chevron` girando, onclick inline) — dois vocabulários de
// colapso na mesma tela ensinariam o usuário a desconfiar dos dois.

test('secao sem retratil renderiza igual ao que sempre renderizou', function () {
    $html = Blade::render(<<<'BLADE'
        <x-cockpit.secao titulo="Dados Cadastrais" subtitulo="Da Receita" :contagem="8">
            <p>corpo</p>
        </x-cockpit.secao>
    BLADE);

    expect($html)
        ->toContain('Dados Cadastrais')
        ->toContain('Da Receita')
        ->toContain('corpo')
        ->toContain('data-cockpit-secao')
        // Sem `retratil` não existe botão, nem seta, nem corpo escondido.
        ->not->toContain('detalhe-chevron')
        ->not->toContain('aria-expanded')
        ->not->toContain('Ver detalhes');
});

test('secao retratil fechada segue o contrato de toggle do design system', function () {
    $html = Blade::render(<<<'BLADE'
        <x-cockpit.secao titulo="Notas Fiscais" :contagem="1204" :retratil="true">
            <p>corpo</p>
        </x-cockpit.secao>
    BLADE);

    expect($html)
        ->toContain('Notas Fiscais')
        ->toContain('1204')
        // Conteúdo continua no HTML: fechado é diferente de ausente.
        ->toContain('corpo')
        ->toContain('aria-expanded="false"')
        ->toContain('detalhe-chevron')
        ->toContain('Ver detalhes')
        ->toContain('onclick=')
        // A seta diz o ESTADO — o onclick precisa girá-la, não só trocar o rótulo.
        ->toContain("querySelector('.detalhe-chevron')")
        ->toContain('rotate(90deg)')
        // Rótulo some no celular = ação só no ícone, proibido pelo DS.
        ->not->toContain('hidden sm:inline');

    expect($html)->toMatch('/<div id="[^"]+" class="hidden/');
});

test('secao retratil aberta nasce com rotulo e seta no estado certo', function () {
    $html = Blade::render(<<<'BLADE'
        <x-cockpit.secao titulo="Certidões" :retratil="true" :aberto="true">
            <p>corpo</p>
        </x-cockpit.secao>
    BLADE);

    expect($html)
        ->toContain('aria-expanded="true"')
        ->toContain('Ocultar detalhes')
        ->toContain('transform: rotate(90deg)')
        ->not->toMatch('/<div id="[^"]+" class="hidden/');
});

test('secao retratil mantem o slot de acao no cabecalho', function () {
    $html = Blade::render(<<<'BLADE'
        <x-cockpit.secao titulo="Score" :retratil="true">
            <x-slot:acao><span class="acao-teste">Atualizado hoje</span></x-slot:acao>
            <p>corpo</p>
        </x-cockpit.secao>
    BLADE);

    expect($html)->toContain('acao-teste')->toContain('Atualizado hoje');
});
