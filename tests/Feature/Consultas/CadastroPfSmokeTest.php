<?php

use App\Models\SaldoTransacao;
use App\Services\Rpa\RpaClient;
use Illuminate\Support\Facades\Artisan;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * O smoke consulta a Receita de verdade (execução manual), mas NÃO cobra saldo nem persiste — é o
 * gate que decide o flip. Aqui o RpaClient é falseado; o que se prende é a fiação: imprime o
 * desfecho e não escreve no ledger de saldo.
 */
it('smoke imprime o desfecho sem escrever no ledger de saldo', function () {
    $this->mock(RpaClient::class, function ($m) {
        $m->shouldReceive('cadastroPfConsultar')->once()
            ->andReturn(['estado' => 'SUCESSO', 'situacao' => 'REGULAR', 'nome' => 'JOSE ANTONIO']);
    });

    Artisan::call('cadastro-pf:smoke', ['cpf' => '73312345678', 'nascimento' => '22061968']);
    $saida = Artisan::output();

    expect($saida)->toContain('SUCESSO')
        ->and($saida)->toContain('REGULAR')
        ->and($saida)->toContain('JOSE ANTONIO');
    expect(SaldoTransacao::count())->toBe(0);
});

it('smoke sinaliza falha do robô no código de saída', function () {
    $this->mock(RpaClient::class, function ($m) {
        $m->shouldReceive('cadastroPfConsultar')->once()->andReturn(['estado' => 'CAPTCHA_FALHOU']);
    });

    $codigo = Artisan::call('cadastro-pf:smoke', ['cpf' => '73312345678', 'nascimento' => '22061968']);

    expect($codigo)->toBe(1);
    expect(SaldoTransacao::count())->toBe(0);
});
