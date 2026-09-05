<?php

// tests/Feature/Admin/AdminAcaoServiceTest.php
use App\Models\AccountMember;
use App\Models\AdminActionLog;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Admin\AdminAcaoService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->svc = app(AdminAcaoService::class);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('creditar positivo adiciona saldo e registra audit', function () {
    $alvo = User::factory()->create(['credits' => 10]);

    $log = $this->svc->creditar($this->admin, $alvo, 50, 'cortesia');

    expect($alvo->fresh()->credits)->toBe(60.0);
    expect($log->acao)->toBe('creditar');
    expect($log->detalhe['valor'])->toBe(50);
    expect($log->detalhe['saldo_depois'])->toBe(60);
    expect(AdminActionLog::where('target_user_id', $alvo->id)->count())->toBe(1);
});

it('creditar negativo debita via deduct e registra acao debitar', function () {
    $alvo = User::factory()->create(['credits' => 100]);

    $log = $this->svc->creditar($this->admin, $alvo, -30, 'estorno manual');

    expect($alvo->fresh()->credits)->toBe(70.0);
    expect($log->acao)->toBe('debitar');
});

it('creditar com valor zero lança', function () {
    $alvo = User::factory()->create(['credits' => 10]);
    expect(fn () => $this->svc->creditar($this->admin, $alvo, 0, 'x'))
        ->toThrow(InvalidArgumentException::class);
});

it('debito acima do saldo lança e não muta', function () {
    $alvo = User::factory()->create(['credits' => 10]);
    expect(fn () => $this->svc->creditar($this->admin, $alvo, -50, 'x'))
        ->toThrow(RuntimeException::class);
    expect($alvo->fresh()->credits)->toBe(10.0);
});

it('bloquear seta bloqueado_em e desbloquear limpa, ambos com audit', function () {
    $alvo = User::factory()->create();

    $this->svc->bloquear($this->admin, $alvo, 'fraude suspeita');
    expect($alvo->fresh()->bloqueado_em)->not->toBeNull();

    $this->svc->desbloquear($this->admin, $alvo, 'resolvido');
    expect($alvo->fresh()->bloqueado_em)->toBeNull();

    expect(AdminActionLog::where('target_user_id', $alvo->id)->pluck('acao')->all())
        ->toBe(['bloquear', 'desbloquear']);
});

it('definirAdmin promove e rebaixa', function () {
    $alvo = User::factory()->create(['is_admin' => false]);

    $this->svc->definirAdmin($this->admin, $alvo, true, 'novo operador');
    expect($alvo->fresh()->is_admin)->toBeTrue();

    $this->svc->definirAdmin($this->admin, $alvo, false, 'saiu');
    expect($alvo->fresh()->is_admin)->toBeFalse();
});

it('admin não pode bloquear nem se auto-rebaixar', function () {
    expect(fn () => $this->svc->bloquear($this->admin, $this->admin, 'x'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->svc->definirAdmin($this->admin, $this->admin, false, 'x'))
        ->toThrow(InvalidArgumentException::class);
});

it('creditar em assento e barrado — o caixa e do titular', function () {
    // Sem esta trava o valor entra em `users.credits` do assento, que nenhum fluxo de /app lê
    // (ResolveAccountContext troca o ator pelo dono): o dinheiro sai do balanço e não vira
    // crédito de ninguém.
    $dono = User::factory()->create(['credits' => 300]);
    $conta = app(AccountService::class)->ensureForOwner($dono)->account;
    $assento = User::factory()->create(['credits' => 0]);
    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $assento->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'entrou_em' => now(),
    ]);

    expect(fn () => $this->svc->creditar($this->admin, $assento, 50, 'cortesia'))
        ->toThrow(InvalidArgumentException::class);

    expect($assento->fresh()->credits)->toBe(0.0);
    expect($dono->fresh()->credits)->toBe(300.0);
    expect(AdminActionLog::where('target_user_id', $assento->id)->count())->toBe(0);

    // O titular da mesma conta continua ajustável: a trava é do assento, não da conta.
    expect($this->svc->creditar($this->admin, $dono, 50, 'cortesia')->acao)->toBe('creditar');
    expect($dono->fresh()->credits)->toBe(350.0);
});
