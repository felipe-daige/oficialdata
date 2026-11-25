<?php

use App\Services\Consultas\FonteRegistry;

/**
 * O teto do auto-retry é POR FONTE, e o global é só o default de quem não está no mapa.
 *
 * 🔴 Existe para proteger a MEDIÇÃO, não o número. Subir o teto global é quase sempre desperdício
 * (30 dias de produção: ~6 falhas esgotaram as 2 tentativas, e a maioria era origem fora do ar),
 * e teto alto em falha determinística é só latência para chegar no mesmo lugar. Quem entra no mapa
 * entra com a taxa medida — hoje as duas famílias de falha ALEATÓRIA DE JANELA CURTA.
 *
 * Contexto: `docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md`.
 */
it('o mapa por fonte só contém chaves que existem no registry', function () {
    // Chave morta no mapa é teto que nunca se aplica — e some de vista, porque o laço lê o mapa
    // pelo nome da fonte que falhou.
    $registradas = collect(app(FonteRegistry::class)->todas())->map->chave()->all();
    $doMapa = array_keys((array) config('consultas.retry.auto.por_fonte', []));

    expect(array_values(array_diff($doMapa, $registradas)))->toBe([]);
});

it('o teto do mapa difere do global — igual a ele a linha não teria razão de existir', function () {
    // Acima do global: falha aleatória de janela curta (medido). Abaixo: origem em que a tentativa
    // extra só repete a espera — SAJ do TJBA, 0 resgates em 14 falhas (campanha de 22/11/2026).
    $global = (int) config('consultas.retry.auto.max_tentativas');

    foreach ((array) config('consultas.retry.auto.por_fonte', []) as $chave => $teto) {
        expect((int) $teto)->not->toBe($global, $chave);
    }
});

it('as duas famílias medidas estão no mapa, com 3 tentativas', function () {
    // TJRS 2º grau: o tribunal desiste da busca (sucesso lento × falha rápida), 2 de 3 medido.
    // TJPR Projudi: variância de score do reCAPTCHA, ~2/3 por tentativa.
    $mapa = (array) config('consultas.retry.auto.por_fonte', []);

    foreach ([
        'certidao_tjrs_inelegibilidade_criminal',
        'certidao_tjrs_inelegibilidade_civel',
        'tjpr_projudi_primeiro_grau',
        'tjpr_projudi_segundo_grau',
    ] as $chave) {
        expect($mapa[$chave] ?? null)->toBe(3, $chave);
    }
});

it('🔴 o 1º grau do TJRS NÃO entra: lá a recusa é estável por nome', function () {
    // A recusa do 1º grau nem chega a ser `retry` (é `fatal`), então um teto aqui seria letra
    // morta — e dar a entender que retentar ajudaria seria pior que não ter a linha.
    $mapa = (array) config('consultas.retry.auto.por_fonte', []);

    foreach (['certidao_tjrs_civel', 'certidao_tjrs_falencia', 'certidao_tjrs_criminal'] as $chave) {
        expect($mapa)->not->toHaveKey($chave);
    }
});
