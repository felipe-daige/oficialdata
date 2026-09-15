<?php

use App\Models\Account;
use App\Models\Processo;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Support\Consultas\FranquiaConsumo;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

/** Usuário do tier de topo, já com conta criada — `User::factory()` não cria uma. */
function assinanteComConta(string $codigo = 'enterprise'): User
{
    $user = usuarioNoPlano($codigo);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function contaDe(User $user): int
{
    return $user->accountOwner()->ownedAccount->id;
}

/** Uma chamada de provedor cobrada R$ 0 do cliente: é o que consome a franquia. */
function gravarChamadaInclusa(User $user, string $fonte, string $origem = 'consulta', ?\Carbon\CarbonInterface $quando = null): void
{
    ProvedorCusto::create([
        'provedor' => 'infosimples',
        'slug' => 'qualquer',
        'fonte_chave' => $fonte,
        'custo_reais' => 0.30,
        'preco_cliente_reais' => 0.0,
        'billable' => true,
        'code' => 200,
        'status' => 'sucesso',
        'account_id' => contaDe($user),
        'origem' => $origem,
        'created_at' => $quando ?? now(),
    ]);
}

function criarProcessosMonitorados(User $user, int $quantos): void
{
    foreach (range(1, $quantos) as $i) {
        Processo::create([
            'user_id' => $user->id,
            'numero_cnj' => str_pad((string) $i, 20, '0', STR_PAD_LEFT),
            'monitorado' => true,
            'monitorado_desde' => now(),
        ]);
    }
}

test('chamada inclusa decrementa a franquia pelo PESO da fonte', function () {
    $user = assinanteComConta();

    gravarChamadaInclusa($user, 'crf_fgts');        // custo 0,26 → peso 1
    gravarChamadaInclusa($user, 'certidao_tjsc');   // custo 0,66 → peso 3

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(4);
});

test('chamada VENDIDA nao consome a franquia', function () {
    $user = assinanteComConta();

    ProvedorCusto::create([
        'provedor' => 'directdata', 'slug' => 'protestos', 'fonte_chave' => 'protestos',
        'custo_reais' => 3.50, 'preco_cliente_reais' => 3.50, 'billable' => true,
        'code' => 200, 'status' => 'sucesso',
        'account_id' => contaDe($user), 'origem' => 'consulta', 'created_at' => now(),
    ]);

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(0);
});

test('chamada sem preco informado NAO conta — erra a favor do cliente', function () {
    $user = assinanteComConta();

    ProvedorCusto::create([
        'provedor' => 'infosimples', 'slug' => 'x', 'fonte_chave' => 'crf_fgts',
        'custo_reais' => 0.26, 'preco_cliente_reais' => null, 'billable' => true,
        'code' => 200, 'status' => 'sucesso',
        'account_id' => contaDe($user), 'origem' => 'consulta', 'created_at' => now(),
    ]);

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(0);
});

test('a varredura de monitoramento NAO decrementa a franquia de consultas (D16)', function () {
    $user = assinanteComConta();

    gravarChamadaInclusa($user, 'trt_processos', origem: 'monitoramento');

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(0);
});

test('o ciclo e o da assinatura, nao o mes do calendario', function () {
    $user = assinanteComConta();
    $assinatura = $user->accountOwner()->subscription;
    // Renova dia 20 de cada mês: o ciclo vigente começou no dia 20 passado.
    $assinatura->update(['renova_em' => now()->addDays(10), 'iniciada_em' => now()->subMonths(6)]);

    gravarChamadaInclusa($user, 'crf_fgts', quando: now()->subDays(35)); // ciclo anterior
    gravarChamadaInclusa($user, 'crf_fgts', quando: now()->subDays(5));  // ciclo vigente

    expect(FranquiaConsumo::paraUsuario($user->id)['consultas']['usado'])->toBe(1);
});

test('plano sem franquia devolve limite nulo e nunca "dentro"', function () {
    $user = assinanteComConta('corporativo');

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['consultas']['limite'])->toBeNull()
        ->and($franquia['consultas']['dentro'])->toBeFalse()
        ->and($franquia['processos']['limite'])->toBeNull()
        ->and($franquia['processos']['dentro'])->toBeFalse();
});

test('usuario desconhecido nao tem franquia', function () {
    $franquia = FranquiaConsumo::paraUsuario(null);

    expect($franquia['consultas']['dentro'])->toBeFalse()
        ->and($franquia['consultas']['limite'])->toBeNull();
});

test('franquia de processos conta os monitorados, nao as varreduras', function () {
    $user = assinanteComConta();

    criarProcessosMonitorados($user, 3);
    Processo::create([
        'user_id' => $user->id, 'numero_cnj' => '99999999999999999999', 'monitorado' => false,
    ]);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['processos']['usado'])->toBe(3)
        ->and($franquia['processos']['limite'])->toBe(100)
        ->and($franquia['processos']['dentro'])->toBeTrue();
});

test('franquia estourada deixa de estar "dentro"', function () {
    $user = assinanteComConta();

    criarProcessosMonitorados($user, 100);

    $franquia = FranquiaConsumo::paraUsuario($user->id);

    expect($franquia['processos']['usado'])->toBe(100)
        ->and($franquia['processos']['dentro'])->toBeFalse()
        ->and($franquia['processos']['pct'])->toBe(100.0);
});
