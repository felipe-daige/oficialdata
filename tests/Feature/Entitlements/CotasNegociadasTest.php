<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed([Database\Seeders\SubscriptionPlanSeeder::class, Database\Seeders\PlanoPersonalizadoSeeder::class]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->dono = User::factory()->create(['credits' => 0]);
});

it('aplica cotas do Empresarial por acordo sem alterar o Comercial', function ($oferta, $oabs) {
    app(AdminAcaoService::class)->atualizarAssinatura($this->admin, $this->dono,
        SubscriptionPlan::where('codigo', 'personalizado')->first(), [
            'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
            'condicoes' => AcordoComercial::condicoesDaOferta($oferta),
        ], 'Oferta negociada com cotas próprias');
    $ent = app(EntitlementService::class);
    $dono = $this->dono->fresh();
    // config/ofertas.php (14/10 e 31/10/2026): 480 ordinárias, acima das 320 do Comercial, com as
    // certidões na MESMA cota (sem cota própria), e 150 processos acompanhados.
    expect($ent->consultasInclusasMes($dono))->toBe(480)
        ->and($ent->certidoesInclusasMes($dono))->toBeNull()
        ->and($ent->protestoDividaInclusoMes($dono))->toBeNull()
        ->and($ent->processosMonitoradosInclusos($dono))->toBe(150)
        ->and($ent->planFor($dono)->capability('oabs_monitoradas'))->toBe($oabs)
        ->and(SubscriptionPlan::where('codigo', 'corporativo')->first()->capability('consultas_inclusas_mes'))->toBe(320)
        ->and(\App\Support\Consultas\FranquiaConsumo::paraUsuario($dono->id)['consultas']['limite'])->toBe(480)
        ->and(AcordoComercial::para($dono)['modo_consultas'])->toBe('custo');
    $sub = $dono->subscription;
    $sub->update(['acordo_personalizado' => array_replace($sub->acordo_personalizado, ['termina_em' => now()->subSecond()->toIso8601String()])]);
    expect($ent->consultasInclusasMes($dono->fresh()))->toBeNull();
    // O Parceiro saiu daqui em 09/12/2026: virou o Comercial da cota diária (`ParceiroComercialDiarioTest`).
})->with([['empresarial', 15]]);

it('zero remove o incluso e campo vazio herda o Comercial', function () {
    AccountSubscription::create([
        'user_id' => $this->dono->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
        'acordo_personalizado' => AcordoComercial::validar(['modo_consultas' => 'custo', 'cenprot_liberado' => true,
            'cotas' => ['consultas_inclusas_mes' => 0, 'certidoes_inclusas_mes' => null]]),
    ]);
    $ent = app(EntitlementService::class);
    expect($ent->planFor($this->dono->fresh())->capability('consultas_inclusas_mes'))->toBe(0)
        ->and($ent->consultasInclusasMes($this->dono->fresh()))->toBeNull()
        ->and($ent->certidoesInclusasMes($this->dono->fresh()))->toBe(200);
});

it('recusa cotas negativas e chaves desconhecidas', function ($cotas) {
    expect(fn () => AcordoComercial::validar([
        'modo_consultas' => 'custo', 'cenprot_liberado' => true, 'cotas' => $cotas,
    ]))->toThrow(Illuminate\Validation\ValidationException::class);
})->with([[['consultas_inclusas_mes' => -1]], [['nao_existe' => 300]]]);

it('modelo Empresarial é uma prévia e só o POST administrativo aplica suas cotas', function () {
    $this->actingAs($this->admin)->get(route('app.admin.cliente', ['user' => $this->dono->id, 'acordo' => 1, 'oferta' => 'empresarial']))
        ->assertOk()->assertSee('Cotas Negociadas')->assertSee('value="480"', false)->assertSee('value="150"', false);
    expect($this->dono->fresh()->subscription)->toBeNull();
    $payload = [
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'mensalidade_reais' => 1299,
        'motivo' => 'Contratação do Empresarial com cotas próprias',
        'condicoes' => AcordoComercial::condicoesDaOferta('empresarial'),
    ];
    $this->post('/app/admin/usuarios/'.$this->dono->id.'/assinatura', $payload)->assertSessionHasNoErrors();
    $sub = $this->dono->fresh()->subscription;
    expect($sub->acordo_personalizado['cotas']['oabs_monitoradas'])->toBe(15)
        ->and($sub->acordo_personalizado['mensalidade_centavos'])->toBe(129900);
    unset($payload['condicoes']['cotas']);
    $this->post('/app/admin/usuarios/'.$this->dono->id.'/assinatura', $payload)->assertSessionHasNoErrors();
    expect($this->dono->fresh()->subscription->acordo_personalizado['cotas']['consultas_inclusas_mes'])->toBe(480);
    $payload['condicoes']['cotas'] = ['consultas_inclusas_mes' => null];
    $this->post('/app/admin/usuarios/'.$this->dono->id.'/assinatura', $payload)->assertSessionHasNoErrors();
    // Campo vazio herda o Comercial: 320 ordinárias desde 14/10/2026.
    expect(app(EntitlementService::class)->consultasInclusasMes($this->dono->fresh()))->toBe(320);
});
