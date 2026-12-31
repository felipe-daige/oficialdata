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
    // Trial empresta os RECURSOS do Corporativo; preço de custo e R$ 0 são da assinatura paga
    // (TrialCorporativoTest). A investigativa segura o piso de R$ 1,00; o CRF, cuja tabela ficou
    // abaixo de um real, cobra a tabela, nunca o custo.
    // Esta prova mede preço avulso, fora das gratuidades explícitas do plano.
    $plano = SubscriptionPlan::where('codigo', 'enterprise')->first();
    $caps = $plano->capabilities;
    $caps['fontes_inclusas'] = [];
    unset($caps['consultas_inclusas_mes'], $caps['certidoes_inclusas_mes']);
    $plano->update(['capabilities' => $caps]);
    $this->donoAcordo->update(['trial_used' => true, 'trial_started_at' => now(), 'trial_expires_at' => now()->addDays(30)]);
    foreach ([true, false] as $trial) {
        if (! $trial) {
            $this->donoAcordo->update(['trial_expires_at' => now()->subSecond()]);
            AccountSubscription::create(['user_id' => $this->donoAcordo->id, 'subscription_plan_id' => SubscriptionPlan::where('codigo', 'enterprise')->value('id'), 'status' => 'ativa', 'ciclo' => 'mensal']);
        }
        foreach ([[], ['canal' => 'api']] as $alvo) {
            $catalogo = app(CatalogoFontesAvulsas::class);
            $precos = $catalogo->precificar(['investigativa_cpf', 'crf_fgts'], $this->donoAcordo->id, $alvo);
            if (! $trial && $alvo !== []) {
                // Na API o canal vence o tier na fonte publicada como API: a investigativa paga a faixa
                // (comPisoDaApi, 08/11/2026). O CRF não é API própria e segue ao custo.
                $faixa = \App\Support\Api\FaixaPrecoApi::precoDe('investigativa_cpf', false, $this->donoAcordo->id, $alvo);
                expect($precos['precos'])->toMatchArray(['investigativa_cpf' => $faixa, 'crf_fgts' => round(CustoFonte::de('crf_fgts'), 2)]);

                continue;
            }
            expect($precos['precos']['investigativa_cpf'])->toBe($trial ? 19.9 : 0.0);
            $trial
                ? expect($precos['precos']['crf_fgts'])->toBeGreaterThan(round(CustoFonte::de('crf_fgts'), 2))
                : expect($precos['precos']['crf_fgts'])->toBe(round(CustoFonte::de('crf_fgts'), 2));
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
    $precos = app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts', 'investigativa_cpf', 'protestos'], $this->donoAcordo->id);
    expect($precos['precos'])->toMatchArray(['crf_fgts' => round(CustoFonte::de('crf_fgts'), 2), 'investigativa_cpf' => 0.55, 'protestos' => 0.0]);
    // Na API, valor negociado abaixo da faixa do canal sobe até ela: a faixa é piso do acordo
    // (CatalogoFontesAvulsas::comPisoDaApi, 08/11/2026). Investigativa é revenda: R$ 0,66.
    $api = app(CatalogoFontesAvulsas::class)->precificar(['investigativa_cpf'], $this->donoAcordo->id, ['canal' => 'api']);
    expect($api['precos']['investigativa_cpf'])->toBe(max(0.55, \App\Support\Api\FaixaPrecoApi::precoDe('investigativa_cpf', false, $this->donoAcordo->id, ['canal' => 'api'])));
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
    $this->actingAs($this->adminAcordo)->get(route('app.admin.cliente', ['user' => $this->donoAcordo->id, 'acordo' => 1]))
        ->assertOk()->assertSee('Exceções de Cobrança por Fonte')->assertSee('Benefícios e Limites da Conta');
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
    expect(app(CatalogoFontesAvulsas::class)->precificar(['crf_fgts'], $this->donoAcordo->id)['total'])->toBe(0.4); // Sem custo conhecido, conserva a tabela da fonte.
});

it('repassa cotação real de cartório sem margem no acordo ao custo; a API soma só o piso da chamada', function () {
    // Decisão do Felipe (06/12/2026): na API o acordo ao custo MANTÉM o piso de R$ 0,30 por chamada
    // (`api.preco_consulta`). A tela repassa o custo puro; a API, custo + piso.
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);
    $alvo = ['documento' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];
    foreach ([[null, 23.56], ['api', 23.86]] as [$canal, $esperado]) {
        $preco = app(CatalogoFontesAvulsas::class)->precificar(['registradores_matricula'], $this->donoAcordo->id, $alvo + ['canal' => $canal]);
        expect($preco['total'])->toBe($esperado);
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

it('preço de custo com imposto e taxa: custo ÷ (1 − %), grátis segue grátis e cartório segue puro', function () {
    // Acordo da Fabiana (Brasil Salomão), 2026-10-08: "preço de custo" para o cliente, mas o
    // custo inclui o imposto e a taxa que incidem sobre a venda — sem isso cada consulta perde ~15%.
    $this->payloadAcordo['condicoes']['custo_com_impostos'] = '1';
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)->shouldReceive('emolumento')->andReturn(23.08);

    $fator = 1 / (1 - config('advocacia.custo_impostos_taxas_pct') / 100);
    $catalogo = app(CatalogoFontesAvulsas::class);
    $alvoCartorio = ['documento' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => '1', 'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP'];

    expect(AcordoComercial::para($this->donoAcordo->fresh())['custo_com_impostos'])->toBeTrue()
        ->and($catalogo->precoDe('protestos', [], $this->donoAcordo->id))->toBe(round(CustoFonte::de('protestos') * $fator, 2))
        ->and($catalogo->precoDe('protestos', [], $this->donoAcordo->id))->toBe(2.12)
        ->and($catalogo->precoDe('cadastro', [], $this->donoAcordo->id))->toBe(0.0)
        ->and($catalogo->precificar(['registradores_matricula'], $this->donoAcordo->id, $alvoCartorio)['total'])->toBe(23.56);
});

it('preço de custo sem a marca de imposto continua sendo o custo puro', function () {
    $this->actingAs($this->adminAcordo)->post($this->urlAcordo, $this->payloadAcordo)->assertSessionHasNoErrors();

    expect(AcordoComercial::para($this->donoAcordo->fresh())['custo_com_impostos'] ?? false)->toBeFalse()
        ->and(app(CatalogoFontesAvulsas::class)->precoDe('protestos', [], $this->donoAcordo->id))->toBe(round(CustoFonte::de('protestos'), 2));
});
