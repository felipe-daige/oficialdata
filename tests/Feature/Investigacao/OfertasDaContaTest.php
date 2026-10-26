<?php

use App\Models\AccountSubscription;
use App\Models\BemEncontrado;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Patrimonio\OfertasPatrimonio;
use App\Support\Bem;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('mostra nas ofertas do bem o preço do plano da conta proprietária', function () {
    $avulso = User::factory()->create();
    $assinante = User::factory()->create();
    $plano = SubscriptionPlan::create([
        'codigo' => 'ofertas_teste', 'nome' => 'Plano de teste com desconto',
        'preco_mensal_centavos' => 4900, 'preco_anual_centavos' => 58800,
        'capabilities' => ['margem_avulsa' => ['tipo' => 'desconto', 'valor' => 50]],
    ]);
    AccountSubscription::create([
        'user_id' => $assinante->id, 'subscription_plan_id' => $plano->id,
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(), 'renova_em' => now()->addMonth(),
    ]);
    $documento = '52998224725';
    $bem = new BemEncontrado(['user_id' => $assinante->id, 'tipo' => Bem::TIPO_IMOVEL_UNIAO]);
    $this->actingAs($avulso); // Autenticação de outra conta não vence a conta do bem.
    $ofertas = app(OfertasPatrimonio::class);
    $precoAvulso = collect($ofertas->catalogo($documento, $avulso->id))->firstWhere('chave', 'spu_certidao_imoveis')['preco'];
    $precoAssinante = collect($ofertas->paraBem($bem, $documento))->firstWhere('chave', 'spu_certidao_imoveis')['preco'];
    expect($precoAvulso)->toBeGreaterThan(0)
        ->and($precoAssinante)->toBeGreaterThan(0)->toBeLessThan($precoAvulso)
        ->and($precoAssinante)->toBe(app(CatalogoFontesAvulsas::class)->precoDe('spu_certidao_imoveis', ['documento' => $documento], $assinante->id));
});
