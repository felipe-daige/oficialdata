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

    // Home reorganizada em 05/12/2026 (formulário e catálogo de consultas na própria página): o
    // selo "300+ fontes no catálogo" e os cartões de alerta da demonstração saíram.
    $this->get('/inicio')
        ->assertOk()
        ->assertSee('Consulte uma vez.', false)
        ->assertSee('Acompanhe o que muda.', false)
        ->assertSee('CPF e CNPJ')
        ->assertDontSee('grupos de informação')
        ->assertDontSee('operações em uma plataforma')
        ->assertSee('data-home-orbita', false)
        ->assertSee('Sua análise')
        ->assertSee('Catálogo de consultas')
        ->assertDontSee('data-deck-toggle', false)
        ->assertDontSee('od-target-dossier', false)
        ->assertDontSee('Motivos do alerta', false);

});

it('apresenta a camada operacional para contadores e advogados sem se vender como ERP genérico', function () {
    // Desde 05/12/2026 o bloco é "Para quem a OficialData foi feita?" com as ferramentas do dia a dia.
    $this->get('/inicio')
        ->assertOk()
        ->assertSee('Para quem a OficialData foi feita?')
        ->assertSee('Contabilidade')
        ->assertSee('Advocacia')
        ->assertSee('Ferramentas para o dia a dia')
        ->assertSee('Rotina do escritório')
        ->assertSee('Relatórios e dossiês')
        ->assertSee('Preciso ser advogado para usar?')
        ->assertDontSee('ERP completo');
});
