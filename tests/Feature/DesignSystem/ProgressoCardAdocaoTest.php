<?php

/**
 * Adoção do cartão único — uma asserção por destino migrado.
 *
 * Existe porque a divergência anterior voltou em silêncio: `progresso-tempo` foi adotada por 7
 * telas e todo o resto divergiu sem que nada ficasse vermelho. Este arquivo é a trava.
 *
 * Spec: docs/plataforma/design-system/progresso-card.md
 */
it('consulta/lote usa o cartao unico e nao um card proprio', function () {
    $view = file_get_contents(resource_path('views/autenticado/consulta/lote.blade.php'));

    expect($view)->toContain('<x-progresso-card');
    expect($view)->not->toContain('id="consulta-lote-progresso-card"');
    // Barra à mão é o defeito que a spec veio matar.
    expect($view)->not->toContain('background-color: #1f2937; width:');
});
