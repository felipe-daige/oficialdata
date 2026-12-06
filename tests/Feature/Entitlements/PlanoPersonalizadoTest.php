<?php

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Entitlements\EntitlementService;
use App\Services\Investigacao\DossiePedidoService;
use App\Services\Monitoramento\PrecoMonitoramento;
use App\Services\Monitoramento\VigilanciaPartes;
use App\Services\SaldoService;
use App\Services\ValidacaoContabilService;
use Database\Seeders\PlanoPersonalizadoSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 1, 31)->setTime(12, 0));
    $this->seed([SubscriptionPlanSeeder::class, PlanoPersonalizadoSeeder::class]);
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->clientePlano = User::factory()->create(['credits' => 0]);
    $this->planoPrivado = SubscriptionPlan::where('codigo', 'personalizado')->firstOrFail();
    $this->conceder = function (array $dados = []) {
        app(AdminAcaoService::class)->atualizarAssinatura(
            $this->admin, $this->clientePlano, $this->planoPrivado,
            array_merge(['status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(), 'mensalidade_reais' => null, 'duracao_meses' => null, 'condicoes' => ['modo_consultas' => 'cortesia', 'cenprot_liberado' => true]], $dados),
            'Concessão personalizada para teste',
        );

        return $this->clientePlano->fresh()->subscription;
    };
});

test('admin concede o mesmo plano com preço e prazo independentes por usuário', function ($meses, $valor, $centavos, $fim) {
    $sub = ($this->conceder)(['duracao_meses' => $meses, 'mensalidade_reais' => $valor]);
    expect($sub->acordo_personalizado['mensalidade_centavos'])->toBe($centavos)
        ->and($sub->acordo_personalizado['duracao_meses'])->toBe($meses)
        ->and(substr($sub->acordo_personalizado['termina_em'], 0, 10))->toBe($fim)
        ->and($sub->mp_preapproval_id)->toBeNull()
        ->and($sub->proximo_grant_em)->toBeNull()
        ->and($this->clientePlano->fresh()->credits)->toBe(0.0);
    $this->assertDatabaseHas('admin_action_logs', ['target_user_id' => $this->clientePlano->id, 'acao' => 'assinatura_editar']);
})->with([[1, 0, 0, '2026-02-28'], [12, 0, 0, '2027-01-31'], [3, 1000, 100000, '2026-04-30']]);

test('preço indeterminado não se confunde com mensalidade gratuita', function () {
    $sub = ($this->conceder)();
    expect($sub->acordo_personalizado['mensalidade_centavos'])->toBeNull()
        ->and($sub->acordo_personalizado['termina_em'])->toBeNull();
    $sub = ($this->conceder)(['mensalidade_reais' => 0]);
    expect($sub->acordo_personalizado['mensalidade_centavos'])->toBe(0);
});

test('acordo personalizado herda as cotas do Comercial e mantém nome e benefícios negociados', function () {
    ($this->conceder)(['condicoes' => [
        'rotulo' => 'Escritório Parceiro',
        'modo_consultas' => 'cortesia',
        'cenprot_liberado' => true,
        'beneficios' => ['armazenamento_mb' => 600000],
    ]]);

    $cliente = $this->clientePlano->fresh();
    $plano = app(EntitlementService::class)->planFor($cliente);
    expect($plano->codigo)->toBe('personalizado')
        ->and($plano->nome)->toBe('Escritório Parceiro')
        ->and($plano->assentos_inclusos)->toBe(9999)
        ->and($plano->capability('armazenamento_mb'))->toBe(600000)
        ->and($plano->capability('consultas_inclusas_mes'))->toBe(200)
        ->and($plano->capability('certidoes_inclusas_mes'))->toBe(200)
        ->and($plano->capability('processos_monitorados_inclusos'))->toBe(150)
        ->and($plano->capability('oabs_monitoradas'))->toBe(10)
        ->and(app(EntitlementService::class)->consumoGratuito($cliente))->toBeTrue();
});

