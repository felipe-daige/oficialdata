<?php

use Illuminate\Support\Facades\Blade;

// Componente DS do card retrátil de certidões/fontes (padrão /app/participante):
// colapsado por padrão, badge visível no header, toggle onclick inline (cache-robusto).

test('card retratil renderiza header com titulo, badge e corpo oculto', function () {
    $html = Blade::render(<<<'BLADE'
        <x-card-retratil titulo="CND Federal" acento="#047857">
            <x-slot:badges>
                <span class="badge-teste">OK</span>
            </x-slot:badges>
            <p>Corpo da certidão</p>
        </x-card-retratil>
    BLADE);

    expect($html)
        ->toContain('CND Federal')
        ->toContain('badge-teste')
        ->toContain('Corpo da certidão')
        ->toContain('aria-expanded="false"')
        ->toContain('detalhe-chevron')
        ->toContain('Ver detalhes')
        ->toContain('border-left: 3px solid #047857');

    // Corpo começa colapsado (hidden) e o toggle é onclick inline, sem depender de JS-file.
    expect($html)->toMatch('/<div id="[^"]+" class="hidden/');
    expect($html)->toContain('onclick=');

    // A seta é o indicador de ESTADO: o onclick precisa girá-la, não só trocar o rótulo.
    // Sem esta asserção a seta pode voltar a virar enfeite (ou sumir) sem nada acusar.
    expect($html)->toContain("querySelector('.detalhe-chevron')");
    expect($html)->toContain("rotate(90deg)");

    // O rótulo não pode sumir no celular: ação importante só no ícone é proibida pelo DS.
    expect($html)->not->toContain('hidden sm:inline');
});

test('card retratil aberto ja nasce com rotulo e seta no estado certo', function () {
    $html = Blade::render(<<<'BLADE'
        <x-card-retratil titulo="Aberto" :aberto="true"><p>Conteúdo</p></x-card-retratil>
    BLADE);

    expect($html)
        ->toContain('aria-expanded="true"')
        ->toContain('Ocultar detalhes')
        ->toContain('transform: rotate(90deg)')
        ->not->toMatch('/<div id="[^"]+" class="hidden/');
});

// O card retrátil existe em quatro lugares: este componente e três cópias montadas em JS, que
// só existem porque o conteúdo delas chega por fetch e não passa pelo Blade. O vocabulário
// divergiu uma vez (7361effd trocou "Ver tudo" por "Ver detalhes" e removeu a seta só aqui) e
// ninguém percebeu por quatro testes vermelhos. Esta asserção é o que mantém as quatro juntas.
test('as copias em JS do card retratil seguem o mesmo contrato do componente', function () {
    $copias = [
        'resources/views/autenticado/alertas/central.blade.php',
        'resources/views/autenticado/monitoramento/historico.blade.php',
        'public/js/consulta-fontes.js',
    ];

    // `toContain` do Pest aceita VÁRIOS needles: passar uma mensagem como 2º argumento vira
    // outra busca, e o teste falha dizendo que o arquivo não contém a própria mensagem.
    // Por isso as violações são acumuladas e conferidas de uma vez, com o caminho junto.
    $violacoes = [];

    foreach ($copias as $caminho) {
        $fonte = file_get_contents(base_path($caminho));

        foreach (['data-toggle-ver' => 'sem o gancho do rótulo',
                  'detalhe-chevron' => 'sem a seta de estado',
                  'Ver detalhes' => 'sem o verbo do contrato'] as $agulha => $porque) {
            if (! str_contains($fonte, $agulha)) {
                $violacoes[] = "$caminho: $porque ($agulha)";
            }
        }

        if (str_contains($fonte, 'Ver tudo')) {
            $violacoes[] = "$caminho: vocabulário antigo do toggle (Ver tudo)";
        }
    }

    expect($violacoes)->toBe([]);
});

test('card retratil aceita subheader e funciona sem acento', function () {
    $html = Blade::render(<<<'BLADE'
        <x-card-retratil titulo="Dados cadastrais">
            <x-slot:subheader>
                <span>Razão Social Ltda</span>
            </x-slot:subheader>
            <dl>Itens</dl>
        </x-card-retratil>
    BLADE);

    expect($html)
        ->toContain('Dados cadastrais')
        ->toContain('Razão Social Ltda')
        ->not->toContain('border-left: 3px solid');
});

test('cards retrateis na mesma pagina tem ids unicos', function () {
    $html = Blade::render(<<<'BLADE'
        <x-card-retratil titulo="A"><p>1</p></x-card-retratil>
        <x-card-retratil titulo="B"><p>2</p></x-card-retratil>
    BLADE);

    preg_match_all('/aria-controls="([^"]+)"/', $html, $m);
    expect($m[1])->toHaveCount(2);
    expect($m[1][0])->not->toBe($m[1][1]);
});
