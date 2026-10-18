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

it('sobrevive à corrida: quem perde o INSERT concorrente também recebe PagamentoRecusado, nunca QueryException', function () {
    $guia = new GuiaPendente('tjpr', '900123', 12.34, pixCopiaCola: '00020126...');
    $chave = 'pagamento:tjpr:900123';
    $jaInseriuConcorrente = false;

    // Simula a corrida sem threads de verdade: assim que o SELECT inicial do `pagar()` roda (e
    // ainda não acha nada), um "outro worker" grava a MESMA chave antes do nosso INSERT — é
    // exatamente a janela que a UNIQUE em `chave` protege no banco, mas que um check-then-insert
    // ingênuo deixava vazar como QueryException em vez do PagamentoRecusado prometido.
    \DB::listen(function ($query) use (&$jaInseriuConcorrente, $chave) {
        if (! $jaInseriuConcorrente && str_contains($query->sql, 'where "chave" = ?')) {
            $jaInseriuConcorrente = true;

            \DB::table('admin_pendencias')->insert([
                'chave' => $chave,
                'titulo' => 'Concorrente',
                'dados' => json_encode(['origem' => 'tjpr', 'valor' => 12.34]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    });

    expect(fn () => (new PagamentoAssistido)->pagar($guia))
        ->toThrow(PagamentoRecusado::class);

    expect(\DB::table('admin_pendencias')->where('chave', $chave)->count())->toBe(1);
});

it('preserva boleto sem Pix para o operador e aguarda confirmação sem duplicar a guia', function () {
    $linhaDigitavel = '00190.00009 01234.567890 12345.678901 1 000000007753';
    $guia = new GuiaPendente('tjgo', 'teste-boleto', 77.53,
        linhaDigitavel: $linhaDigitavel, vencimento: '2026-10-20');
    $pagador = new PagamentoAssistido;

    foreach ([1, 2] as $tentativa) {
        expect(fn () => $pagador->pagar($guia))->toThrow(PagamentoRecusado::class);
    }

    $pendencias = \DB::table('admin_pendencias')->where('chave', 'pagamento:tjgo:teste-boleto')->get();
    expect($pendencias)->toHaveCount(1);
    $dados = json_decode($pendencias->first()->dados, true);
    expect($dados['linha_digitavel'])->toBe($linhaDigitavel)
        ->and($dados['pix_copia_cola'])->toBeNull()
        ->and($dados['valor'])->toBe(77.53)
        ->and($dados['vencimento'])->toBe('2026-10-20')
        ->and($pendencias->first()->resolvido_em)->toBeNull();
});