test('troca de plano zera o saldo mensal legado sem mexer no saldo disponível', function () {
    $legado = SubscriptionPlan::where('codigo', 'enterprise')->firstOrFail();
    $comercial = SubscriptionPlan::where('codigo', 'corporativo')->firstOrFail();
    $cliente = $this->clientePlano;
    app(SaldoService::class)->add($cliente, 15, 'manual_add');

    app(AdminAcaoService::class)->atualizarAssinatura($this->admin, $cliente, $legado, [
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
    ], 'Contrato legado para teste');
    $cliente->subscription->update(['saldo_mensal_contratado' => 750]);

    app(AdminAcaoService::class)->atualizarAssinatura($this->admin, $cliente, $comercial, [
        'status' => 'ativa', 'ciclo' => 'mensal', 'iniciada_em' => now(),
    ], 'Migração para Comercial');

    expect($cliente->fresh()->subscription->plan->codigo)->toBe('corporativo')
        ->and($cliente->fresh()->subscription->saldoMensalDevido())->toBe(0.0)
        ->and(app(SaldoService::class)->getBalance($cliente))->toBe(15.0);
});

/**
 * Cortesia zera a TABELA inteira, na tela e na API — e para no repasse de cartório, que é dinheiro
 * de terceiro (ver `AcordoComercial::regra`). Até 2026-09-10 este teste exigia zero também ali, e
 * era a regra que estava errada: o acordo entregava a matrícula de graça com a fatura do cartório
 * na nossa conta PJ.
 */
test('todas as fontes de tabela ficam gratuitas, na tela e na API, sem tocar no saldo', function () {
    ($this->conceder)();
    $catalogo = app(CatalogoFontesAvulsas::class);
    $chaves = array_values(array_filter(
        array_keys((array) config('advocacia.catalogo_fontes')),
        // Fora: repasse de cartório e fonte com custo de terceiro em parte das UFs (CND estadual e
        // o apelido administrativo dela), que a cortesia também não zera.
        fn (string $chave) => ! \App\Support\Consultas\AcordoComercial::ehRepasse($chave)
            && ! \App\Support\Consultas\AcordoComercial::ehCustoParcialPorUf(
                $chave === \App\Support\Consultas\CndEstadualAdministrativa::CHAVE ? 'cnd_estadual' : $chave),
    ));
    expect($chaves)->not->toBeEmpty();
    foreach ($chaves as $chave) {
        expect($catalogo->precoDe($chave, [], $this->clientePlano->id))->toBe(0.0, "tela: {$chave}");
        expect($catalogo->precoDe($chave, ['canal' => 'api'], $this->clientePlano->id))->toBe(0.0, "api: {$chave}");
    }
    $orcamento = $catalogo->precificar($chaves, $this->clientePlano->id);
    expect($orcamento['total'])->toBe(0.0)
        ->and(array_unique(array_values($orcamento['precos'])))->toBe([0.0]);
    $saldo = app(SaldoService::class);
    expect($saldo->hasEnough($this->clientePlano, $orcamento['total']))->toBeTrue()
        ->and($saldo->deduct($this->clientePlano, $orcamento['total']))->toBeTrue();
    $saldo->add($this->clientePlano, $orcamento['total'], 'consulta_refund');
    expect($this->clientePlano->fresh()->credits)->toBe(0.0);
    $this->assertDatabaseMissing('credit_transactions', ['user_id' => $this->clientePlano->id]);
});

test('a cortesia para no emolumento: repasse de cartório sai ao custo, com margem zero', function () {
    ($this->conceder)();
    $this->mock(\App\Services\Consultas\Cartorio\CotacaoRiDigital::class)
        ->shouldReceive('emolumento')->andReturn(23.08);
    config()->set('advocacia.fontes_publicas_liberadas', ['registradores_matricula']);
    $alvo = [
        'documento' => '19131243000197', 'imovel_matricula' => '21916', 'imovel_cartorio' => '1',
        'imovel_municipio' => 'Taquaritinga', 'imovel_uf' => 'SP',
    ];
    $catalogo = app(CatalogoFontesAvulsas::class);

    // Emolumento (23,08) + custo da API do ONR (0,48), sem um centavo de margem nossa.
    expect($catalogo->precoDe('registradores_matricula', $alvo, $this->clientePlano->id))->toBe(23.56)
        ->and($catalogo->precificar(['cadastro', 'registradores_matricula'], $this->clientePlano->id, $alvo))
        ->toMatchArray(['precos' => ['cadastro' => 0.0, 'registradores_matricula' => 23.56], 'total' => 23.56]);
});

