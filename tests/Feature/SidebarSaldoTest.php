<?php

use App\Models\AccountMember;
use App\Models\User;
use App\Services\Accounts\AccountService;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('sidebar mostra o saldo em R$ ao lado do perfil', function () {
    $u = User::factory()->create(['credits' => 42]);
    $resp = $this->actingAs($u)->get('/app/dashboard');
    $resp->assertOk();
    $resp->assertSee('data-sidebar-saldo', false);
    // saldo em R$ direto (ledger é em reais)
    $resp->assertSee(\App\Support\Dinheiro::brl(42.00));
});

it('o menu do usuario leva ao financeiro, com as 3 abas como rota ativa', function () {
    $u = User::factory()->create();

    $resp = $this->actingAs($u)->get('/app/dashboard');

    $resp->assertOk();
    $resp->assertSee('Assinatura e saldo', false);
    // A família mora em 3 raízes (AbasConta::financeiro): sem `data-active-paths` o item só
    // acenderia em /app/saldo, e ficaria apagado em /app/faixa-comercial e /app/planos.
    $resp->assertSee('data-active-paths="/app/faixa-comercial,/app/planos"', false);
});

it('colaborador nao ve o item financeiro no menu — cobranca e do dono', function () {
    // Mesmo gate do EnforceAccountAccess::isBillingRoute: item visível que devolve 403 é pior
    // que item ausente. O saldo em si continua à vista (leitura não é cobrança).
    $dono = User::factory()->create(['credits' => 42]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $colaborador = User::factory()->create();
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $colaborador->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => array_fill_keys(AccountMember::MODULOS, true),
        'entrou_em' => now(),
    ]);

    $resp = $this->actingAs($colaborador)->get('/app/dashboard');

    $resp->assertOk();
    $resp->assertDontSee('Assinatura e saldo', false);
    $resp->assertSee('data-sidebar-saldo', false);
});
