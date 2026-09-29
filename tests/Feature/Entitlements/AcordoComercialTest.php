<?php

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\AcordoComercial;
use App\Support\Consultas\CustoFonte;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([SubscriptionPlanSeeder::class, PlanoPersonalizadoSeeder::class]);
    $this->adminAcordo = User::factory()->create(['is_admin' => true]);
    $this->donoAcordo = User::factory()->create(['credits' => 20]);
    $this->urlAcordo = '/app/admin/usuarios/'.$this->donoAcordo->id.'/assinatura';
    $this->payloadAcordo = [
        'subscription_plan_id' => SubscriptionPlan::where('codigo', 'personalizado')->value('id'),
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now()->toDateTimeString(),
        'termina_em' => now()->addDays(45)->toDateTimeString(),
        'motivo' => 'Avaliação comercial individual',
        'condicoes' => ['modo_consultas' => 'custo', 'cenprot_liberado' => true],
    ];
});

it('distingue trial com piso de um real da assinatura Corporativo ao custo', function () {
    $this->donoAcordo->update(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(30)]);
    foreach ([true, false] as $trial) {
        if (! $trial) {
            $this->donoAcordo->update(['trial_expires_at' => now()->subSecond()]);
            AccountSubscription::create(['user_id' => $this->donoAcordo->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
        }
        foreach ([[], ['canal' => 'api']] as $alvo) {
            $catalogo = app(CatalogoFontesAvulsas::class);
            $precos = $catalogo->precificar(['investigativa_cpf', 'crf_fgts'], $this->donoAcordo->id, $alvo);
            expect($precos['precos']['investigativa_cpf'])->toBe($trial ? 1.0 : 0.0)
                ->and($precos['precos']['crf_fgts'])->toBe($trial ? 1.0 : round(CustoFonte::de('crf_fgts'), 2));
        }
        expect(app(CatalogoFontesAvulsas::class)->precoDe('cadastro', [], $this->donoAcordo->id))->toBe(0.0);
    }
});

it('admin salva acordo misto e preços coincidem na vitrine, orçamento e API', function () {
    $this->payloadAcordo['condicoes']['fontes'] = [
        'crf_fgts' => ['modo' => 'custo'],
        'investigativa_cpf' => ['modo' => 'fixo', 'valor' => 0.55],
        'protestos' => ['modo' => 'cortesia'],
        'participacao_societaria' => ['modo' => 'fixo', 'valor' => 2.0],
    ];
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    foreach ([[], ['canal' => 'api']] as $alvo) {
        $precos = app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts', 'investigativa_cpf', 'protestos'], $this->donoAcordo->id, $alvo);
        expect($precos['precos'])->toMatchArray(['crf_fgts' => round(CustoFonte::de('crf_fgts'), 2), 'investigativa_cpf' => 0.55, 'protestos' => 0.0]);
    }
    $fontes = collect(app(CatalogoFontesAvulsas::class)->grupos(null, $this->donoAcordo->id))->pluck('fontes')->flatten(1)->keyBy('chave');
    expect($fontes['investigativa_cpf']['preco'])->toBe(0.55);
    expect($fontes['participacao_societaria']['preco'])->toBe(2.0)
        ->and($fontes['participacao_societaria']['incluso_no_plano'])->toBeFalse();
    $this->assertDatabaseHas('admin_action_logs', ['target_user_id' => $this->donoAcordo->id, 'acao' => 'assinatura_editar']);
});

it('cortesia com exceção cobrada não zera a exceção', function () {
    $this->payloadAcordo['condicoes']['modo_consultas'] = 'cortesia';
    $this->payloadAcordo['condicoes']['fontes'] = ['crf_fgts' => ['modo' => 'fixo', 'valor' => 2.75]];
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $precos = app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts', 'investigativa_cpf'], $this->donoAcordo->id);
    expect($precos['total'])->toBe(2.75)->and($precos['precos']['investigativa_cpf'])->toBe(0.0);
});

it('herda acordo da conta e encerra os benefícios exatamente no prazo', function () {
    $this->payloadAcordo['condicoes']['beneficios'] = ['assentos' => 80, 'armazenamento_mb' => 999, 'api_tokens' => false];
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $conta = app(AccountService::class)->ensureForOwner($this->donoAcordo)->account;
    $membro = User::factory()->create();
    AccountMember::create(['account_id' => $conta->id, 'user_id' => $membro->id, 'papel' => 'operador']);
    $plano = app(EntitlementService::class)->planFor($membro->fresh());
    expect($plano->assentos_inclusos)->toBe(80)->and($plano->capability('armazenamento_mb'))->toBe(999)
        ->and($plano->capability('api_tokens'))->toBeFalse()
        ->and(AcordoComercial::para($membro)['modo_consultas'])->toBe('custo');
    $this->travelTo(\Carbon\Carbon::parse($this->payloadAcordo['termina_em']));
    expect(AcordoComercial::para($membro->fresh()))->toBeNull()
        ->and(app(EntitlementService::class)->planFor($membro->fresh())->codigo)->toBe('free');
});

it('admin libera Cenprot no acordo mesmo com trial e pode revogar', function () {
    config()->set('advocacia.fontes_exigem_deposito', ['protestos']);
    $this->donoAcordo->update(['trial_used' => true, 'trial_expires_at' => now()->addDays(30)]);
    expect(\App\Support\Consultas\ExigeDeposito::bloqueada('protestos', $this->donoAcordo->id))->toBeTrue();
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    expect(\App\Support\Consultas\ExigeDeposito::bloqueada('protestos', $this->donoAcordo->id))->toBeFalse();
    $this->payloadAcordo['condicoes']['cenprot_liberado'] = false;
    $this->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    expect(\App\Support\Consultas\ExigeDeposito::bloqueada('protestos', $this->donoAcordo->id))->toBeTrue();
});

it('rejeita fonte desconhecida, preço fixo vazio e término anterior ao início', function () {
    $this->actingAs($this->adminAcordo);
    foreach ([['nao_existe' => ['modo' => 'cortesia']], ['crf_fgts' => ['modo' => 'fixo']]] as $fontes) {
        $dados = $this->payloadAcordo;
        $dados['condicoes']['fontes'] = $fontes;
        $this->post($this->urlAcordo, $dados)->assertSessionHasErrors('condicoes');
    }
    $this->payloadAcordo['termina_em'] = now()->subDay()->toDateTimeString();
    $this->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasErrors('subscription_plan_id');
    expect($this->donoAcordo->fresh()->subscription)->toBeNull();
});

it('usuário comum não altera acordo e admin encontra os controles', function () {
    $this->actingAs($this->donoAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertForbidden();
    $this->actingAs($this->adminAcordo)->get('/app/admin/usuarios/'.$this->donoAcordo->id)
        ->assertOk()->assertSee('Exceções de cobrança por fonte')->assertSee('Benefícios e limites da conta');
});

it('acordo novo sem condições explícitas não concede cortesia', function () {
    unset($this->payloadAcordo['condicoes']);
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    expect(AcordoComercial::para($this->donoAcordo)['modo_consultas'])->toBe('normal');
});

it('preserva cortesia legada já concedida e usa tabela quando custo é desconhecido', function () {
    AccountSubscription::create(['user_id' => $this->donoAcordo->id, 'subscription_plan_id' => $this->payloadAcordo['subscription_plan_id'], 'status' => 'ativa', 'ciclo' => 'mensal']);
    expect(app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts'], $this->donoAcordo->id)['total'])->toBe(0.0);
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    foreach (['custo_provedor', 'custo_provedor_ciclo', 'custo_provedor_tabela'] as $tabela) {
        config()->set('advocacia.'.$tabela.'.crf_fgts', null);
    }
    expect(app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts'], $this->donoAcordo->id)['total'])->toBeGreaterThanOrEqual(1.0);
});

it('repassa cotação real de cartório sem margem também na API do acordo ao custo', function () {
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);
    $alvo = ['documento' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    foreach ([null, 'api'] as $canal) {
        $preco = app(CatalogoFontesAvulsas::class)->precificar(['registradores_matricula'], $this->donoAcordo->id, $alvo + ['canal' => $canal]);
        expect($preco['total'])->toBe(23.56);
    }
});

it('permite estender sem novo saldo e revogar o acordo', function () {
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $this->payloadAcordo['termina_em'] = now()->addYears(20)->toDateTimeString();
    $this->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    expect(\Carbon\Carbon::parse(AcordoComercial::para($this->donoAcordo)['termina_em'])->year)->toBe(now()->year + 20)
        ->and($this->donoAcordo->fresh()->credits)->toBe(20.0);
    $this->payloadAcordo['status'] = 'cancelada';
    $this->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    expect(AcordoComercial::para($this->donoAcordo->fresh()))->toBeNull();
});

it('o admin libera a relação completa pelo acordo: teto de páginas próprio, e 0 = sem teto', function () {
    // É o outro lado do aviso "fale com o suporte" da relação acima do teto (2026-09-23).
    $this->payloadAcordo['condicoes']['beneficios'] = ['teto_paginas' => 0];
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();

    expect(App\Support\Consultas\AcordoComercial::para($this->donoAcordo->fresh())['beneficios']['teto_paginas'])->toBe(0);
});
