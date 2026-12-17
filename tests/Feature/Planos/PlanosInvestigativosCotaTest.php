<?php

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\FranquiaConsumo;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Carbon;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaInvestigativa(string $codigo): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta investigativa']);

    return $user->fresh();
}

test('os leitores devolvem as cotas do plano contratado', function () {
    $ent = app(EntitlementService::class);

    // Cota diária desde 08/12/2026: 5 localizações por dia, nenhuma por mês.
    $u50 = contaInvestigativa('investigacao_50');
    expect($ent->localizacaoInclusasDia($u50))->toBe(5)
        ->and($ent->localizacaoInclusasMes($u50))->toBeNull()
        ->and($ent->localizacaoIlimitada($u50))->toBeFalse()
        ->and($ent->localizacaoTetoDia($u50))->toBeNull()
        ->and($ent->creditoInclusasMes($u50))->toBe(10)
        ->and(EscadaPlanos::investigativo($u50))->toBeTrue()
        ->and(EscadaPlanos::ativa($u50))->toBeFalse();

    $topo = contaInvestigativa('investigacao_ilimitado');
    expect($ent->localizacaoInclusasDia($topo))->toBe(50)
        ->and($ent->localizacaoInclusasMes($topo))->toBeNull()
        ->and($ent->localizacaoIlimitada($topo))->toBeFalse()
        ->and($ent->localizacaoTetoDia($topo))->toBeNull()
        ->and($ent->creditoInclusasMes($topo))->toBe(60);
});

test('jurídico, Gratuito e trial manual não ganham cota investigativa', function () {
    $ent = app(EntitlementService::class);

    foreach (['free', 'essencial', 'corporativo'] as $codigo) {
        $u = contaInvestigativa($codigo);
        expect($ent->localizacaoInclusasMes($u))->toBeNull($codigo)
            ->and($ent->localizacaoIlimitada($u))->toBeFalse()
            ->and($ent->creditoInclusasMes($u))->toBeNull()
            ->and(EscadaPlanos::investigativo($u))->toBeFalse();
    }

    $trial = contaInvestigativa('free');
    $trial->forceFill(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(7), 'trial_source' => 'trial_empresarial_admin'])->save();
    expect($ent->localizacaoInclusasMes($trial->fresh()))->toBeNull()
        ->and(EscadaPlanos::investigativo($trial->fresh()))->toBeFalse();
});

test('localização e crédito caem nos eixos próprios só no investigativo', function () {
    expect(EixoFranquia::de('investigativa_cpf', false, true))->toBe(EixoFranquia::LOCALIZACAO)
        ->and(EixoFranquia::de('confirmacao_veicular', false, true))->toBe(EixoFranquia::LOCALIZACAO)
        ->and(EixoFranquia::de('credito_score_pf', false, true))->toBe(EixoFranquia::CREDITO)
        ->and(EixoFranquia::de('cadastro_quod', false, true))->toBe(EixoFranquia::CREDITO)
        ->and(EixoFranquia::de('cnd_federal', false, true))->toBeNull()
        ->and(EixoFranquia::unidades('investigativa_cpf', false, true))->toBe(1)
        // Jurídico continua como antes.
        ->and(EixoFranquia::de('investigativa_cpf', true))->toBe(EixoFranquia::CONSULTAS)
        ->and(EixoFranquia::de('credito_score_pf', false))->toBeNull();
});

test('a cota do Investigação 5 cobre 5 localizações no dia e 10 consultas de crédito', function () {
    $u = contaInvestigativa('investigacao_50');
    $cota = app(FranquiaCota::class);
    $celulas = [];
    for ($i = 0; $i < 6; $i++) {
        $celulas[] = ['alvo' => 'cpf'.$i, 'fonte' => 'investigativa_cpf'];
    }
    $celulas[] = ['alvo' => 'cpf0', 'fonte' => 'cadastro_quod'];
    for ($i = 1; $i <= 10; $i++) {
        $celulas[] = ['alvo' => 'cpf'.$i, 'fonte' => 'credito_score_pf'];
    }
    $alocado = $cota->alocar($u, $celulas);

    expect(collect($alocado)->filter(fn ($v, $k) => str_ends_with($k, '|investigativa_cpf') && $v)->count())->toBe(5)
        ->and($alocado['cpf0|cadastro_quod'])->toBeTrue()
        ->and(collect($alocado)->filter(fn ($v, $k) => str_ends_with($k, '|credito_score_pf') && $v)->count())->toBe(9)
        ->and($cota->usoJustoEsgotado($u))->toBeFalse();
});

test('Investigação 50 renova a cota à meia-noite de São Paulo', function () {
    Carbon::setTestNow(Carbon::parse('2026-10-14 23:30:00', 'America/Sao_Paulo')->utc());
    $u = contaInvestigativa('investigacao_ilimitado');
    $cota = app(FranquiaCota::class);

    for ($i = 0; $i < 50; $i++) {
        expect($cota->reservarUma($u, 'investigativa_cpf', 'cpf'.$i))->not->toBeNull();
    }
    expect($cota->reservarUma($u, 'investigativa_cpf', 'cpf50'))->toBeNull()
        ->and($cota->usoJustoEsgotado($u))->toBeFalse();

    // 02:59 UTC do dia 15 ainda é dia 14 em São Paulo.
    Carbon::setTestNow(Carbon::parse('2026-10-14 23:59:00', 'America/Sao_Paulo')->utc());
    expect($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-10-15 00:01:00', 'America/Sao_Paulo')->utc());
    expect($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(50)
        ->and($cota->reservarUma($u, 'investigativa_cpf', 'cpf51'))->not->toBeNull();
    Carbon::setTestNow();
});

test('estornar uma reserva devolve a unidade', function () {
    $u = contaInvestigativa('investigacao_50');
    $cota = app(FranquiaCota::class);
    $id = $cota->reservarUma($u, 'titular_email', 'email:x');
    expect($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(4);

    $cota->estornarRegistro($id);
    expect(FranquiaConsumoRegistro::find($id)->estornado_em)->not->toBeNull()
        ->and($cota->restante($u, EixoFranquia::LOCALIZACAO))->toBe(5);
    $cota->estornarRegistro(null); // no-op
});

test('o consumo mostra localização diária e crédito mensal', function () {
    $u = contaInvestigativa('investigacao_100');
    app(FranquiaCota::class)->reservarUma($u, 'investigativa_cpf', 'a');
    $f = FranquiaConsumo::paraUsuario($u->id);
    expect($f['localizacao'])->toMatchArray(['usado' => 1, 'limite' => 15, 'dentro' => true, 'diaria' => true])
        ->and($f['credito'])->toMatchArray(['usado' => 0, 'limite' => 30]);

    $topo = contaInvestigativa('investigacao_ilimitado');
    app(FranquiaCota::class)->reservarUma($topo, 'investigativa_cpf', 'a');
    expect(FranquiaConsumo::paraUsuario($topo->id)['localizacao'])->toMatchArray(['usado' => 1, 'limite' => 50, 'diaria' => true]);

    $this->actingAs($u)->get(route('app.saldo'))->assertOk()
        ->assertSee('localizações', false)->assertSee('consultas de crédito', false);
});
