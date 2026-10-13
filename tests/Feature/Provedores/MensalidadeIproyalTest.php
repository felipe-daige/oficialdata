<?php

use App\Models\User;
use App\Services\Provedores\MensalidadeProvedorService;
use Illuminate\Support\Facades\Cache;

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

    $this->actingAs($admin)->get('/app/admin/provedores')
        ->assertOk()
        ->assertSee('IPRoyal residencial')
        ->assertSee('US$ 7,00')
        ->assertSee('100,0 MB');
});
