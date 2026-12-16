<?php

use App\Models\SubscriptionPlan;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

test('os três investigativos nascem com os números da spec e a base do Gratuito', function () {
    (new SubscriptionPlanSeeder)->run();
    $free = SubscriptionPlan::where('codigo', 'free')->firstOrFail();

    // Localização por DIA desde 08/12/2026 (5 e 15); o Ilimitado já era diário (uso justo de 50).
    $esperado = [
        'investigacao_50' => [4900, 5, false, null, 10, 1, 15, 30],
        'investigacao_100' => [9900, 15, false, null, 30, 2, 30, 50],
        'investigacao_ilimitado' => [19900, null, true, 50, 60, 3, 50, 70],
    ];
    foreach ($esperado as $codigo => [$mensal, $loc, $ilimitada, $teto, $credito, $assentos, $descontoRelatorios, $descontoConsultas]) {
        $p = SubscriptionPlan::where('codigo', $codigo)->firstOrFail();
        expect($p->categoria())->toBe(SubscriptionPlan::CATEGORIA_INVESTIGATIVO, $codigo)
            ->and($p->preco_mensal_centavos)->toBe($mensal)
            ->and($p->preco_anual_centavos)->toBe($mensal * 12)
            ->and($p->is_active)->toBeTrue()
            ->and($p->assentos_inclusos)->toBe($assentos)
            ->and($p->capability('localizacao_inclusas_dia'))->toBe($loc)
            ->and($p->capability('localizacao_inclusas_mes'))->toBeNull()
            ->and($p->capability('localizacao_ilimitada'))->toBe($ilimitada)
            ->and($p->capability('localizacao_teto_dia'))->toBe($teto)
            ->and($p->capability('credito_inclusas_mes'))->toBe($credito)
            // Nada jurídico além do Gratuito.
            ->and($p->capability('escada_ordinarias'))->toBeNull()
            ->and($p->capability('consultas_inclusas_mes'))->toBeNull()
            ->and($p->capability('oabs_monitoradas'))->toBe($free->capability('oabs_monitoradas'))
            ->and($p->capability('api_tokens'))->toBeFalse();
        expect([$p->capability('margem_avulsa'), $p->capability('desconto_relatorios_pct')])
            ->toBe([['tipo' => 'desconto', 'valor' => $descontoConsultas], $descontoRelatorios], $codigo);
    }
    expect(SubscriptionPlan::where('codigo', 'essencial')->firstOrFail()->categoria())->toBe(SubscriptionPlan::CATEGORIA_JURIDICO);
});

test('a vitrine lista os jurídicos e depois os investigativos; o integrador saiu em 07/12/2026', function () {
    (new SubscriptionPlanSeeder)->run();

    expect(SubscriptionPlan::allActive()->pluck('codigo')->all())->toBe([
        'free', 'essencial', 'profissional', 'escritorio', 'corporativo',
        'investigacao_50', 'investigacao_100', 'investigacao_ilimitado',
    ]);
});

test('planos:semear grava só os códigos pedidos', function () {
    $this->artisan('planos:semear', ['codigos' => ['investigacao_50']])->assertSuccessful();

    expect(SubscriptionPlan::pluck('codigo')->all())->toBe(['investigacao_50']);
    $this->artisan('planos:semear', ['codigos' => ['nao_existe']])->assertFailed();
});
