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

    $this->get('/inicio')
        ->assertOk()
        ->assertSee('Consulte uma vez.', false)
        ->assertSee('Acompanhe o que muda.', false)
        ->assertSee('170+ fontes no catálogo')
        ->assertSee('CPF e CNPJ')
        ->assertSee('Movimentação nova')
        ->assertDontSee('grupos de informação')
        ->assertDontSee('operações em uma plataforma')
        ->assertSee('data-live', false)
        ->assertSee('Do resultado ao dossiê.')
        ->assertSee('Demonstração')
        ->assertSee('Relatório pronto')
        ->assertDontSee('data-deck-toggle', false)
        ->assertSee('Certidão perto de vencer')
        ->assertSee('Nova ação contra a parte')
        ->assertSee('data-live-achados>3', false)
        ->assertDontSee('od-target-dossier', false)
        ->assertDontSee('Motivos do alerta', false);

});

it('apresenta a camada operacional para contadores e advogados sem se vender como ERP genérico', function () {
    $this->get('/inicio')
        ->assertOk()
        ->assertSee('Uma conta para a rotina inteira.')
        ->assertSee('Contabilidade')
        ->assertSee('Advocacia')
        ->assertSee('Rotina do escritório')
        ->assertSee('Clientes, tarefas, conversas da equipe, agenda e arquivos.')
        ->assertSee('Relatórios e dossiês')
        ->assertSee('Preciso ser advogado para usar?')
        ->assertDontSee('ERP completo')
        ->assertSee('Em desenvolvimento');
});
