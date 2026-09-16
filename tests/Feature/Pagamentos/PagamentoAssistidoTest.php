<?php

use App\Services\Pagamentos\Dto\GuiaPendente;
use App\Services\Pagamentos\PagamentoAssistido;
use App\Services\Pagamentos\PagamentoRecusado;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('não paga sozinho: enfileira para o operador e RECUSA, em vez de devolver talvez', function () {
    $guia = new GuiaPendente('tjpr', '900123', 12.34, pixCopiaCola: '00020126...');

    expect(fn () => (new PagamentoAssistido)->pagar($guia))
        ->toThrow(PagamentoRecusado::class);

    // A fila do operador recebeu o PIX copia-e-cola: sem ele não há o que pagar.
    $this->assertDatabaseHas('admin_pendencias', [
        'chave' => 'pagamento:tjpr:900123',
    ]);
});

it('não enfileira a MESMA guia duas vezes', function () {
    $guia = new GuiaPendente('tjpr', '900123', 12.34, pixCopiaCola: '00020126...');
    $pagador = new PagamentoAssistido;

    try {
        $pagador->pagar($guia);
    } catch (PagamentoRecusado) {
    }
    try {
        $pagador->pagar($guia);
    } catch (PagamentoRecusado) {
    }

    expect(\DB::table('admin_pendencias')->where('chave', 'pagamento:tjpr:900123')->count())->toBe(1);
});

it('depois que o operador confirma, devolve o comprovante', function () {
    $guia = new GuiaPendente('tjpr', '900123', 12.34, pixCopiaCola: '00020126...');
    $pagador = new PagamentoAssistido;

    try {
        $pagador->pagar($guia);
    } catch (PagamentoRecusado) {
    }

    \DB::table('admin_pendencias')->where('chave', 'pagamento:tjpr:900123')->update([
        'resolvido_em' => now(),
        'dados' => json_encode(['pago_em' => '2026-09-16 10:00:00', 'e2e_id' => 'E00000000202609161000']),
    ]);

    $comprovante = $pagador->pagar($guia);

    expect($comprovante->e2eId)->toBe('E00000000202609161000')
        ->and($comprovante->valor)->toBe(12.34);
});
