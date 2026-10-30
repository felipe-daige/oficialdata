<?php

/**
 * Invariante de privacidade da base de tracking: nenhuma chamada a terceiro sai carregando
 * documento (CPF, CNPJ, chave DF-e), nem no endereço, nem no título, nem na REFERÊNCIA.
 *
 * As páginas de `/consulta/{cnpj}` são públicas e indexadas de propósito — o que não pode vazar é
 * o VÍNCULO entre um visitante e quem ele consultou, que é o que o provedor guardaria num perfil.
 *
 * Os dois provedores exigem remédios diferentes, e é por isso que há duas famílias de asserção:
 *  - gtag aceita endereço nosso (`page_location`, `page_title`, `page_referrer`) → reescreve-se;
 *  - o Meta Pixel lê `location.href` e `document.referrer` sozinho e não tem parâmetro para
 *    substituir nenhum dos dois → a única saída é não chamar, e a guarda tem de estar nas DUAS
 *    portas (a carga do pixel e cada disparo de evento).
 *
 * Medido no navegador em 2026-10-30, com pixel de teste: sem a guarda, o CNPJ sai no `dl` na
 * página da consulta e no `rl` na página seguinte; com ela, nenhuma das duas chama o Meta.
 */
function trackingBaseHtml(array $extra = []): string
{
    config(array_merge([
        'tracking.enabled' => true,
        'tracking.meta_pixel_id' => '1234567890',
        'tracking.ga4_id' => 'G-TESTE123',
        'tracking.google_ads_id' => 'AW-555',
    ], $extra));

    return view('partials.tracking-base')->render();
}

it('manda ao gtag o endereço, o título E a referência sem documento', function () {
    $html = trackingBaseHtml();

    expect($html)
        ->toContain('page_location: enderecoAnonimo()')
        ->toContain('page_title: tituloAnonimo()')
        // Sem esta linha o gtag lê `document.referrer` cru, e um clique de /consulta/{cnpj} para
        // qualquer outra página entrega o CNPJ ali — desfazendo a máscara das duas de cima.
        ->toContain('pagina.page_referrer = semDocumento(document.referrer)');
});

it('não deixa o pixel do Meta subir em página de documento nem vindo de uma', function () {
    $html = trackingBaseHtml();

    // Porta 1: a carga do pixel, que é o PageView — o vazamento de volume.
    expect($html)->toContain('if (!cfg.metaPixelId || !metaPodeSubir()) return;');

    // Porta 2: cada evento. O SPA pode trocar o endereço depois de o pixel já ter subido numa
    // página limpa, e aí a conversão levaria o documento junto.
    expect($html)->toContain('if (window.fbq && META_MAP[name] && metaPodeSubir()) {');
});

it('considera endereço e referência na decisão de subir o pixel', function () {
    $html = trackingBaseHtml();

    // A referência entra na conta porque sem ela o vazamento só anda um passo: o pixel ficaria
    // fora da página do CNPJ e mandaria o mesmo CNPJ como `rl` na página seguinte.
    expect($html)->toContain('return !temDocumento(window.location.href) && !temDocumento(document.referrer);');
});

it('reconhece documento pontuado e corrido, que é o que alimenta as duas defesas', function () {
    $html = trackingBaseHtml();

    expect($html)
        ->toContain('\d{2}\.\d{3}\.\d{3}\/\d{4}-\d{2}')  // CNPJ pontuado
        ->toContain('\d{3}\.\d{3}\.\d{3}-\d{2}')          // CPF pontuado
        ->toContain('\d{11,}');                            // corrida: CPF, CNPJ, chave DF-e
});

it('sem pixel configurado não há o que guardar, e o gtag segue mascarado', function () {
    $html = trackingBaseHtml(['tracking.meta_pixel_id' => null]);

    expect($html)
        ->toContain('pagina.page_referrer = semDocumento(document.referrer)')
        ->not->toContain('1234567890');
});
