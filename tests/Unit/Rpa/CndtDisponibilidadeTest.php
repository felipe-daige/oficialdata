<?php

use App\Services\Rpa\CndtDisponibilidade;

/**
 * Disjuntor PRÓPRIO da fonte `cndt` (Frente 2 — alta disponibilidade).
 *
 * O que se prende:
 *  - layout JSF / parser do PDF quebrado abre na 1ª (conserto é mão humana, não espera);
 *  - instabilidade transitória (reCAPTCHA de contingência, TST fora, OCR esgotado) abre só em N seguidas;
 *  - erro por-request (documento inválido, captcha recusado numa tentativa) NUNCA abre;
 *  - sucesso zera o streak e fecha;
 *  - separado do disjuntor do ONR (chave e estado próprios).
 */
beforeEach(function () {
    (new CndtDisponibilidade)->fechar();
    config()->set('rpa.cndt.falhas_para_abrir', 3);
    config()->set('rpa.cndt.janela_reabrir_min', 10);
});

it('começa fechado', function () {
    expect((new CndtDisponibilidade)->degradada())->toBeFalse()
        ->and((new CndtDisponibilidade)->motivo())->toBeNull()
        ->and((new CndtDisponibilidade)->falhasSeguidas())->toBe(0);
});

it('layout quebrado abre na 1ª', function () {
    $b = new CndtDisponibilidade;

    expect($b->registrarFalha('SELETOR_AUSENTE'))->toBeTrue()
        ->and($b->degradada())->toBeTrue()
        ->and($b->motivo())->toBe('SELETOR_AUSENTE');
});

it('FORMA_INESPERADA e CLASSE_ILEGIVEL também são layout — abrem na 1ª', function () {
    expect((new CndtDisponibilidade)->registrarFalha('FORMA_INESPERADA'))->toBeTrue();

    (new CndtDisponibilidade)->fechar();

    expect((new CndtDisponibilidade)->registrarFalha('CLASSE_ILEGIVEL'))->toBeTrue();
});

it('instabilidade transitória só abre em N seguidas', function () {
    $b = new CndtDisponibilidade;

    expect($b->registrarFalha('FONTE_EM_MANUTENCAO'))->toBeFalse()
        ->and($b->registrarFalha('CAPTCHA_VISIVEL'))->toBeFalse()
        ->and($b->falhasSeguidas())->toBe(2)
        ->and($b->degradada())->toBeFalse();

    expect($b->registrarFalha('OCR_ESGOTADO'))->toBeTrue()
        ->and($b->degradada())->toBeTrue()
        ->and($b->motivo())->toBe('OCR_ESGOTADO');
});

it('erro por-request não conta e não abre', function () {
    $b = new CndtDisponibilidade;

    foreach (['CAPTCHA_RECUSADO', 'SESSAO_EXPIRADA', 'CNDT_EMISSAO_TRAVADA', 'CREDENCIAL_RECUSADA', 'DESCONHECIDO'] as $codigo) {
        expect($b->registrarFalha($codigo))->toBeFalse();
    }

    expect($b->falhasSeguidas())->toBe(0)
        ->and($b->degradada())->toBeFalse();
});

it('um sucesso zera o streak', function () {
    $b = new CndtDisponibilidade;
    $b->registrarFalha('FONTE_EM_MANUTENCAO');
    $b->registrarFalha('FONTE_EM_MANUTENCAO');
    expect($b->falhasSeguidas())->toBe(2);

    $b->registrarSucesso();

    expect($b->falhasSeguidas())->toBe(0)
        ->and($b->degradada())->toBeFalse();
});

it('sucesso depois de aberto fecha o disjuntor', function () {
    $b = new CndtDisponibilidade;
    $b->registrarFalha('SELETOR_AUSENTE');
    expect($b->degradada())->toBeTrue();

    $b->registrarSucesso();
    expect($b->degradada())->toBeFalse()
        ->and($b->motivo())->toBeNull();
});

it('o canário reprovado degrada direto', function () {
    expect((new CndtDisponibilidade)->registrarCanarioReprovado('CAPTCHA_VISIVEL'))->toBeTrue()
        ->and((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and((new CndtDisponibilidade)->motivo())->toBe('CAPTCHA_VISIVEL');
});

it('respeita o teto configurável de falhas para abrir', function () {
    config()->set('rpa.cndt.falhas_para_abrir', 1);

    expect((new CndtDisponibilidade)->registrarFalha('FONTE_EM_MANUTENCAO'))->toBeTrue();
});

it('esperaSegundos reflete a janela de reabertura', function () {
    config()->set('rpa.cndt.janela_reabrir_min', 10);
    $b = new CndtDisponibilidade;
    $b->registrarFalha('SELETOR_AUSENTE');

    expect($b->esperaSegundos())->toBeGreaterThan(0)
        ->and($b->esperaSegundos())->toBeLessThanOrEqual(10 * 60);
});

it('é independente do disjuntor do ONR', function () {
    $onr = new App\Services\Rpa\RpaDisponibilidade;
    $onr->fechar();

    (new CndtDisponibilidade)->registrarFalha('SELETOR_AUSENTE');

    expect((new CndtDisponibilidade)->degradada())->toBeTrue()
        ->and($onr->disponivel())->toBeTrue(); // o do ONR não foi tocado
});

/**
 * 🔴 A saída sem saldo é CONCLUSIVA na primeira — não entra no streak de 3.
 *
 * O streak existe para o que pode ser azar da volta: nó ruim, timeout, um `504` do próprio proxy.
 * O `402` não é nada disso — é a nossa conta de tráfego no zero, e as três voltas seguintes
 * devolvem exatamente o mesmo. Contar streak aqui só atrasaria a saída da venda em duas consultas
 * pagas que já nasceriam mortas.
 */
it('a recusa da saida por falta de saldo abre o disjuntor na PRIMEIRA', function () {
    config(['rpa.cndt.falhas_para_abrir' => 3]);

    $disjuntor = new App\Services\Rpa\CndtDisponibilidade;

    expect($disjuntor->registrarFalha(App\Support\ProxyResidencial::RECUSA_SEM_SALDO))->toBeTrue()
        ->and($disjuntor->degradada())->toBeTrue()
        ->and($disjuntor->motivo())->toBe(App\Support\ProxyResidencial::RECUSA_SEM_SALDO);
});
