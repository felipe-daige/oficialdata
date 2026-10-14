<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Planos\EscadaPlanos;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function contaInvestigativa(string $codigo): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta investigativa']);

    return $user->fresh();
}

test('os leitores devolvem as cotas do plano contratado', function () {
    $ent = app(EntitlementService::class);

    $u50 = contaInvestigativa('investigacao_50');
    expect($ent->localizacaoInclusasMes($u50))->toBe(50)
        ->and($ent->localizacaoIlimitada($u50))->toBeFalse()
        ->and($ent->localizacaoTetoDia($u50))->toBeNull()
        ->and($ent->creditoInclusasMes($u50))->toBe(3)
        ->and(EscadaPlanos::investigativo($u50))->toBeTrue()
        ->and(EscadaPlanos::ativa($u50))->toBeFalse();

    $uIl = contaInvestigativa('investigacao_ilimitado');
    expect($ent->localizacaoInclusasMes($uIl))->toBeNull()
        ->and($ent->localizacaoIlimitada($uIl))->toBeTrue()
        ->and($ent->localizacaoTetoDia($uIl))->toBe(50)
        ->and($ent->creditoInclusasMes($uIl))->toBe(10);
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
