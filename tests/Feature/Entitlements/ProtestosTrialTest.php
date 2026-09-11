<?php

use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\ProtestosFonte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Bus::fake();
    config([
        'consultas.directdata_ativo' => true,
        'consultas.providers.directdata.token' => 'teste',
        'advocacia.fontes_publicas_liberadas' => ['protestos'],
        'advocacia.fontes_em_manutencao' => [],
    ]);
    $this->user = User::factory()->create([
        'trial_used' => true,
        'trial_started_at' => now(),
        'trial_expires_at' => now()->addDays(30),
        'trial_credits_remaining' => 0,
        'credits' => 20,
    ]);
});

it('mostra Cenprot Nacional indisponível durante o trial mesmo sem saldo promocional', function () {
    $catalogo = app(CatalogoFontesAvulsas::class);
    $fonte = collect($catalogo->grupos(null, $this->user->id))->pluck('fontes')->flatten(1)->firstWhere('chave', 'protestos');
    expect($fonte['selecionavel'])->toBeFalse()
        ->and($fonte['estado'])->toBe('indisponivel')
        ->and($fonte['motivo_manutencao'])->toBe(ProtestosFonte::MOTIVO_TRIAL)
        ->and($catalogo->chavesDisponiveis(userId: $this->user->id))->not->toContain('protestos');
});

it('recusa orçamento direto inclusive pelo canal API sem débito ou chamada externa', function (string $canal) {
    try {
        app(CatalogoFontesAvulsas::class)->precificar(['protestos'], $this->user->id, ['canal' => $canal]);
        $this->fail('Deveria rejeitar a fonte');
    } catch (ValidationException $e) {
        expect($e->errors()['fontes'])->toContain(ProtestosFonte::MOTIVO_TRIAL);
    }
    expect($this->user->fresh()->credits)->toBe(20.0);
    Http::assertNothingSent();
    Bus::assertNothingDispatched();
})->with(['web', 'api']);

it('bloqueia a execução da fonte e preserva os usuários fora do trial', function () {
    $fonte = new ProtestosFonte;
    expect($fonte->aplicavelPara(['user_id' => $this->user->id]))->toBeFalse();
    $outro = User::factory()->create();
    expect($fonte->aplicavelPara(['user_id' => $outro->id]))->toBeTrue();
    $catalogo = app(CatalogoFontesAvulsas::class);
    expect($catalogo->chavesDisponiveis(userId: $this->user->id))->not->toContain('protestos')
        ->and($catalogo->chavesDisponiveis(userId: $outro->id))->toContain('protestos');
    $this->travelTo($this->user->trial_expires_at);
    expect($fonte->aplicavelPara(['user_id' => $this->user->id]))->toBeTrue();
});

it('aplica o trial do dono aos membros da conta', function () {
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($this->user)->account;
    $membro = User::factory()->create();
    \App\Models\AccountMember::create([
        'account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => 'operador',
    ]);
    expect(ProtestosFonte::bloqueadaNoTrial($membro->id))->toBeTrue();
});
