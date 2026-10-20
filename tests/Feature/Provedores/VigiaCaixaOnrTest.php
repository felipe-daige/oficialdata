<?php

use App\Models\ProvedorCusto;
use App\Models\User;
use App\Notifications\GastoOnrSemClienteAdmin;
use App\Services\Provedores\VigiaCaixaOnr;
use App\Services\Rpa\SaldoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

/**
 * 20/10/2026: R$ 177,04 saíram do caixa do ONR em pedidos da suíte de testes, sem lote. O vigia
 * compara o saldo do portal com o ledger e transforma o que sobra em linha SEM CLIENTE + aviso.
 */
function vcSaldos(float ...$leituras): void
{
    $fila = $leituras;
    $mock = Mockery::mock(SaldoOnr::class);
    $mock->shouldReceive('conta')->andReturn('pj-a1');
    $mock->shouldReceive('noPortal')->andReturnUsing(function () use (&$fila) {
        return array_shift($fila);
    });
    app()->instance(SaldoOnr::class, $mock);
}

function vcEmolumento(float $valor): void
{
    ProvedorCusto::create(['provedor' => 'ridigital', 'slug' => 'emolumento/x/'.uniqid(), 'fonte_chave' => 'registradores_certidao',
        'custo_reais' => $valor, 'billable' => true, 'status' => 'sucesso', 'origem' => 'consulta', 'created_at' => now()]);
}

beforeEach(function () {
    Notification::fake();
    User::factory()->create(['is_admin' => true]);
});

it('gasto registrado no ledger bate e não acusa ninguém', function () {
    vcSaldos(216.27, 181.90);
    $vigia = app(VigiaCaixaOnr::class);

    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::BASE);
    $this->travel(10)->minutes();
    vcEmolumento(34.37);
    $this->travel(1)->minutes();

    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::BATEU);
    Notification::assertNothingSent();
});

it('🔴 gasto sem registro vira linha sem cliente e avisa os admins na segunda leitura', function () {
    vcSaldos(216.27, 139.29, 39.23);
    $vigia = app(VigiaCaixaOnr::class);

    $vigia->conferir();
    $this->travel(10)->minutes();
    expect($vigia->conferir())->toMatchArray(['estado' => VigiaCaixaOnr::SUSPEITA, 'diferenca' => -76.98]);
    Notification::assertNothingSent();

    $this->travel(10)->minutes();
    expect($vigia->conferir())->toMatchArray(['estado' => VigiaCaixaOnr::SEM_CLIENTE, 'diferenca' => -177.04]);

    $linha = ProvedorCusto::where('origem', VigiaCaixaOnr::ORIGEM)->sole();
    expect((float) $linha->custo_reais)->toBe(177.04)
        ->and($linha->consulta_lote_id)->toBeNull()
        ->and($linha->provedor)->toBe('ridigital');
    Notification::assertSentTimes(GastoOnrSemClienteAdmin::class, 1);
});

it('emolumento que chega ao ledger depois do débito desfaz a suspeita sem alarme', function () {
    vcSaldos(100.00, 65.63, 65.63);
    $vigia = app(VigiaCaixaOnr::class);

    $vigia->conferir();
    $this->travel(10)->minutes();
    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::SUSPEITA);

    vcEmolumento(34.37);
    $this->travel(10)->minutes();
    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::BATEU)
        ->and(ProvedorCusto::where('origem', VigiaCaixaOnr::ORIGEM)->count())->toBe(0);
    Notification::assertNothingSent();
});

it('depósito avança a base sem alarme, e leitura que falha não mexe em nada', function () {
    vcSaldos(39.23, 189.23);
    $vigia = app(VigiaCaixaOnr::class);

    $vigia->conferir();
    $this->travel(10)->minutes();
    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::DEPOSITO);

    // Fila de leituras vazia: `noPortal` devolve null, como o portal fora do ar.
    expect($vigia->conferir()['estado'])->toBe(VigiaCaixaOnr::SEM_LEITURA);
    Notification::assertNothingSent();
});

it('o aviso renderiza no e-mail e no Telegram com valor e link para a trilha', function () {
    $aviso = new GastoOnrSemClienteAdmin(177.04, now()->subMinutes(20), now());
    $admin = User::where('is_admin', true)->first();

    expect((string) $aviso->toMail($admin)->render())->toContain('177,04')->toContain('execucao=sem_cliente')
        ->and((string) $aviso->toTelegram($admin))->toContain('177,04');
});
