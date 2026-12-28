<?php

use App\Models\User;
use App\Services\Provedores\MensalidadeProvedorService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Proxies do IPRoyal no painel de assinaturas (2026-09-28): o residencial é cobrado por GB e cortou a
 * plataforma quando o saldo zerou (402) — o cartão mostra o consumo e avisa a 80%.
 */
uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

// O painel lê o faturamento da Sollos (pós-pago); sem token o teste não sai para a rede.
beforeEach(fn () => config()->set('consultas.providers.sollos.token', ''));

function gastarResidencial(int $mb): void
{
    $dia = now('America/Sao_Paulo')->format('Y-m-d');
    Cache::put("egresso:indice:{$dia}", ['residencial|pje.trt4.jus.br'], now()->addDay());
    Cache::put("egresso:bytes:{$dia}:residencial|pje.trt4.jus.br", $mb * 1048576, now()->addDay());
    Cache::put("egresso:req:{$dia}:residencial|pje.trt4.jus.br", 10, now()->addDay());
}

it('residencial: fontes derivadas do egresso, consumo desde o pagamento e valor em dólar', function () {
    config()->set('rpa.proxy_residencial.ativo', true);
    // A CNDT só passa pela residencial com o desvio ligado, como em produção (o phpunit o trava desligado).
    config()->set('rpa.cndt.via_proxy_residencial', true);
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_residencial', 7.00, now());
    gastarResidencial(100);

    $m = $s->situacao('iproyal_residencial');

    expect($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_EM_DIA)
        ->and($m['moeda'])->toBe('US$')
        ->and($m['consumo_mb'])->toBe(100.0)
        ->and($m['franquia_mb'])->toBe(1024)
        ->and($m['fontes'])->toContain('cndt');
});

it('🔴 residencial a 80% do GB fica "vencendo" mesmo longe da data — o corte é o GB, não o calendário', function () {
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_residencial', 7.00, now());
    gastarResidencial(900);

    $m = $s->situacao('iproyal_residencial');

    expect($m['consumo_alto'])->toBeTrue()
        ->and($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCENDO)
        ->and($m['dias_restantes'])->toBeGreaterThan(20);
});

it('ISP: data de corte pela renovação, sem franquia', function () {
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_isp', 2.80, now()->subDays(27));

    $m = $s->situacao('iproyal_isp');

    expect($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCENDO)
        ->and($m['franquia_mb'])->toBeNull()
        ->and($m['fontes'])->toBe(['crf_fgts']);
});

it('o painel mostra o consumo e o valor em dólar', function () {
    $admin = User::factory()->create(['is_admin' => true]);
    app(MensalidadeProvedorService::class)->registrarPagamento('iproyal_residencial', 7.00, now());
    gastarResidencial(100);

    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('IPRoyal residencial')
        ->assertSee('US$ 7,00')
        ->assertSee('100,0 MB');
});

/*
 * API do painel da IPRoyal (01/12/2026). Antes dela, o lembrete calculava a validade pela data do
 * último pagamento REGISTRADO e mandou "vencida, fontes fora do ar" por um mês com os dois proxies
 * no ar. Os testes abaixo fixam: saldo real vence a data, e o texto de "data passou" não fala em
 * fontes fora.
 */
function fakeIproyal(float $gb = 1.46511, ?string $expiraIsp = '2026-12-06 21:48:04', bool $renovacao = true): void
{
    config()->set('provedores.iproyal.token', 'token-de-teste');

    Http::fake([
        'resi-api.iproyal.com/v1/me' => Http::response(['available_traffic' => $gb, 'subusers_count' => 0]),
        'apid.iproyal.com/v1/reseller/balance' => Http::response('0.2'),
        'apid.iproyal.com/v1/reseller/orders*' => Http::response(['data' => $expiraIsp === null ? [] : [
            ['id' => 1, 'status' => 'confirmed', 'expire_date' => '2026-11-06 21:48:04', 'auto_extend_settings' => null],
            ['id' => 87736083, 'status' => 'confirmed', 'expire_date' => $expiraIsp, 'auto_extend_settings' => ['is_enabled' => $renovacao]],
        ]]),
    ]);
}

