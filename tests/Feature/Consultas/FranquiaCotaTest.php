<?php

use App\Models\Account;
use App\Models\AccountMember;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('consultas.fonte_etapa.certidao_stj', 'certidoes_judiciais');
    // Certidão de robô (custo 0): é a que mora no eixo de certidões (decisão F5, 2026-09-30).
    config()->set('advocacia.custo_provedor.certidao_stj', 0.0);
    config()->set('consultas.fonte_etapa.ceis', 'sancoes');
    config()->set('advocacia.custo_provedor.ceis', 0.0);
    config()->set('advocacia.custo_provedor.sintegra', 0.24);
});

/** Plano de teste com as duas cotas, sem depender do seeder da parte 3. */
function contaComCotasFranquiaCota(int $consultas, int $certidoes): User
{
    $user = usuarioNoPlano('essencial');
    $plano = $user->subscription->plan;
    $plano->update(['capabilities' => array_merge((array) $plano->capabilities, [
        'escada_ordinarias' => false, // Fixtures de compatibilidade das cotas anteriores.
        // Sem a cota diária do seeder (08/12/2026): este arquivo mede o balde MENSAL, que segue
        // valendo para acordos e Parceiro.
        'consultas_inclusas_dia' => 0,
        'cartorio_inclusos_dia' => 0,
        'consultas_inclusas_mes' => $consultas,
        'certidoes_inclusas_mes' => $certidoes,
    ])]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

/**
 * Vincula um membro à conta do dono pelo MESMO caminho de produção (`AccountMember`), para que
 * `$membro->accountOwner()` resolva a conta e a assinatura do dono.
 */
function vincularMembroFranquiaCota(User $membro, User $dono): void
{
    $conta = Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta '.$dono->id]);

    AccountMember::create([
        'account_id' => $conta->id,
        'user_id' => $membro->id,
        'papel' => AccountMember::PAPEL_OPERADOR,
        'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR),
        'entrou_em' => now(),
    ]);
}

test('certidão de tribunal cai no eixo certidoes e pesa 1', function () {
    expect(EixoFranquia::de('certidao_stj'))->toBe('certidoes')
        ->and(EixoFranquia::unidades('certidao_stj'))->toBe(1);
});

test('fonte comum cai no eixo consultas com o peso da fonte', function () {
    expect(EixoFranquia::de('sintegra'))->toBe('consultas')
        ->and(EixoFranquia::unidades('sintegra'))->toBe(3);
});

test('repasse de cartório não entra em eixo nenhum', function () {
    expect(EixoFranquia::de('registradores_matricula'))->toBeNull();
});

test('🔴 certidão cara (ciclo pago na revenda) sai do eixo de certidões e pesa como consulta', function () {
    // `certidao_tjsc` custa R$ 0,66 por ciclo (pedido + 2 conferências): 1 unidade de certidão
    // pagaria R$ 0,66 numa cota desenhada para certidão de robô. Vai para consultas, com peso 7.
    config()->set('consultas.fonte_etapa.certidao_tjsc', 'certidoes_judiciais');
    config()->set('advocacia.custo_provedor.certidao_tjsc', null);
    config()->set('advocacia.custo_provedor_ciclo.certidao_tjsc', 0.66);

    expect(EixoFranquia::de('certidao_tjsc'))->toBe('consultas')
        ->and(EixoFranquia::unidades('certidao_tjsc'))->toBe(7);
});

test('certidão de robô (custo 0) fica no eixo de certidões, 1 por célula', function () {
    expect(EixoFranquia::de('certidao_stj'))->toBe('certidoes')
        ->and(EixoFranquia::unidades('certidao_stj'))->toBe(1);
});

test('certidão de custo desconhecido não entra no eixo barato', function () {
    config()->set('consultas.fonte_etapa.certidao_nova_x', 'certidoes_judiciais');

    expect(EixoFranquia::de('certidao_nova_x'))->toBe('consultas');
});

test('🔴 fonte sensível fica fora das duas cotas', function () {
    $sensivel = array_key_first((array) config('advocacia.fontes_sensiveis'));

    expect($sensivel)->not->toBeNull()
        ->and(EixoFranquia::de($sensivel))->toBeNull();
});

test('alocar cobre até o limite de cada eixo, na ordem recebida', function () {
    $user = contaComCotasFranquiaCota(consultas: 2, certidoes: 1);

    $celulas = [
        ['alvo' => 'PJ:1', 'fonte' => 'ceis'],
        ['alvo' => 'PJ:1', 'fonte' => 'certidao_stj'],
        ['alvo' => 'PJ:2', 'fonte' => 'ceis'],
        ['alvo' => 'PJ:2', 'fonte' => 'certidao_stj'],
        ['alvo' => 'PJ:3', 'fonte' => 'ceis'],
    ];

    expect(app(FranquiaCota::class)->alocar($user, $celulas))->toBe([
        'PJ:1|ceis' => true,
        'PJ:1|certidao_stj' => true,
        'PJ:2|ceis' => true,
        'PJ:2|certidao_stj' => false,
        'PJ:3|ceis' => false,
    ]);
});

test('certidão não gasta cota de consulta, e vice-versa', function () {
    $user = contaComCotasFranquiaCota(consultas: 1, certidoes: 1);
    $cota = app(FranquiaCota::class);

    $cota->reservar($user, 0, [['alvo' => 'PJ:1', 'fonte' => 'certidao_stj']]);

    expect($cota->alocar($user, [['alvo' => 'PJ:1', 'fonte' => 'ceis']]))->toBe(['PJ:1|ceis' => true]);
});

test('fonte de peso 3 não cabe numa cota com 2 unidades sobrando', function () {
    $user = contaComCotasFranquiaCota(consultas: 2, certidoes: 0);

    expect(app(FranquiaCota::class)->alocar($user, [['alvo' => 'PJ:1', 'fonte' => 'sintegra']]))
        ->toBe(['PJ:1|sintegra' => false]);
});

test('sem capability não há cota — nunca ilimitado', function () {
    $user = usuarioNoPlano('essencial');
    $user->subscription->plan->update(['capabilities' => []]);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    expect(app(FranquiaCota::class)->alocar($user->fresh(), [['alvo' => 'PJ:1', 'fonte' => 'ceis']]))
        ->toBe(['PJ:1|ceis' => false]);
});

test('estornado não conta no usado', function () {
    $user = contaComCotasFranquiaCota(consultas: 5, certidoes: 5);
    $cota = app(FranquiaCota::class);
    $conta = $user->accountOwner()->ownedAccount->id;

    $cota->reservar($user, 0, [['alvo' => 'PJ:1', 'fonte' => 'ceis'], ['alvo' => 'PJ:2', 'fonte' => 'ceis']]);
    FranquiaConsumoRegistro::where('alvo_chave', 'PJ:1')->update(['estornado_em' => now()]);

    expect($cota->usado($conta, 'consultas', now()->subMonth()))->toBe(1);
});

test('reservar com a cota esgotada não grava', function () {
    $user = contaComCotasFranquiaCota(consultas: 1, certidoes: 0);
    $cota = app(FranquiaCota::class);

    expect($cota->reservar($user, 0, [['alvo' => 'PJ:1', 'fonte' => 'ceis']]))->toBe(1)
        ->and($cota->reservar($user, 0, [['alvo' => 'PJ:2', 'fonte' => 'ceis']]))->toBe(0)
        ->and(FranquiaConsumoRegistro::count())->toBe(1);
});

test('membro da conta consome a cota do dono', function () {
    $dono = contaComCotasFranquiaCota(consultas: 1, certidoes: 0);
    $membro = User::factory()->create();
    vincularMembroFranquiaCota($membro, $dono);

    app(FranquiaCota::class)->reservar($dono, 0, [['alvo' => 'PJ:1', 'fonte' => 'ceis']]);

    expect(app(FranquiaCota::class)->alocar($membro, [['alvo' => 'PJ:2', 'fonte' => 'ceis']]))
        ->toBe(['PJ:2|ceis' => false]);
});

test('controle positivo: membro aloca e reserva na conta do DONO, não numa conta própria', function () {
    // A negativa acima não pode falhar sozinha: se a resolução do membro quebrasse, ele cairia
    // sem conta (`ownedAccount === null`), `restante` sairia 0 e `alocar` daria `false` de
    // qualquer jeito — vermelho por motivo nenhum. Este teste prova que o caminho POSITIVO
    // também funciona antes de esgotar a cota.
    $dono = contaComCotasFranquiaCota(consultas: 2, certidoes: 0);
    $contaDono = $dono->accountOwner()->ownedAccount;
    $membro = User::factory()->create();
    vincularMembroFranquiaCota($membro, $dono);
    $cota = app(FranquiaCota::class);

    $cota->reservar($dono, 0, [['alvo' => 'PJ:1', 'fonte' => 'ceis']]);

    expect($cota->alocar($membro, [['alvo' => 'PJ:2', 'fonte' => 'ceis']]))
        ->toBe(['PJ:2|ceis' => true]);

    $cota->reservar($membro, 0, [['alvo' => 'PJ:2', 'fonte' => 'ceis']]);

    expect(FranquiaConsumoRegistro::where('alvo_chave', 'PJ:2')->value('account_id'))
        ->toBe($contaDono->id);
});

test('🔴 assinatura anual: o ciclo da cota é o MÊS vigente, não 11 meses à frente (#3)', function () {
    $user = contaComCotasFranquiaCota(consultas: 2, certidoes: 0);
    $user->subscription->update(['renova_em' => now()->addYear(), 'iniciada_em' => now()->subDays(3)]);

    $inicio = FranquiaCota::inicioDoCiclo($user->fresh());

    expect($inicio->lte(now()))->toBeTrue()
        ->and($inicio->gt(now()->subMonth()))->toBeTrue()
        ->and($inicio->day)->toBe(now()->addYear()->day);
});

test('🔴 renova_em vencido não congela o ciclo: anda mês a mês até hoje (#3)', function () {
    $user = contaComCotasFranquiaCota(consultas: 2, certidoes: 0);
    $user->subscription->update(['renova_em' => now()->subMonths(3)->subDays(2)]);

    $inicio = FranquiaCota::inicioDoCiclo($user->fresh());

    expect($inicio->lte(now()))->toBeTrue()
        ->and($inicio->gt(now()->subMonth()))->toBeTrue();
});

test('assinatura mensal em dia: o ciclo começou um mês antes da renovação (#3)', function () {
    $user = contaComCotasFranquiaCota(consultas: 2, certidoes: 0);
    $renova = now()->addDays(10)->startOfSecond();
    $user->subscription->update(['renova_em' => $renova]);

    expect(FranquiaCota::inicioDoCiclo($user->fresh())->equalTo($renova->copy()->subMonthNoOverflow()))->toBeTrue();
});