test('Clearance dossiê e monitoramentos respeitam o consumo incluso', function () {
    ($this->conceder)();
    $user = $this->clientePlano->fresh();
    expect(ValidacaoContabilService::custoUnitarioPorTier('basico', $user))->toBe(0.0)
        ->and(ValidacaoContabilService::custoUnitarioPorTier('full', $user))->toBe(0.0)
        ->and(app(DossiePedidoService::class)->precoPara($user))->toBe(0.0)
        ->and(app(PrecoMonitoramento::class)->porVarreduraDe($user, 'tjsp_primeiro_grau'))->toBe(0.0)
        ->and(array_unique(array_values(app(VigilanciaPartes::class)->precos($user))))->toBe([0.0]);
});

test('início futuro término e cancelamento não liberam consultas', function () {
    $sub = ($this->conceder)(['iniciada_em' => now()->addDay(), 'duracao_meses' => 1]);
    $entitlements = app(EntitlementService::class);
    expect($entitlements->consumoGratuito($this->clientePlano->fresh()))->toBeFalse();
    $this->travelTo($sub->iniciada_em);
    expect($entitlements->consumoGratuito($this->clientePlano->fresh()))->toBeTrue();
    $this->travelTo(\Carbon\Carbon::parse($sub->acordo_personalizado['termina_em']));
    expect($entitlements->consumoGratuito($this->clientePlano->fresh()))->toBeFalse();
    $this->artisan('assinatura:expirar-personalizados')->assertSuccessful();
    expect($sub->fresh()->status)->toBe('cancelada');
    $this->travelTo($sub->iniciada_em);
    expect($entitlements->consumoGratuito($this->clientePlano->fresh()))->toBeFalse();
});

test('outros usuários preservam o preço e personalizado não entra no checkout', function () {
    ($this->conceder)();
    $outro = User::factory()->create();
    expect(app(CatalogoFontesAvulsas::class)->precoDe('protestos', [], $outro->id))->toBeGreaterThan(0.0)
        ->and(ValidacaoContabilService::custoUnitarioPorTier('basico', $outro))->toBe(1.0);
    $this->planoPrivado->update(['is_active' => true]);
    expect(SubscriptionPlan::allActive()->contains('codigo', 'personalizado'))->toBeFalse();
    expect(fn () => app(\App\Actions\Asaas\CriarAssinaturaAsaas::class)->execute($outro, 'personalizado', 'mensal', '24971563792'))
        ->toThrow(\RuntimeException::class, 'Plano não assinável.');
});

test('admin salva acordo pela tela e usuário comum não consegue concedê-lo', function () {
    $payload = ['subscription_plan_id' => $this->planoPrivado->id, 'status' => 'ativa', 'ciclo' => 'mensal', 'duracao_meses' => 3, 'mensalidade_reais' => 1000, 'motivo' => 'Acordo individual'];
    $url = '/app/admin/usuarios/'.$this->clientePlano->id.'/assinatura';
    $this->actingAs($this->clientePlano)->post($url, $payload)->assertForbidden();
    $this->actingAs($this->admin)->post($url, $payload)->assertSessionHasNoErrors();
    expect($this->clientePlano->fresh()->subscription->acordo_personalizado['mensalidade_centavos'])->toBe(100000);
    $this->post($url, array_replace($payload, ['duracao_meses' => 0, 'mensalidade_reais' => -1]))
        ->assertSessionHasErrors(['duracao_meses', 'mensalidade_reais']);
});

test('conceder o personalizado não apaga em silêncio o vínculo com a assinatura do Asaas', function () {
    // A oferta Parceiro é personalizado COM assinatura Asaas (conta 553): o admin edita o acordo
    // sem perder o vínculo que renova pelo webhook. Até 2026-10-20 a guarda era do Mercado Pago.
    $sub = ($this->conceder)();
    $sub->update(['asaas_subscription_id' => 'sub_externa']);
    ($this->conceder)(['mensalidade_reais' => 0]);
    expect($sub->fresh()->asaas_subscription_id)->toBe('sub_externa');
});
