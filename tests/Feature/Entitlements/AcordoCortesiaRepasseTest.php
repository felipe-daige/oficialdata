<?php

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Cartorio\CotacaoRiDigital;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Cortesia total NUNCA cobre repasse de cartório.
 *
 * O acordo de cortesia zera a tabela inteira — é benefício sobre a NOSSA margem. Emolumento não é
 * margem: é dinheiro de terceiro, cotado no cartório e pago pela nossa conta PJ. Zerá-lo não dá
 * desconto, transfere a fatura. A fonte de repasse (`FontePrecoDinamico`) sai ao CUSTO, com margem
 * 0 — o cliente paga o que o cartório cobra, e nada além.
 */
beforeEach(function () {
    $this->seed([SubscriptionPlanSeeder::class, PlanoPersonalizadoSeeder::class]);
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);

    $this->dono = User::factory()->create(['credits' => 100]);
    AccountSubscription::create([
        'user_id' => $this->dono->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', SubscriptionPlan::CODIGO_PERSONALIZADO)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
        'iniciada_em' => now()->subDay(),
        'acordo_personalizado' => [
            'rotulo' => 'Brasil Salomão',
            'modo_consultas' => 'cortesia',
            'cenprot_liberado' => true,
            'beneficios' => [],
            'fontes' => [],
            'termina_em' => now()->addDays(15)->toIso8601String(),
        ],
    ]);
});

function alvoMatricula(): array
{
    return [
        'documento' => '19131243000197',
        'imovel_matricula' => '21916',
        'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga',
        'imovel_uf' => 'SP',
    ];
}

it('zera a fonte de tabela e cobra o emolumento ao custo, sem margem', function () {
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    $catalogo = app(CatalogoFontesAvulsas::class);

    // Fonte de tabela: cortesia é cortesia, inclusive na que tem custo de provedor.
    expect($catalogo->precoDe('crf_fgts', [], $this->dono->id))->toBe(0.0)
        ->and(CustoFonte::de('crf_fgts'))->toBeGreaterThan(0.0)
        // Repasse: emolumento (23,08) + custo da API (0,48), margem 0. Nunca 0,00.
        ->and($catalogo->precoDe('registradores_matricula', alvoMatricula(), $this->dono->id))->toBe(23.56);
});

it('mantém o repasse no orçamento que efetivamente cobra', function () {
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    $orcamento = app(CatalogoFontesAvulsas::class)
        ->precificar(['crf_fgts', 'registradores_matricula'], $this->dono->id, alvoMatricula());

    expect($orcamento['precos']['crf_fgts'])->toBe(0.0)
        ->and($orcamento['precos']['registradores_matricula'])->toBe(23.56)
        ->and($orcamento['total'])->toBe(23.56);
});

it('a exceção escrita por fonte ainda pode zerar o emolumento de propósito', function () {
    $this->mock(CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    $sub = AccountSubscription::where('user_id', $this->dono->id)->first();
    $sub->update(['acordo_personalizado' => array_replace($sub->acordo_personalizado, [
        'fontes' => ['registradores_matricula' => ['modo' => 'cortesia', 'valor' => null]],
    ])]);

    expect(app(CatalogoFontesAvulsas::class)
        ->precoDe('registradores_matricula', alvoMatricula(), $this->dono->fresh()->id))->toBe(0.0);
});

it('não anuncia R$ 0 na vitrine para o que tem emolumento', function () {
    // Sem alvo não há cotação: a vitrine mostra o PISO da fonte, nunca zero.
    expect(app(CatalogoFontesAvulsas::class)->precoDe('registradores_matricula', [], $this->dono->id))
        ->toBeGreaterThan(0.0);
});

it('segue com consumo gratuito, então monitoramento, dossiê e clearance continuam de graça', function () {
    expect(app(EntitlementService::class)->consumoGratuito($this->dono))->toBeTrue()
        ->and(app(\App\Services\Investigacao\DossiePedidoService::class)->precoPara($this->dono))->toBe(0.0)
        ->and(\App\Services\ValidacaoContabilService::custoUnitarioPorTier('basico', $this->dono))->toBe(0.0);
});

it('dá ao acordo o nome negociado, e não o rótulo genérico do plano', function () {
    expect(app(EntitlementService::class)->planFor($this->dono)->nome)->toBe('Brasil Salomão')
        ->and(app(EntitlementService::class)->planFor($this->dono)->codigo)
        ->toBe(SubscriptionPlan::CODIGO_PERSONALIZADO);
});

it('devolve a conta ao Gratuito quando o prazo vence', function () {
    $sub = AccountSubscription::where('user_id', $this->dono->id)->first();
    $sub->update(['acordo_personalizado' => array_replace($sub->acordo_personalizado, [
        'termina_em' => now()->subMinute()->toIso8601String(),
    ])]);

    expect(app(EntitlementService::class)->planFor($this->dono->fresh())->codigo)->toBe('free')
        ->and(AcordoComercial::para($this->dono->fresh()))->toBeNull();
});
