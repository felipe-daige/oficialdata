<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;

/**
 * As fontes de cobertura PARCIAL têm de dizer até onde alcançam ANTES do pagamento — regra do
 * levantamento em docs/verticais/advocacia/backlog-cobertura-vitrine.md. Aqui ficam as que resolvem numa
 * frase (chip + tooltip); as que são LISTA têm painel e teste próprios (`CeatTrtFonteCoberturaTest`,
 * `CoberturaOnrTest`).
 *
 * O teste guarda a DECLARAÇÃO, não a redação: rótulo curto o bastante para caber no rodapé do card
 * e peso alto o bastante para ganhar o slot de quem só descreve o resultado. Sem o peso, a nota de
 * cobertura era empurrada para o "+N" pela primeira especificidade declarada antes dela.
 */
$restricaoSimples = [
    'jucesp_completa', 'jucesp_nire_socio',
    'pref_sp_divida_ativa', 'pref_sp_cadin', 'pref_sp_ccm', 'pge_sp_divida_ativa',
    'mp_sp_inquerito_civil',
    'certidao_tjms', 'certidao_trf3',
    'falencias', 'mandado_prisao', 'cnj_seeu_processos',
    'tse_processos', 'trf2_processos', 'trf5_processos',
];

it('declara a restrição de alcance na vitrine', function (string $chave) {
    $chips = collect(app(CatalogoFontesAvulsas::class)->especificidades($chave));

    $cobertura = $chips->firstWhere('peso', CatalogoFontesAvulsas::PESO_REQUISITO);

    expect($cobertura)->not->toBeNull("{$chave} não declara chip de cobertura")
        // ~20 chars é o que cabe no rodapé do card sem virar reticências — medido no navegador
        // em 1280 e 390. Acima disso o rótulo aparece cortado, que informa menos que nada.
        ->and(mb_strlen($cobertura['rotulo']))->toBeLessThanOrEqual(20)
        // A frase inteira é reaproveitada no resultado pós-compra, onde não há tooltip nem painel:
        // precisa se sustentar sozinha, não ser o rótulo repetido.
        ->and(mb_strlen($cobertura['texto']))->toBeGreaterThan(mb_strlen($cobertura['rotulo']) * 3);
})->with($restricaoSimples);

it('nenhuma fonte do catálogo fica com chip que não cabe no card', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $longos = [];

    foreach ((array) config('advocacia.grupos', []) as $grupo) {
        foreach ((array) ($grupo['fontes'] ?? []) as $chave) {
            foreach ($catalogo->especificidades($chave) as $chip) {
                if (mb_strlen($chip['rotulo']) > 20) {
                    $longos[] = $chave.': '.$chip['rotulo'];
                }
            }
        }
    }

    expect($longos)->toBe([]);
});

it('o rótulo CALCULADO do botão de cobertura do ONR também cabe no card', function () {
    // O chip do ONR não usa o rótulo do config: a vitrine troca por um número vivo do snapshot
    // (`$coberturaModais[...]['rotulo']` em fontes.blade.php). O teto de 20 chars vale para o que
    // é RENDERIZADO — e este é justamente o rótulo que muda sozinho a cada remedição.
    $resumo = \App\Services\Consultas\Cartorio\CoberturaOnr::resumo();

    foreach (['matricula', 'certidao'] as $servico) {
        $rotulo = number_format($resumo[$servico]['municipios'], 0, ',', '.').' municípios';

        expect(mb_strlen($rotulo))->toBeLessThanOrEqual(20);
    }
});

it('o chip da CND Municipal abre painel e o rótulo calculado cabe no card', function () {
    // O chip só vira BOTÃO se a especificidade declarar `modal` — sem ele o rodapé desenha o
    // rótulo como tooltip, e a pergunta que traz o comprador até aqui ("a minha cidade entra?")
    // fica sem resposta clicável. Era um `@if` hardcoded no blade até 2026-08-27.
    $chips = collect(config('advocacia.catalogo_fontes.cnd_municipal.especificidades'));

    expect($chips->pluck('modal')->filter()->all())->toContain('cnd_municipal');

    // Rótulo RENDERIZADO é a contagem viva dos DOIS caminhos de execução (`$coberturaModais` em
    // `_catalogo-fontes`), não o 'Cobertura parcial' do config — e é ele que precisa caber nos 20
    // chars do rodapé. Com 4 dígitos ainda cabe ("1.234 mun." = 10).
    $total = \App\Services\Consultas\Cobertura\CoberturaCndMunicipal::resumo()['municipios'];
    $rotulo = number_format($total, 0, ',', '.').' mun.';

    expect(mb_strlen($rotulo))->toBeLessThanOrEqual(20);

    // 🔴 A `cnd_municipal_direta` não pode voltar à prateleira: ela é caminho de execução da
    // `cnd_municipal`, e dois cards com o mesmo nome foi exatamente o que se desfez aqui.
    $naVitrine = collect(config('advocacia.grupos'))->flatMap(fn ($g) => $g['fontes'] ?? []);

    expect($naVitrine)->not->toContain('cnd_municipal_direta');
});
