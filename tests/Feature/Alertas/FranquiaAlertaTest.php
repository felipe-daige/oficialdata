<?php

use App\Models\Account;
use App\Models\Alerta;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Processo;
use App\Models\User;
use App\Services\FranquiaNotifier;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Aviso de franquia acabando (D14 — 2026-09-14).
 *
 * 🔴 Existe porque a franquia é ANUNCIADA: o cliente comprou "3.000 consultas inclusas" e não pode
 * descobrir que acabaram pela cobrança voltando.
 */
beforeEach(fn () => (new SubscriptionPlanSeeder)->run());

function assinanteParaAlerta(string $codigo = 'enterprise'): User
{
    $user = usuarioNoPlano($codigo);
    Account::create(['owner_user_id' => $user->id, 'nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function consumirConsultas(User $user, int $quantas): void
{
    // O medidor lê o ledger `franquia_consumos` desde 3bc7c678 — não mais `provedor_custos`.
    FranquiaConsumoRegistro::create([
        'account_id' => $user->accountOwner()->ownedAccount->id,
        'eixo' => 'consultas', 'unidades' => $quantas,
        'fonte_chave' => 'crf_fgts', 'alvo_chave' => 'participante:1',
        'consulta_lote_id' => null, 'created_at' => now(),
    ]);
}

function alertasDe(User $user): \Illuminate\Support\Collection
{
    return Alerta::where('user_id', $user->id)
        ->whereIn('tipo', ['franquia_esgotando', 'franquia_esgotada'])
        ->get();
}

test('nada é avisado bem abaixo do limite', function () {
    $user = assinanteParaAlerta();
    consumirConsultas($user, 100); // ~3% de 3.000

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user))->toBeEmpty();
});

test('🔴 avisa em 80% da franquia de consultas', function () {
    $user = assinanteParaAlerta();
    consumirConsultas($user, 2400); // exatamente 80% de 3.000

    app(FranquiaNotifier::class)->verificar($user);

    $alerta = alertasDe($user)->firstWhere('tipo', 'franquia_esgotando');

    expect($alerta)->not->toBeNull()
        ->and($alerta->descricao)->toContain('2.400')
        ->and($alerta->descricao)->toContain('600'); // restantes
});

test('quem esgotou recebe o aviso de ESGOTADA, nao o de 80%', function () {
    $user = assinanteParaAlerta();
    consumirConsultas($user, 3000);

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user)->pluck('tipo')->all())->toBe(['franquia_esgotada']);
});

test('o aviso de esgotada diz que NADA é bloqueado', function () {
    // Quem esgota precisa saber que continua consultando — e pelo preço de custo, que segue abaixo
    // de qualquer outro plano. Sem isso o aviso parece uma parede.
    $user = assinanteParaAlerta();
    consumirConsultas($user, 3000);

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user)->first()->descricao)
        ->toContain('sem bloqueio')
        ->toContain('preço de custo');
});

test('🔴 a franquia de PROCESSOS avisa separadamente', function () {
    // Os dois eixos são produtos diferentes: juntar num aviso só produziria a frase genérica que
    // ninguém lê.
    $user = assinanteParaAlerta();

    foreach (range(1, 80) as $i) { // 80% de 100
        Processo::create([
            'user_id' => $user->id,
            'numero_cnj' => str_pad((string) $i, 20, '0', STR_PAD_LEFT),
            'monitorado' => true, 'monitorado_desde' => now(),
        ]);
    }

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user)->first()->descricao)->toContain('processos');
});

test('🔴 a franquia de CERTIDÕES avisa separadamente (minor, 2026-09-30)', function () {
    // Terceiro eixo da escada 2026-10: `FranquiaNotifier::verificar` só percorria
    // consultas/processos e nunca avisava quem esgotava a cota de certidões de tribunais.
    $user = assinanteParaAlerta('essencial');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'certidoes_inclusas_mes' => 10,
    ])]);
    $user = $user->fresh();
    $conta = $user->accountOwner()->ownedAccount->id;

    foreach (range(1, 8) as $i) { // 80% de 10
        \App\Models\FranquiaConsumoRegistro::create([
            'account_id' => $conta, 'eixo' => 'certidoes', 'unidades' => 1,
            'fonte_chave' => 'certidao_stj', 'alvo_chave' => "participante:{$i}",
            'consulta_lote_id' => null, 'created_at' => now(),
        ]);
    }

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user)->first()->descricao)
        ->toContain('certidões de tribunais')
        ->toContain('8')
        ->toContain('2'); // restantes
});

test('não repete o aviso no mesmo ciclo', function () {
    // Sem o marcador, cada consulta de um lote geraria um alerta e o usuário passaria a ignorar
    // todos — é a razão de o `SaldoBaixoNotifier` ter o mesmo guard.
    $user = assinanteParaAlerta();
    consumirConsultas($user, 2400);

    app(FranquiaNotifier::class)->verificar($user);
    app(FranquiaNotifier::class)->verificar($user);
    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user))->toHaveCount(1);
});

test('plano sem franquia nunca é avisado', function () {
    // O Comercial ganhou cota na escada de 14/10/2026; sem franquia ficou o Gratuito.
    $user = assinanteParaAlerta('free');
    consumirConsultas($user, 5000);

    app(FranquiaNotifier::class)->verificar($user);

    expect(alertasDe($user))->toBeEmpty();
});
