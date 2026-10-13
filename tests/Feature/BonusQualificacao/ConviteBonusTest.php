<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Comercial\BonusQualificacaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => \Illuminate\Support\Facades\Queue::fake());

beforeEach(function () {
    $this->dono = User::factory()->create(['credits' => 0, 'email_verified_at' => now()]);
    app(AccountService::class)->ensureForOwner($this->dono);
});

it('convida o dono elegível no dashboard e na topbar', function () {
    $this->actingAs($this->dono)->get('/app/dashboard?painel=1')->assertOk()
        ->assertSee('data-bonus-convite', false)
        ->assertSee('data-topbar-bonus', false);
});

it('some depois do envio', function () {
    app(BonusQualificacaoService::class)->enviar($this->dono, [
        'ferramenta_atual' => 'jusbrasil', 'gasto_mensal' => 'zero', 'tamanho_operacao' => 'ate_10',
        'usuarios' => 'so_eu', 'consultas_prioritarias' => ['certidoes'], 'decisor' => 'eu',
        'prazo_decisao' => 'este_mes', 'como_conheceu' => 'google', 'resolver_agora' => 'x',
        'disponibilidade' => ['seg_manha'],
    ]);

    $this->actingAs($this->dono->fresh())->get('/app/dashboard?painel=1')->assertOk()
        ->assertDontSee('data-bonus-convite', false)
        ->assertDontSee('data-topbar-bonus', false);
});

it('não convida quem já teve trial', function () {
    $this->dono->forceFill(['trial_used' => true, 'trial_expires_at' => now()->subDay()])->save();

    $this->actingAs($this->dono->fresh())->get('/app/dashboard?painel=1')->assertOk()
        ->assertDontSee('data-bonus-convite', false)
        ->assertDontSee('data-topbar-bonus', false);
});

it('topbar não convida quem tem saldo, o card continua', function () {
    $this->dono->forceFill(['credits' => 5])->save();

    $this->actingAs($this->dono->fresh())->get('/app/dashboard?painel=1')->assertOk()
        ->assertDontSee('data-topbar-bonus', false)
        ->assertSee('data-bonus-convite', false);
});
