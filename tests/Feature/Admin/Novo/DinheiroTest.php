<?php

use App\Models\MercadoPagoPayment;
use App\Models\ProvedorCusto;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\HoraBr;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    // O app-test traz token falso da IPRoyal e da Sollos: sem zerar, a tela sairia para a rede.
    config()->set('provedores.iproyal.token', '');
    config()->set('consultas.providers.sollos.token', '');
});

it('restringe Dinheiro aos administradores', function () {
    $this->get(route('app.admin.dinheiro'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get(route('app.admin.dinheiro'))->assertForbidden();
});

it('carrega Dinheiro e os formulários de caixa sem chamar provedores', function () {
    Http::fake();
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro'))->assertOk()
        ->assertSee('Entrou no mês')
        ->assertSee('Assinaturas')
        ->assertSee('Notas fiscais')
        ->assertSee('Caixa dos provedores')
        ->assertSee(route('app.admin.provedores.saldo'), false)
        ->assertSee(route('app.admin.provedores.mensalidade'), false)
        ->assertSee(route('app.admin.provedores.pos-pago'), false)
        ->assertSee(route('app.admin.provedores.custo'), false);

    Http::assertNothingSent();
});

it('🔴 lê a IPRoyal como a tela antiga: pagamento registrado vencido não vira "Mensalidade, vencida"', function () {
    $this->travelTo('2026-12-01 12:00:00');
    config()->set('provedores.iproyal.token', 'token-de-teste');
    Http::fake([
        'resi-api.iproyal.com/v1/me' => Http::response(['available_traffic' => 1.46511]),
        'apid.iproyal.com/v1/reseller/balance' => Http::response('0.2'),
        'apid.iproyal.com/v1/reseller/orders*' => Http::response(['data' => [
            ['id' => 87736083, 'status' => 'confirmed', 'expire_date' => '2026-12-26 21:48:04', 'auto_extend_settings' => ['is_enabled' => true]],
        ]]),
    ]);
    $mensalidades = app(\App\Services\Provedores\MensalidadeProvedorService::class);
    $mensalidades->registrarPagamento('iproyal_residencial', 7.00, now()->subDays(63));
    $mensalidades->registrarPagamento('iproyal_isp', 2.80, now()->subDays(63));

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro'))->assertOk()
        ->assertViewHas('caixa', fn ($caixa) => collect($caixa['mensalidades'])
            ->whereIn('provedor', ['iproyal_residencial', 'iproyal_isp'])
            ->every(fn ($m) => $m['estado'] === \App\Services\Provedores\MensalidadeProvedorService::ESTADO_EM_DIA))
        ->assertDontSee('Mensalidade, vencida');

    Http::assertSent(fn ($r) => $r->url() === 'https://resi-api.iproyal.com/v1/me');
});

it('abre a gaveta de custos com o período escolhido', function () {
    Http::fake();
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['gaveta' => 'custos', 'dias' => 7]))
        ->assertOk()->assertSee('data-gaveta-aberta="custos"', false)
        ->assertSee('Margem por fonte')->assertSee('Gastos por dia');
    Http::assertNothingSent();
});

it('abre a comparação de períodos e a margem do dia', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['gaveta' => 'analytics', 'periodo' => 90, 'agrupar' => 'semana']))
        ->assertOk()->assertSee('data-gaveta-aberta="analytics"', false)
        ->assertSee('Margem bruta de hoje')->assertSee('Período anterior');
});

it('registra o custo no ledger e volta para Dinheiro mantendo os campos exigidos', function () {
    $url = route('app.admin.dinheiro');
    $this->actingAs(User::factory()->create(['is_admin' => true]));
    $form = [
        'provedor' => array_key_first(config('provedores.custos_manuais')),
        'data' => now('America/Sao_Paulo')->toDateString(),
        'custo_reais' => '12.35',
        '_dinheiro' => '1',
        '_gaveta' => 'custo-provedor',
    ];
    $this->from($url)->post(route('app.admin.provedores.custo'), $form)
        ->assertRedirect($url)->assertSessionHasErrors('descricao');
    $this->get($url)->assertSee('data-gaveta-aberta="custo-provedor"', false);

    $this->from($url)->post(route('app.admin.provedores.custo'), $form + ['descricao' => 'Ajuste do teste'])
        ->assertSessionHasNoErrors()->assertRedirect($url);
    expect(ProvedorCusto::where('origem', ProvedorCusto::ORIGEM_MANUAL)->count())->toBe(1);
});

it('oferece o cancelamento de nota autorizada com o motivo obrigatório', function () {
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-teste']);
    Http::fake(['*' => Http::response(['data' => [[
        'id' => 'inv_teste', 'number' => '101', 'status' => 'AUTHORIZED', 'value' => 15,
        'externalReference' => 'pagamento:9999',
    ]]])]);

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']))
        ->assertOk()->assertSee('data-gaveta-aberta="notas-fiscais"', false)
        ->assertSee(route('app.admin.notas-fiscais.cancelar', 'inv_teste'), false)
        ->assertSee('name="motivo"', false);
});

it('apura as entradas do mês pela data local do Asaas e abre a emissão sem enviar a nota', function () {
    config(['services.asaas.recebimento_ambiente' => 'producao', 'services.asaas.api_key' => 'chave-teste']);
    Http::fake(['*' => Http::response(['data' => []])]);
    $this->travelTo(now(HoraBr::FUSO)->setDate(2026, 12, 15)->setTime(12, 0));
    $user = User::factory()->create(['email' => 'cliente@exemplo.com']);
    foreach (['2026-11-30' => 70, '2026-12-01' => 35] as $data => $valor) {
        $pagamento = MercadoPagoPayment::create([
            'user_id' => $user->id, 'tipo' => 'avulso', 'gateway' => MercadoPagoPayment::GATEWAY_ASAAS,
            'pacote' => 'custom', 'status' => MercadoPagoPayment::STATUS_APPROVED, 'valor' => $valor,
            'creditos' => $valor, 'mp_payment_id' => 'pay_'.$valor, 'idempotency_key' => (string) str()->uuid(),
            'payment_method' => 'credit_card', 'credited_at' => now(), 'payload' => ['paymentDate' => $data],
        ]);
    }

    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get(route('app.admin.dinheiro', ['nota' => $pagamento->id]))
        ->assertOk()->assertViewHas('entradas', ['planos' => 0.0, 'depositos' => 35.0])
        ->assertSee(Dinheiro::brl(35))
        ->assertSee('data-gaveta-aberta="emitir-nota"', false)
        ->assertSee(route('app.admin.notas-fiscais.confirmar', $pagamento->id, false), false)
        ->assertSee('name="documento"', false)->assertSee('name="valor"', false)
        ->assertSee('name="endereco[logradouro]"', false);
    Http::assertNotSent(fn ($r) => $r->method() !== 'GET');
});
