<?php

test('the application returns a successful response', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});

it('apresenta consulta e monitoramento com radar acessível na página inicial', function () {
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
        ->assertSee(number_format($totalCatalogo, 0, ',', '.'))
        ->assertSee('fontes mapeadas no catálogo')
        ->assertSee('CPF + CNPJ')
        ->assertSee('pessoas e empresas no mesmo fluxo')
        ->assertSee('Monitoramento')
        ->assertSee('mudanças relevantes viram alertas')
        ->assertDontSee('grupos de informação')
        ->assertDontSee('operações em uma plataforma')
        ->assertSee('od-hero__radar-contact--critical', false)
        ->assertSee('data-feature-deck', false)
        ->assertSee('Dossiê operacional')
        ->assertSee('Mudanças que chegam à equipe')
        ->assertSee('Dossiê pronto para decisão')
        ->assertSee('Crédito IBS/CBS em risco')
        ->assertSee('não é apuração nem garantia de aproveitamento', false)
        ->assertDontSee('data-deck-toggle', false)
        ->assertSee('01 / CONSULTA OFICIAL', false)
        ->assertSee('od-target-scan__contact--attention', false)
        ->assertSee('od-target-scan__contact--critical', false)
        ->assertSee('od-target-alert--attention', false)
        ->assertSee('od-target-alert--critical', false)
        ->assertSee('Certidão fora da validade')
        ->assertSee('Movimentação processual recente')
        ->assertSee('5 regulares')
        ->assertSee('2 alertas')
        ->assertDontSee('od-target-dossier', false)
        ->assertDontSee('Motivos do alerta', false);

    $css = file_get_contents(resource_path('css/public-site.css'));
    $core = substr($css, strpos($css, '.od-cap--core {'), 220);

    expect($css)
        ->toContain('@keyframes od-card-alert-attention')
        ->toContain('@keyframes od-card-alert-critical')
        ->toContain('prefers-reduced-motion: reduce')
        ->not->toContain('od-target-dossier')
        ->and($core)
        ->toContain('min-height: 390px')
        ->not->toContain('min-height: 590px');
});

it('apresenta a camada operacional para contadores e advogados sem se vender como ERP genérico', function () {
    $this->get('/inicio')
        ->assertOk()
        ->assertSee('O dado oficial entra. A operação continua dentro da plataforma.', false)
        ->assertSee('Painel da carteira fiscal')
        ->assertSee('Clientes + participantes')
        ->assertSee('Painel do contencioso')
        ->assertSee('Prazos + audiências')
        ->assertSee('Carteira e contexto')
        ->assertSee('Equipe e controle')
        ->assertSee('Arquivos e relatórios')
        ->assertSee('A OficialData é apenas uma plataforma de consultas?')
        ->assertDontSee('ERP completo')
        ->assertSee('data-deck-pause', false);

    expect(file_get_contents(public_path('js/inicio.js')))
        ->toContain('userPaused = true')
        ->toContain("deck.addEventListener('mouseenter'")
        ->toContain("deck.addEventListener('focusin'")
        ->toContain("pauseControl.setAttribute('aria-pressed'");

    expect(file_get_contents(resource_path('css/public-site.css')))
        ->toContain('.od-workspace-grid')
        ->toContain(".od-feature-deck[data-deck-motion='auto']");
});
