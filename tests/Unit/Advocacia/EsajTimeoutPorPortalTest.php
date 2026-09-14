<?php

use App\Services\Consultas\Providers\EsajProvider;

/**
 * ⏱️ Teto de tempo POR PORTAL — medido em 2026-09-13, não escolhido no chute.
 *
 * 🔴 O 1º grau do TJSP responde DIRETO em 29,9 · 30,1 · 31,5 s e o teto global do e-SAJ era 30 s: a
 * fonte falhava por um DÉCIMO de segundo, e o canário a tirou da venda às 00:02. Não era bloqueio de
 * IP — pelo proxy da Oracle a mesma busca deu 0 de 3 (a VM está morta), e pelo residencial, 2 de 3
 * mais lentos.
 *
 * ⚠️ O teto continua sendo por PORTAL e não global de propósito: TJAL, TJCE, TJAC, TJAM e TJMS
 * respondem em 1–15 s, e dar a eles a paciência do TJSP só atrasaria o desfecho de quem trava —
 * que é tempo de cliente esperando na tela.
 */
beforeEach(function () {
    config()->set('consultas.providers.esaj.timeout', 30);
});

it('o portal que declara o seu teto manda', function () {
    expect(EsajProvider::timeoutDoPortal(['url' => 'https://esaj.test', 'timeout' => 60]))->toBe(60);
});

it('portal sem a chave herda o teto global — ninguém mais espera pelo TJSP', function () {
    expect(EsajProvider::timeoutDoPortal(['url' => 'https://tjce.test']))->toBe(30);
});

it('teto zero ou negativo não desliga o relógio: cai no global', function () {
    expect(EsajProvider::timeoutDoPortal(['timeout' => 0]))->toBe(30)
        ->and(EsajProvider::timeoutDoPortal(['timeout' => -5]))->toBe(30);
});

it('🔴 o 1º grau do TJSP tem teto próprio maior que os 30 s que o derrubaram', function () {
    // Cobra a CONFIG de produção: sem isto, o conserto vira comentário e a fonte volta a cair.
    $tjsp = (array) require base_path('config/consultas.php');
    $tjsp = $tjsp['providers']['esaj']['portais']['tjsp'];

    expect($tjsp['timeout'] ?? 0)->toBeGreaterThan(31, 'O TJSP precisa de teto próprio: ele responde em ~30,1 s.');
});
