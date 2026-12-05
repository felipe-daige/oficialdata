<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('mostra dias, saldo e CTA enquanto o trial está ativo', function () {
    $user = User::factory()->create([
        'trial_used' => true,
        'trial_started_at' => now()->subDays(3),
        'trial_expires_at' => now()->addDays(4),
        'trial_credits_granted' => 100,
        'trial_credits_remaining' => 60,
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('data-trial-banner', false)
        ->assertSee('Período de teste')
        ->assertSee('em saldo de teste')
        ->assertSee('Ver planos');
});

// O estado encerrado era o único SEM botão — justamente o momento em que a conversão importa.
it('mantém um CTA depois que o trial encerra', function () {
    $user = User::factory()->create([
        'trial_used' => true,
        'trial_started_at' => now()->subDays(20),
        'trial_expires_at' => now()->subDay(),
        'trial_credits_granted' => 100,
        'trial_credits_remaining' => 0,
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('Teste encerrado')
        ->assertSee('Seu período de teste terminou')
        ->assertSee('Adicionar saldo');
});

it('avisa quando o saldo de teste está no fim', function () {
    $user = User::factory()->create([
        'trial_used' => true,
        'trial_started_at' => now()->subDays(2),
        'trial_expires_at' => now()->addDays(5),
        'trial_credits_granted' => 100,
        'trial_credits_remaining' => 5,
    ]);

    $this->actingAs($user)
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertSee('Saldo de teste quase no fim');
});

it('não mostra a faixa para quem nunca teve trial', function () {
    $this->actingAs(User::factory()->create(['trial_used' => false]))
        ->get('/app/dashboard?painel=1')
        ->assertOk()
        ->assertDontSee('data-trial-banner', false);
});

// A faixa é da CONTA, não de uma persona: sumir dela ao trocar de visão esconderia o vencimento
// de quem mais precisa ver (o advogado que entrou pelo produto processual).
it('acompanha o usuário nas três visões', function () {
    foreach (User::VISOES as $visao) {
        $user = User::factory()->create([
            'dashboard_prefs' => ['visao' => $visao],
            'trial_used' => true,
            'trial_started_at' => now()->subDay(),
            'trial_expires_at' => now()->addDays(6),
            'trial_credits_granted' => 100,
            'trial_credits_remaining' => 80,
        ]);

        $this->actingAs($user)
            ->get('/app/dashboard?painel=1')
            ->assertOk()
            ->assertSee('data-trial-banner', false);
    }
});