it('🔴 residencial com API: saldo real decide, mesmo com o último pagamento registrado vencido há um mês', function () {
    $this->travelTo('2026-12-01 12:00:00');
    fakeIproyal(gb: 1.46511);
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_residencial', 7.00, now()->subDays(63));

    $m = $s->situacao('iproyal_residencial');

    expect($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_EM_DIA)
        ->and($m['saldo_gb'])->toBe(1.46511)
        ->and($m['saldo_conta_usd'])->toBe(0.2)
        ->and($m['valido_ate'])->toBeNull()
        ->and($s->lembrarVencimentos())->toBe(0);

    Http::assertSent(fn ($r) => $r->url() === 'https://resi-api.iproyal.com/v1/me'
        && $r->hasHeader('Authorization', 'Bearer token-de-teste'));
});

it('residencial com API: abaixo do limite fica "vencendo"', function () {
    fakeIproyal(gb: 0.3);

    expect(app(MensalidadeProvedorService::class)->situacao('iproyal_residencial')['estado'])
        ->toBe(MensalidadeProvedorService::ESTADO_VENCENDO);
});

it('residencial com API: saldo zero fica "vencida" e o aviso fala em tráfego, não em data', function () {
    fakeIproyal(gb: 0);
    $s = app(MensalidadeProvedorService::class);

    expect($s->situacao('iproyal_residencial')['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCIDA);

    \Illuminate\Support\Facades\Notification::fake();
    $admin = User::factory()->create(['is_admin' => true]);
    $s->lembrarVencimentos();

    \Illuminate\Support\Facades\Notification::assertSentTo($admin, \App\Notifications\MensalidadeProvedorAdmin::class,
        fn ($n) => $n->provedor === 'iproyal_residencial'
            && $n->saldoGb === 0.0
            && str_contains($n->toMail($admin)->subject, 'tráfego esgotado'));
});

it('ISP com API: validade do pedido mais longo e renovação automática dispensam o "vence em breve"', function () {
    $this->travelTo('2026-12-03 12:00:00');
    fakeIproyal();
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_isp', 2.80, now()->subDays(66));

    $m = $s->situacao('iproyal_isp');

    expect($m['valido_ate']->toDateString())->toBe('2026-12-06')
        ->and($m['renovacao_automatica'])->toBeTrue()
        ->and($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_EM_DIA);
});

it('ISP com API e renovação automática DESLIGADA: avisa perto da data do pedido', function () {
    $this->travelTo('2026-12-03 12:00:00');
    fakeIproyal(renovacao: false);

    expect(app(MensalidadeProvedorService::class)->situacao('iproyal_isp')['estado'])
        ->toBe(MensalidadeProvedorService::ESTADO_VENCENDO);
});

it('API fora do ar: volta ao cálculo pela data, sem quebrar o painel', function () {
    config()->set('provedores.iproyal.token', 'token-de-teste');
    Http::fake(['*' => Http::response('erro', 500)]);
    $s = app(MensalidadeProvedorService::class);
    $s->registrarPagamento('iproyal_residencial', 7.00, now()->subDays(40));

    $m = $s->situacao('iproyal_residencial');

    expect($m['lido_da_api'])->toBeFalse()
        ->and($m['saldo_gb'])->toBeNull()
        ->and($m['estado'])->toBe(MensalidadeProvedorService::ESTADO_VENCIDA);
});

it('🔴 vencida pela DATA não diz "fontes fora do ar"; só o bloqueio real diz', function () {
    $porData = new \App\Notifications\MensalidadeProvedorAdmin(
        provedor: 'iproyal_isp', rotulo: 'IPRoyal ISP', estado: MensalidadeProvedorService::ESTADO_VENCIDA, valorReais: 2.8,
    );
    $bloqueio = new \App\Notifications\MensalidadeProvedorAdmin(
        provedor: 'skynet', rotulo: 'Skynet', estado: MensalidadeProvedorService::ESTADO_VENCIDA, valorReais: 40, bloqueado: true,
    );
    $admin = User::factory()->make();

    expect($porData->toMail($admin)->subject)->not->toContain('fora do ar')
        ->and($porData->toMail($admin)->subject)->toContain('data registrada passou')
        ->and(implode(' ', $porData->toMail($admin)->introLines))->toContain('Nada saiu da venda')
        ->and($bloqueio->toMail($admin)->subject)->toContain('fontes fora do ar');
});

it('o painel mostra o tráfego lido na IPRoyal', function () {
    fakeIproyal(gb: 1.46511);
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin)->get(route('app.admin.dinheiro', ['gaveta' => 'custos']))
        ->assertOk()
        ->assertSee('1,47 GB')
        ->assertSeeInOrder(['Carteira da Conta', 'US$ 0,20'])
        ->assertSee('Renovação automática ligada.');
});
