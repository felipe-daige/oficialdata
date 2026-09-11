<?php

use App\Services\Consultas\Fontes\Advocacia\CertidaoTrf3Fonte;
use App\Services\Consultas\Fontes\Advocacia\TjmsPedidoFonte;
use App\Services\Consultas\Fontes\Advocacia\TjscPedidoCertidaoFonte;

/**
 * A regra que este projeto já pagou QUATRO vezes: `nada_consta` é FLAG, não veredito.
 *
 * O caso que fechou a conta foi medido em 2026-09-08 no TJSP — `nada_consta => bool(false)` numa
 * certidão cuja frase diz "NÃO CONSTA processo em andamento". Estes testes travam as outras três
 * fontes que tinham a mesma forma, cada uma com o seu modo de errar.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
});

it('TJMS: flag AUSENTE não acusa mais — antes o `?? false` virava Positiva', function () {
    // 🔴 O bug: `(bool) ($data['nada_consta'] ?? false)` transformava omissão em acusação. O PDF
    // saiu, a origem não disse nada sobre feitos, e o alvo era reportado COM processo.
    $r = (new TjmsPedidoFonte)->mapearObter([
        'conseguiu_emitir_pdf' => true,
        'numero_certidao' => '10559945',
    ]);

    expect($r['pronta'])->toBeTrue()
        ->and($r['bloco']['status'])->toBe('INDETERMINADO')
        ->and($r['bloco']['nada_consta'])->toBeFalse();
});

it('TJMS: o texto da certidão vence a flag, nos dois sentidos', function () {
    $limpo = (new TjmsPedidoFonte)->mapearObter([
        'conseguiu_emitir_pdf' => true,
        'nada_consta' => false,                       // a flag mentindo, como no TJSP
        'titulo' => 'CERTIDÃO NEGATIVA',
        'observacoes' => 'Certificamos que NÃO CONSTA ação distribuída em nome do requerente.',
    ]);
    expect($limpo['bloco']['status'])->toBe('Negativa');

    $sujo = (new TjmsPedidoFonte)->mapearObter([
        'conseguiu_emitir_pdf' => true,
        'nada_consta' => true,                        // flag dizendo o contrário do documento
        'observacoes' => 'CONSTA ação distribuída em nome do requerente.',
    ]);
    expect($sujo['bloco']['status'])->toBe('Positiva');
});

it('TJSC: ausência do campo deixou de virar um nada-consta que ninguém afirmou', function () {
    // ⚠️ O TJSC é o caso em que NÃO se generaliza: o campo dele é `conseguiu_emitir_certidao_negativa`,
    // e `false` COM certidão emitida é positivo de verdade (coberto por
    // `TjscPedidoCertidaoFonteTest`). O que se corrigiu aqui foi só a AUSÊNCIA — o ramo antigo era
    // `$negativa !== false`, então `null` caía em 'Negativa', um nada-consta que ninguém afirmou.
    $r = (new TjscPedidoCertidaoFonte)->mapearObter([
        'numero_certidao' => '7253495',
        'data_emissao' => '02/08/2026',
    ]);

    expect($r['bloco']['status'])->toBe('INDETERMINADO')
        ->and($r['bloco']['nada_consta'])->toBeFalse();

    // `true` explícito continua valendo: é seguro, não acusa ninguém.
    $ok = (new TjscPedidoCertidaoFonte)->mapearObter([
        'conseguiu_emitir_certidao_negativa' => true,
        'numero_certidao' => '7253495',
        'data_emissao' => '02/08/2026',
    ]);
    expect($ok['bloco']['status'])->toBe('Negativa');
});

it('TRF3: o `?? true` deixou de inventar nada-consta na omissão', function () {
    $r = (new CertidaoTrf3Fonte)->normalizar(['data' => [[
        'numero_certidao' => '123',
    ]]])['certidao_trf3'];

    expect($r['status'])->toBe('INDETERMINADO')
        ->and($r['nada_consta'])->toBeFalse();
});

it('"NÃO CONSTA" nunca é lido como "CONSTA" — a substring é a armadilha', function () {
    // O negativo CONTÉM o positivo. Testado primeiro, senão toda certidão limpa virava acusação.
    foreach (['NÃO CONSTA processo', 'nao consta processo', 'NADA CONSTA em nome de'] as $frase) {
        $r = (new TjmsPedidoFonte)->mapearObter([
            'conseguiu_emitir_pdf' => true, 'nada_consta' => false, 'observacoes' => $frase,
        ]);
        expect($r['bloco']['status'])->toBe('Negativa', "falhou em: {$frase}");
    }
});
