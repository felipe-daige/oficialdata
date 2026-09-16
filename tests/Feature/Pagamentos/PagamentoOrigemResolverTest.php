<?php

use App\Services\Pagamentos\Dto\GuiaPendente;
use App\Services\Pagamentos\PagamentoAssistido;
use App\Services\Pagamentos\PagamentoOrigemResolver;
use App\Services\Pagamentos\PagamentoRecusado;

beforeEach(function () {
    config()->set('pagamentos.trilho', 'assistido');
    config()->set('pagamentos.teto_dia_reais', 200.0);
});

it('o trilho vem do config, não do tribunal', function () {
    expect(app(PagamentoOrigemResolver::class)->para('tjpr'))->toBeInstanceOf(PagamentoAssistido::class);
});

it('o teto FREIA a emissão em vez de só avisar', function () {
    config()->set('pagamentos.teto_dia_reais', 10.0);

    $guia = new GuiaPendente('tjpr', '900999', 12.34, pixCopiaCola: '00020126...');

    expect(fn () => app(PagamentoOrigemResolver::class)->pagarComTeto($guia))
        ->toThrow(PagamentoRecusado::class, 'teto diário');
});

it('guia acima do teto NÃO entra na fila do operador — freio é antes, não depois', function () {
    config()->set('pagamentos.teto_dia_reais', 10.0);
    $guia = new GuiaPendente('tjpr', '900999', 12.34, pixCopiaCola: '00020126...');

    try {
        app(PagamentoOrigemResolver::class)->pagarComTeto($guia);
    } catch (PagamentoRecusado) {
    }

    $this->assertDatabaseMissing('admin_pendencias', ['chave' => 'pagamento:tjpr:900999']);
});
