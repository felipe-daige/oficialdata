<?php

use App\Services\Consultas\FonteRegistry;

/**
 * 🔴 **Preço ÚNICO de R$ 1,00 em toda certidão de tribunal** — decisão do Felipe em 2026-09-18:
 * *"padroniza tudo um real… fica bem consistente os preços do catálogo"*.
 *
 * O que este teste protege não é o número, é a CONSISTÊNCIA: o catálogo tinha 17 certidões a
 * R$ 2,00 com uma justificativa que caducou (o ciclo do TJSP caiu de R$ 0,52 para R$ 0,28, e as
 * `*_direta` nunca foram revenda), uma divergência entre a vitrine e a cobrança (TJMS), e três
 * fontes sem linha de preço que cobravam o DOBRO do anunciado por um default de código (TJAL).
 */
function certidoesDeTribunal(): array
{
    return collect(app(FonteRegistry::class)->todas())
        ->filter(fn ($f) => preg_match('/^certidao_(tj|trf|stj|trt|mp)/', $f->chave()) === 1)
        ->values()->all();
}

it('toda certidão de tribunal cobra exatamente R$ 1,00', function () {
    $fora = collect(certidoesDeTribunal())
        ->reject(fn ($f) => $f->custoCreditos() === 1.00)
        ->map(fn ($f) => $f->chave().'='.number_format($f->custoCreditos(), 2))
        ->values()->all();

    expect($fora)->toBe([])
        // 67 → 69 em 2026-09-27: `certidao_trf_direta` e `certidao_trf_criminal_direta` (robô CJF),
        // que herdam o preço da vendida. → 70 em 2026-09-28: `certidao_trf_eleitoral`. → 71 no mesmo
        // dia: `certidao_stj_direta` (formulário público do STJ), que também herda o preço. → 72:
        // `certidao_mpf_direta` (robô no portal do MPF), idem. → 73: `certidao_mpt_direta` (site da PRT).
        // → 76 em 2026-09-29: `certidao_trf3_direta`, `certidao_trf6_civel_direta` e
        // `certidao_trf6_criminal_direta` (robôs do TRF3 e do TRF6), que herdam o preço das vendidas.
        // → 78 no mesmo dia: `certidao_trf3_criminal` e `certidao_trf6_eleitoral` (robôs, sem gêmea paga).
        // → 79: `certidao_trf3_eleitoral` (o envio com CPF foi consertado no robô).
        ->and(certidoesDeTribunal())->toHaveCount(79);
});

it('🔴 a vitrine anuncia o MESMO que a execução cobra', function () {
    // A vitrine lê `advocacia.precos`; quem cobra é `consultas.fontes` via `custoCreditos()`. As
    // duas discordavam no TJMS (2,00 x 1,00) — o cliente via um preço e pagava outro
    // ([[feedback-preco-venda-nao-e-chave-de-execucao]]).
    $venda = (array) config('advocacia.precos', []);
    $divergentes = [];

    foreach (certidoesDeTribunal() as $fonte) {
        $anunciado = $venda[$fonte->chave()] ?? null;

        if ($anunciado !== null && (float) $anunciado !== $fonte->custoCreditos()) {
            $divergentes[] = $fonte->chave()." anuncia {$anunciado}, cobra ".$fonte->custoCreditos();
        }
    }

    expect($divergentes)->toBe([]);
});

it('🔴 fonte SEM linha de preço não cobra mais que o preço único, nem em silêncio', function () {
    // O TJAL não tinha linha em `consultas.fontes` e herdava um default de 2.00 escrito no código:
    // cobrava o dobro do anunciado sem que nada acusasse. O default agora é o próprio preço único.
    $semLinha = collect(certidoesDeTribunal())
        ->reject(fn ($f) => array_key_exists($f->chave(), (array) config('consultas.fontes', [])))
        ->map(fn ($f) => $f->chave().'='.number_format($f->custoCreditos(), 2))
        ->reject(fn ($t) => str_ends_with($t, '=1.00'))
        ->values()->all();

    expect($semLinha)->toBe([]);
});

it('a margem do TJSC é a pior do catálogo, e isso é sabido — não um acidente', function () {
    // R$ 0,66 de ciclo (a que mais confere antes de liberar) contra R$ 1,00 de venda: 34%. Medido e
    // aceito na mesma decisão; o SC é o candidato a virar fonte própria (pedir exige gov.br ouro).
    $custo = (float) config('advocacia.custo_provedor_ciclo.certidao_tjsc');

    expect($custo)->toBe(0.66)
        ->and($custo)->toBeLessThan(1.00);
});
