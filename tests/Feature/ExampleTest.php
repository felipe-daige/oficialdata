<?php

test('the application returns a successful response', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});

it('apresenta consulta e monitoramento com demonstração acessível na página inicial', function () {
    cache()->forget('landing_resumo_fontes_v2');

    $grupos = \App\Support\Landing\ResumoFontesPublicas::porGrupo();
    $totalCatalogo = \App\Support\Landing\ResumoFontesPublicas::totalCatalogo();

    expect($totalCatalogo)
        ->toBe(array_sum(array_column($grupos, 'total')))
        ->toBeGreaterThanOrEqual(\App\Support\Landing\ResumoFontesPublicas::totalDisponivel());

    // Home "Investigação" (09/12/2026): topo com a rede de exemplo, sem órbita.
    $this->get('/')
        ->assertOk()
        ->assertSee('data-home-topo', false)
        ->assertSeeText('Quem você quer investigar?')
        ->assertSee('O que você descobre')
        ->assertSee('Comece com um nome, CPF ou CNPJ.')
        ->assertDontSee('data-home-orbita', false)
        ->assertDontSee('data-deck-toggle', false)
        ->assertDontSee('od-target-dossier', false)
        ->assertDontSee('Motivos do alerta', false);

});

it('apresenta a camada operacional para contadores e advogados sem se vender como ERP genérico', function () {
    // Desde 09/12/2026 o bloco é a faixa "Feita para quem precisa decidir"; as ferramentas moram no rodapé.
    $this->get('/')
        ->assertOk()
        ->assertSeeTextInOrder(['Feita para quem', 'precisa decidir'])
        ->assertDontSee('É contador?')
        ->assertDontSee('>Contabilidade</a>', false)
        ->assertSee('Advocacia')
        ->assertSee('Rotina do escritório')
        ->assertSee('Relatórios e dossiês')
        ->assertSee('Preciso ser advogado para usar?')
        ->assertDontSee('ERP completo');
});
