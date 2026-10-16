<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\AcessoApi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Acesso à API só pela liberação manual da conta (Felipe, 2026-10-16). Plano e depósito de R$ 500
 * deixaram de ser porta: o saldo é pré-pago e a cobrança é no aceite, então quem decide quem entra
 * é a operação, conta a conta.
 */
it('conta sem plano e sem depósito, liberada à mão, tem acesso', function () {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);

    expect(AcessoApi::bloqueio($conta->fresh()))->toBeNull();
});

it('sem a liberação manual, nem assinante entra — e a mensagem não fala de plano', function () {
    $owner = User::factory()->create();
    assinarPlanoTeste($owner, 'escritorio');
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    $bloqueio = AcessoApi::bloqueio($conta->fresh());
    expect($bloqueio)->toBe(AcessoApi::BLOQUEIO_LIBERACAO)
        ->and(AcessoApi::mensagem($bloqueio))->not->toContain('assinatura')
        ->and(AcessoApi::mensagem($bloqueio))->not->toContain('Profissional');
});

it('a tela de tokens abre para a conta sem plano liberada à mão', function () {
    $owner = User::factory()->create();
    app(AccountService::class)->ensureForOwner($owner);
    liberarApiTeste($owner);

    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk();
});
