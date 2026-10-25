<?php

/**
 * Adoção do cartão único — uma asserção por destino migrado.
 *
 * Existe porque a divergência anterior voltou em silêncio: `progresso-tempo` foi adotada por 7
 * telas e todo o resto divergiu sem que nada ficasse vermelho. Este arquivo é a trava.
 *
 * Spec: docs/plataforma/design-system/progresso-card.md
 */
it('consulta/lote usa a Rede Oficial aprovada', function () {
    $view = file_get_contents(resource_path('views/autenticado/consulta/lote.blade.php'));

    expect($view)->toContain('partials._rede-oficial');
    expect($view)->not->toContain('id="consulta-lote-progresso-card"');
    // Barra à mão é o defeito que a spec veio matar.
    expect($view)->not->toContain('background-color: #1f2937; width:');
});

it('as duas telas de resultado do clearance usam o cartao unico', function () {
    foreach (['buscar-resultado', 'notas-resultado'] as $tela) {
        $view = file_get_contents(resource_path('views/autenticado/clearance/'.$tela.'.blade.php'));

        expect($view)->toContain('<x-progresso-card');
        expect($view)->not->toContain('id="clearance-resultado-progresso"');
        // O cronômetro é do cartão agora — a partial velha sai de cena.
        expect($view)->not->toContain('partials.progresso-tempo');
    }
});

it('as duas telas de detalhe de importacao usam o cartao unico', function () {
    foreach ([['efd-detalhes', 'efd-progresso'], ['xml-detalhes', 'xml-progresso']] as [$tela, $prefixo]) {
        $view = file_get_contents(resource_path('views/autenticado/importacao/'.$tela.'.blade.php'));

        expect($view)->toContain('<x-progresso-card');
        expect($view)->toContain('prefixo="'.$prefixo.'"');
        expect($view)->not->toContain('id="'.$prefixo.'-bar"');
        expect($view)->not->toContain('partials.progresso-tempo');
    }
});

it('a tela de upload de XML usa o cartao unico, sem ids globais', function () {
    $view = file_get_contents(resource_path('views/autenticado/importacao/xml.blade.php'));

    expect($view)->toContain('<x-progresso-card');
    // Ids sem prefixo são a razão de esta tela ter divergido mais que as outras: `barra-progresso`
    // é global, e `progresso-mensagem` era dividido com consulta/nova.blade.php.
    expect($view)->not->toContain('id="barra-progresso"');
    expect($view)->not->toContain('id="progresso-icon"');
    expect($view)->not->toContain('id="progresso-mensagem"');
});

it('o canvas da investigacao nao tem mais CSS de progresso proprio', function () {
    $view = file_get_contents(resource_path('views/autenticado/investigacao/canvas.blade.php'));

    // O molde tem de estar na página: é dele que o painel de execução clona o cartão.
    expect($view)->toContain('<x-progresso-card-molde');
    // ~87 linhas de CSS próprio para o mesmo objeto que o design system já resolve.
    expect($view)->not->toContain('.inv-progresso');
});

it('o investigacao.js nao monta markup de progresso por concatenacao', function () {
    $js = file_get_contents(public_path('js/investigacao.js'));

    expect($js)->toContain('ProgressoCard.montar');
    // Markup em duas fontes divergiria, e o primeiro a divergir seria um id de que o módulo depende.
    expect($js)->not->toContain('<div class="inv-progresso');
});

it('a vigilancia mostra a espera em vez de recarregar em silencio', function () {
    $view = file_get_contents(resource_path('views/autenticado/processos/vigilancia.blade.php'));
    $js = file_get_contents(public_path('js/vigilancia.js'));

    expect($view)->toContain('<x-processos.acompanhamento-molde');
    expect($js)->toContain('ProcessosAcompanhamento.montar');
    // O reload cego era o que fazia o usuário cair numa lista de acervos vazios sem explicação.
    expect($view.$js)->not->toContain('window.location.reload();');
});

it('as duas tentativas anteriores de unificar espera nao existem mais', function () {
    expect(file_exists(resource_path('views/autenticado/partials/progresso-tempo.blade.php')))->toBeFalse()
        ->and(file_exists(public_path('js/progresso-automacao.js')))->toBeFalse();

    $layout = file_get_contents(resource_path('views/autenticado/layouts/app.blade.php'));
    expect($layout)->not->toContain('progresso-automacao.js');
});

it('nenhuma view ainda inclui a partial do cronometro', function () {
    $achados = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views')));
    foreach ($it as $arquivo) {
        if ($arquivo->isFile() && str_ends_with($arquivo->getFilename(), '.blade.php')
            && str_contains(file_get_contents($arquivo->getPathname()), 'partials.progresso-tempo')) {
            $achados[] = $arquivo->getPathname();
        }
    }

    expect($achados)->toBe([]);
});
