<?php

use App\Models\Account;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\AdminAcaoService;
use App\Services\Api\TokenApiService;
use App\Support\AcessoApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

uses(RefreshDatabase::class);

/**
 * O gate de MATURIDADE da API: plano pago não basta, a conta precisa ser liberada à mão.
 *
 * 🔴 Os outros testes desta pasta chamam `liberarApiTeste()` no setup e por isso provam o
 * endpoint, não a porta. Aqui é o contrário: nada é liberado de graça, e o que se prova é que
 * uma conta em dia com a assinatura NÃO alcança `/v1/*` até um operador dizer que sim.
 *
 * Por que existe, medido em 2026-09-01: 3 das 16 fontes têm endpoint; o RPA serializa por conta
 * (~72s/pedido); nenhum lote com `origem = 'api'` existe em produção; e o p95 publicado em cada
 * spec é "não medido". Ver `App\Support\AcessoApi` e docs/plataforma/api/README.md.
 */
function contaProAtivoSemLiberacao(): array
{
    $owner = User::factory()->create(['empresa' => 'Parceiro']);
    assinarPlanoTeste($owner, 'profissional');
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    return [$conta, $owner];
}

it('nasce fechada: conta com Pro ativo não emite token', function () {
    [$conta, $owner] = contaProAtivoSemLiberacao();

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_LIBERACAO)
        ->and(AcessoApi::liberado($conta))->toBeFalse();

    expect(fn () => app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens']))
        ->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
});

it('a tela de tokens some da navegação e responde 403 enquanto a conta não é liberada', function () {
    [, $owner] = contaProAtivoSemLiberacao();

    $this->actingAs($owner)->get('/app/apis/tokens')->assertForbidden();

    // O marketplace continua ABERTO — a vitrine é o que faz o cliente pedir acesso. O que muda é
    // a chamada para a ação: pedir liberação, não assinar de novo.
    $html = $this->actingAs($owner)->get('/app/apis')->assertOk()->getContent();
    expect($html)->toContain('Pedir acesso à API')
        ->and($html)->not->toContain('API no Pro');
});

it('o operador libera com motivo, e a trilha administrativa registra o ato', function () {
    [$conta, $owner] = contaProAtivoSemLiberacao();
    $admin = User::factory()->create(['is_admin' => true]);

    app(AdminAcaoService::class)->definirAcessoApi($admin, $owner, true, 'Piloto acompanhado do parceiro X');

    expect($conta->refresh()->api_liberada_em)->not->toBeNull()
        ->and((int) $conta->api_liberada_por)->toBe($admin->id)
        ->and(AcessoApi::liberado($conta))->toBeTrue();

    $log = AdminActionLog::where('target_user_id', $owner->id)->latest('id')->first();
    expect($log?->acao)->toBe('liberar_api')
        ->and($log?->motivo)->toBe('Piloto acompanhado do parceiro X');

    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk();
});

it('token de conta não liberada toma 403 na porta, sem cobrar e sem tocar em origem', function () {
    [$conta, $owner] = contaProAtivoSemLiberacao();

    // Emitido enquanto a conta ESTAVA liberada — é o cenário de quem foi liberado e depois teve o
    // acesso retirado. A credencial não é apagada: fica dormente.
    $conta->forceFill(['api_liberada_em' => now()])->save();
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];

    app(AdminAcaoService::class)->definirAcessoApi(
        User::factory()->create(['is_admin' => true]),
        $owner,
        false,
        'Retirado enquanto medimos vazão',
    );

    Auth::forgetGuards();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")->getJson('/v1/token');

    $r->assertStatus(403);
    expect($r->json('code'))->toBe(403)
        ->and(implode(' ', (array) $r->json('errors')))->toContain('liberação assistida');

    // A credencial continua existindo: retirar acesso não destrói segredo de cliente.
    expect($conta->refresh()->tokens()->count())->toBe(1);
});

it('o interruptor global abre para todos sem tocar em conta nenhuma', function () {
    [$conta, $owner] = contaProAtivoSemLiberacao();

    config()->set('api.liberacao_manual', false);

    expect(AcessoApi::liberado($conta))->toBeTrue();
    $this->actingAs($owner)->get('/app/apis/tokens')->assertOk();

    // E voltar a ligar não perde quem já foi liberado — a coluna não é apagada pelo interruptor.
    config()->set('api.liberacao_manual', true);
    expect(AcessoApi::liberado($conta))->toBeFalse();
});

it('sem plano e sem liberação, o que falta é a liberação — plano não é porta (2026-10-16)', function () {
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_LIBERACAO)
        ->and(AcessoApi::mensagem(AcessoApi::BLOQUEIO_LIBERACAO))->not->toContain('Pro');
});

it('membro sem conta própria não pode ser liberado — a liberação é da conta', function () {
    $semConta = User::factory()->create();

    expect(fn () => app(AdminAcaoService::class)->definirAcessoApi(
        User::factory()->create(['is_admin' => true]),
        $semConta,
        true,
        'Tentativa',
    ))->toThrow(InvalidArgumentException::class);

    expect(Account::where('owner_user_id', $semConta->id)->exists())->toBeFalse();
});
