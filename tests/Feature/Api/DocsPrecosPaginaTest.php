<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

/*
 * Página pública de preços e desconto por volume (Felipe, 07/12/2026: "deixar bem claro isso na
 * documentação"). Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
uses(RefreshDatabase::class);

it('a página /precos-por-volume explica as duas escadas com números da config e exemplos', function () {
    $html = $this->get('https://api.oficialdata.com.br/precos-por-volume')->assertOk()->getContent();
    $visivel = preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html))));

    expect($visivel)->toContain('Preços e desconto por volume')
        ->toContain('Padrão')->toContain('Volume')->toContain('Atacado')
        ->toContain('R$ 29,90')->toContain('R$ 14,90')->toContain('R$ 4,90')->toContain('R$ 11,90')
        ->toContain('R$ 0,33')->toContain('R$ 0,19')->toContain('R$ 0,66')->toContain('R$ 0,39')
        ->toContain('R$ 1.140,00')->toContain('R$ 2.060,00')
        ->toContain('consultas de R$ 0,33')->toContain('consultas de R$ 0,66')
        ->toContain('Recomeça no dia 1º')->toContain('volume_mensal')
        ->not->toContain('Integrador')->not->toContain('Assinante')->not->toContain('revenda')->not->toContain('—');
});

it('/docs/precos não existe: a página mora em /precos-por-volume', function () {
    $this->get('https://api.oficialdata.com.br/docs/precos')->assertNotFound();
});

it('o guia web aponta para a página de preços e não fala em Integrador', function () {
    $html = $this->get('https://api.oficialdata.com.br/guia')->assertOk()->getContent();
    $visivel = strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));

    expect($html)->toContain('/precos-por-volume')
        ->and($visivel)->not->toContain('Integrador')->not->toContain('assinante');
});

it('a tabela de preços em PDF traz as faixas', function () {
    $dados = app(\App\Http\Controllers\Api\DocsController::class)->dadosPrecosPdf();
    $html = view('api_docs.precos-pdf', $dados)->render();
    $texto = strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));

    expect($texto)->toContain('Padrão')->toContain('Volume')->toContain('Atacado')->toContain('R$ 4,90')
        ->not->toContain('Integrador');
});

/** Uma fonte só para as três tabelas do cartório (Felipe, 08/12/2026): página, guia web e PDF. */
it('as tabelas de cartório mostram os três tipos, sem lista escrita à mão', function () {
    $limpo = fn (string $html) => preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html))));
    $pagina = $limpo($this->get('https://api.oficialdata.com.br/precos-por-volume')->assertOk()->getContent());
    $guia = $limpo($this->get('https://api.oficialdata.com.br/guia')->assertOk()->getContent());
    $pdf = $limpo(view('api_docs.precos-pdf', app(\App\Http\Controllers\Api\DocsController::class)->dadosPrecosPdf())->render());

    foreach ([$pagina, $guia, $pdf] as $texto) {
        expect($texto)->toContain('Pesquisas e visualização')->toContain('Certidões')->toContain('Cadeia dominial e protocolo')
            ->toContain('Visualização de Matrícula');
    }
    expect($pagina)->not->toContain('seguem a linha da Pesquisa Prévia');
});
