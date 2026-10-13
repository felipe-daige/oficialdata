<?php

use App\Models\AccountSubscription;
use App\Models\Investigacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\FonteRegistry;
use Database\Seeders\SubscriptionPlanSeeder;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function usuarioNoPlanoSkynet(string $codigo): User
{
    (new SubscriptionPlanSeeder)->run();

    $user = User::factory()->create(['is_admin' => true]);
    AccountSubscription::create([
        'user_id' => $user->id,
        'subscription_plan_id' => SubscriptionPlan::where('codigo', $codigo)->value('id'),
        'status' => 'ativa',
        'ciclo' => 'mensal',
    ]);

    return $user;
}

test('todas as fontes registradas do provider Skynet são gratuitas na assinatura Corporativo', function () {
    $user = usuarioNoPlanoSkynet('enterprise');
    $catalogo = app(CatalogoFontesAvulsas::class);

    $fontesSkynet = collect(app(FonteRegistry::class)->todas())
        ->filter(fn ($fonte) => $fonte->provider() === 'skynet')
        ->keys()
        ->sort()
        ->values()
        ->all();

    // Guarda de completude: fonte Telegram nova precisa entrar na capability do plano máximo.
    expect($fontesSkynet)->toBe([
        'busca_cpf_por_nome',
        'confirmacao_veicular',
        'investigativa_cpf',
        'titular_email',
        'titular_telefone',
    ]);

    foreach ($fontesSkynet as $chave) {
        expect($catalogo->precoDe($chave, [], $user->id))->toBe(0.0);
    }

    $cards = collect($catalogo->grupos(null, $user->id))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave');

    foreach ($fontesSkynet as $chave) {
        expect($cards->get($chave)['preco'])->toBe(0.0)
            ->and($cards->get($chave)['incluso_no_plano'])->toBeTrue();
    }

    $orcamento = $catalogo->precificar($fontesSkynet, $user->id);

    expect($orcamento['total'])->toBe(0.0)
        ->and(array_unique(array_values($orcamento['precos'])))->toBe([0.0]);
});

test('fontes Skynet fora do Corporativo pagam o Gratuito com o desconto do plano, nunca menos de R$ 1', function () {
    // 2026-10-06: investigação de pessoa custa R$ 9,90 no Gratuito; o Pro leva 40% de desconto.
    $user = usuarioNoPlanoSkynet('profissional');
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (['investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular'] as $chave) {
        expect($catalogo->precoDe($chave, [], $user->id))
            ->toBe(max(1.0, round($catalogo->precoGratuitoDe($chave) * 0.60, 2)));
    }
});

test('catálogo e views da Investigação mostram fontes próprias inclusas na assinatura Corporativo', function () {
    $user = usuarioNoPlanoSkynet('enterprise');
    config()->set('telegram.ponte.ativa', true);
    foreach (['cpf', 'nome', 'telefone', 'email', 'placa'] as $comando) {
        config()->set("telegram.skynet.comandos.{$comando}", true);
    }

    $catalogoHtml = $this->actingAs($user)->get('/app/consultas?fluxo=alvos')->assertOk()->getContent();
    expect($catalogoHtml)
        ->toContain(\App\Support\Dinheiro::brl(1))
        ->not->toContain('>Grátis<');

    $investigacaoHtml = $this->actingAs($user)->get('/app/investigacao')->assertOk()->getContent();
    expect($investigacaoHtml)
        ->toContain('data-alvo-nome-busca-preco="0.00"')
        ->toContain('data-alvo-nome-busca-preco-cheio="1.00"')
        ->not->toContain('>Grátis<');

    $investigacao = Investigacao::create([
        'user_id' => $user->id,
        'nome' => 'Pessoa Teste',
        'alvo_documento' => '52998224725',
    ]);

    $fontes = collect($this->actingAs($user)
        ->getJson('/app/investigacao/'.$investigacao->id.'/catalogo?documento=52998224725')
        ->assertOk()
        ->json('grupos'))
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->keyBy('chave');

    expect($fontes['investigativa_cpf']['preco'])->toEqual(0)
        ->and($fontes['investigativa_cpf']['preco_cheio'])->toEqual(1)
        ->and($fontes['investigativa_cpf']['incluso_no_plano'])->toBeTrue();
});
