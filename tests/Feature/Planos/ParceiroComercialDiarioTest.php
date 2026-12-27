<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\EixoFranquia;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Parceiro Brasil Salomão = o Comercial da cota diária com 15% de desconto de parceria (Felipe,
 * 09/12/2026). Até ali era 480 consultas por MÊS a R$ 699, pior que o Comercial de R$ 599 com 175
 * por DIA.
 */
beforeEach(function () {
    $this->seed([Database\Seeders\SubscriptionPlanSeeder::class, Database\Seeders\PlanoPersonalizadoSeeder::class]);
});

function assinarOfertaParceiro(array $condicoes): User
{
    $admin = User::factory()->create(['is_admin' => true]);
    $dono = User::factory()->create(['credits' => 0]);
    \App\Models\Account::firstOrCreate(['owner_user_id' => $dono->id], ['nome' => 'Conta '.$dono->id]);
    app(AdminAcaoService::class)->atualizarAssinatura($admin, $dono,
        SubscriptionPlan::where('codigo', 'personalizado')->first(), [
            'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
            'condicoes' => $condicoes,
        ], 'Parceria Brasil Salomão');

    return $dono->fresh();
}

it('custa o Comercial com 15% de desconto', function () {
    $comercial = SubscriptionPlan::where('codigo', 'corporativo')->first()->preco_mensal_centavos / 100;

    expect((int) config('ofertas.parceiro_brasil_salomao.mensalidade'))->toBe((int) floor($comercial * 0.85))
        ->toBe(509);
});

it('a oferta grava a cota diária e as condições do Comercial', function () {
    $condicoes = AcordoComercial::condicoesDaOferta('parceiro_brasil_salomao');
    $comercial = SubscriptionPlan::where('codigo', 'corporativo')->first();

    expect($condicoes['modo_consultas'])->toBe('normal')
        ->and($condicoes['beneficios']['escada_ordinarias'])->toBeTrue()
        ->and($condicoes['beneficios']['consultas_inclusas_dia'])->toBe(175)
        ->and($condicoes['beneficios']['cartorio_inclusos_dia'])->toBe(8)
        ->and($condicoes['beneficios']['excedente_cota'])->toBe(0.5)
        ->and($condicoes['beneficios']['desconto_relatorios_pct'])->toBe($comercial->capability('desconto_relatorios_pct'))
        ->and($condicoes['beneficios'])->not->toHaveKey('extraordinarias_margem_centavos')
        ->and($condicoes['cotas']['oabs_monitoradas'])->toBe($comercial->capability('oabs_monitoradas'))
        ->and($condicoes['cotas']['partes_inclusas'])->toBe($comercial->capability('partes_inclusas'));
});

it('a conta do Parceiro gasta a cota do dia, como o Comercial', function () {
    $dono = assinarOfertaParceiro(AcordoComercial::condicoesDaOferta('parceiro_brasil_salomao'));
    $cota = app(FranquiaCota::class);

    expect($cota->limite($dono, EixoFranquia::CONSULTAS))->toBe(175)
        ->and($cota->janelaDiaria($dono, EixoFranquia::CONSULTAS))->toBeTrue()
        ->and($cota->limite($dono, EixoFranquia::CARTORIO))->toBe(8);
});

it('salvar o acordo pelo formulário mantém a cota diária', function () {
    // O formulário posta texto; `validar` é o mesmo filtro do POST administrativo.
    $acordo = AcordoComercial::validar([
        'modo_consultas' => 'normal', 'cenprot_liberado' => true,
        'beneficios' => ['consultas_inclusas_dia' => '175', 'cartorio_inclusos_dia' => '8', 'excedente_cota' => '0,50'],
    ]);

    expect($acordo['beneficios'])->toMatchArray([
        'consultas_inclusas_dia' => 175, 'cartorio_inclusos_dia' => 8, 'excedente_cota' => 0.5,
    ]);
});

it('o formulário do acordo mostra a cota diária da oferta', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    $alvo = User::factory()->create();

    $this->actingAs($admin)
        ->get(route('app.admin.cliente', ['user' => $alvo->id, 'acordo' => 1, 'oferta' => 'parceiro_brasil_salomao']))
        ->assertOk()
        ->assertSee('name="condicoes[beneficios][consultas_inclusas_dia]"', false)
        ->assertSee('value="175"', false)
        ->assertSee('name="condicoes[beneficios][cartorio_inclusos_dia]"', false);
});
