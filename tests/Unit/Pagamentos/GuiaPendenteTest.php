<?php

use App\Services\Pagamentos\Dto\GuiaPendente;

it('recusa guia sem meio de pagamento — pagar o que não tem trilho é impossível', function () {
    expect(fn () => new GuiaPendente(
        origem: 'tjpr',
        identificador: '123456',
        valor: 12.34,
    ))->toThrow(InvalidArgumentException::class, 'sem PIX nem linha digitável');
});

it('recusa valor zero, porque zero é DESCONHECIDO e nunca grátis', function () {
    expect(fn () => new GuiaPendente(
        origem: 'tjpr',
        identificador: '123456',
        valor: 0.0,
        pixCopiaCola: '00020126...',
    ))->toThrow(InvalidArgumentException::class, 'valor desconhecido');
});

it('aceita guia com PIX e expõe o que o pagador precisa', function () {
    $guia = new GuiaPendente(
        origem: 'tjpr',
        identificador: '123456',
        valor: 12.34,
        pixCopiaCola: '00020126580014br.gov.bcb.pix',
        vencimento: '2026-09-30',
    );

    expect($guia->valor)->toBe(12.34)
        ->and($guia->chaveIdempotencia())->toBe('tjpr:123456');
});
