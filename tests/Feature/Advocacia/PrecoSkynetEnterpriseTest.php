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

test('fontes Skynet fora do Corporativo pagam o preço do Gratuito, nunca menos de R$ 1', function () {
    // Investigação de pessoa custa R$ 9,90 no Gratuito. Com a cota diária (08/12/2026) a localização
    // fica fora da cota da escada e sai pela tabela, sem os 30% do Profissional de antes.
    $user = usuarioNoPlanoSkynet('profissional');
    $catalogo = app(CatalogoFontesAvulsas::class);

    foreach (['investigativa_cpf', 'busca_cpf_por_nome', 'titular_telefone', 'titular_email', 'confirmacao_veicular'] as $chave) {
        expect($catalogo->precoDe($chave, [], $user->id))
            ->toBe(max(1.0, $catalogo->precoGratuitoDe($chave)));
    }
});

test('catálogo e views da Investigação mostram fontes próprias inclusas na assinatura Corporativo', function () {
    $user = usuarioNoPlanoSkynet('enterprise');
    config()->set('telegram.ponte.ativa', true);
    foreach (['cpf', 'nome', 'telefone', 'email', 'placa'] as $comando) {
        config()->set("telegram.skynet.comandos.{$comando}", true);
    }

    // O catálogo saiu da 1ª etapa da consulta (26/11/2026: ela é só o alvo); o card incluso no plano é
    // provado no primeiro teste, pela mesma fonte que a etapa de fontes desenha.
    $this->actingAs($user)->get('/app/consultas')->assertOk()->assertDontSee('>Grátis<', false);

    // Preço cheio = o do Gratuito (R$ 9,90 desde 06/10/2026; era R$ 1,00).
    $cheio = fn (string $chave): float => app(CatalogoFontesAvulsas::class)->precoGratuitoDe($chave);
    expect($cheio('busca_cpf_por_nome'))->toBe(9.90);

    $investigacaoHtml = $this->actingAs($user)->get('/app/investigacao')->assertOk()->getContent();
    // "Grátis" continua na página para as portas de CPF/CNPJ e CPF mascarado, que são grátis mesmo.
    expect($investigacaoHtml)
        ->toContain('data-alvo-nome-busca-preco="0.00"')
        ->toContain('data-alvo-nome-busca-preco-cheio="'.number_format($cheio('busca_cpf_por_nome'), 2, '.', '').'"');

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
        ->and($fontes['investigativa_cpf']['preco_cheio'])->toEqual($cheio('investigativa_cpf'))
        ->and($fontes['investigativa_cpf']['incluso_no_plano'])->toBeTrue();
});
