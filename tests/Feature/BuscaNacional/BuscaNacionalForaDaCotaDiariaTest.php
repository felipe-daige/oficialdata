<?php

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Consultas\FranquiaCota;
use App\Support\Api\PrecoBuscaNacional;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\EixoFranquia;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Busca nacional fora da cota DIÁRIA (09/12/2026, decisão delegada pelo Felipe). Uma busca passa
 * por dezenas de tribunais; na cota diária a unidade vale R$ 49 ÷ 300 ≈ R$ 0,16, que não paga o
 * TJBA PJe (`OrcamentoCustoConsulta` o pulava). Na cota mensal de acordo a unidade vale reais, e a
 * busca segue gastando uma.
 */
it('na cota diária a busca nacional sai pelo preço dela, sem gastar a cota', function () {
    $dono = usuarioNoPlano('essencial');
    Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta '.$dono->id]);
    $cota = app(FranquiaCota::class);
    $preco = round((float) config('api.busca_nacional.preco_avulso'), 2);

    expect($cota->restante($dono, EixoFranquia::CONSULTAS))->toBe(10);

    $cotado = PrecoBuscaNacional::cotar($dono, ['tjsp_esaj_primeiro_grau', 'tjba_pje_primeiro_grau']);

    expect($cotado['coberta'])->toBeFalse()
        ->and($cotado['total'])->toBe($preco)
        ->and($cotado['motivo'])->toBe('avulso')
        ->and(PrecoBuscaNacional::totalPara($dono, 2))->toBe(round(2 * $preco, 2))
        ->and($cota->cabeBusca($dono))->toBeFalse()
        ->and($cota->restante($dono, EixoFranquia::CONSULTAS))->toBe(10);
});

it('acordo de cota mensal continua cobrindo a busca com uma unidade', function () {
    $this->seed([Database\Seeders\SubscriptionPlanSeeder::class, Database\Seeders\PlanoPersonalizadoSeeder::class]);
    $dono = App\Models\User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta '.$dono->id]);
    AccountSubscription::create([
        'user_id' => $dono->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
        'acordo_personalizado' => AcordoComercial::validar(['modo_consultas' => 'custo', 'cenprot_liberado' => true,
            'cotas' => ['consultas_inclusas_mes' => 480]]),
    ]);

    $cotado = PrecoBuscaNacional::cotar($dono->fresh(), ['tjsp_esaj_primeiro_grau']);

    expect($cotado['coberta'])->toBeTrue()
        ->and($cotado['total'])->toBe(0.0)
        ->and(PrecoBuscaNacional::totalPara($dono->fresh(), 1))->toBe(0.0);
});
