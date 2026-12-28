<?php

use App\Models\ProvedorCusto;
use App\Models\User;
use App\Services\Admin\ComercialParametroService;
use App\Services\Mapas\ConsumoMapasService;
use App\Support\Mapas\PreviaLocalizacao;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();

    config([
        'mapas.ativo' => true,
        'mapas.fachada_ativa' => true,
        'mapas.chave_web' => 'CHAVE_WEB_FALSA',
        'mapas.chave_servidor' => 'CHAVE_SERVIDOR_FALSA',
        'mapas.segredo_assinatura' => base64_encode('segredo'),
        'mapas.miniatura' => ['largura' => 272, 'altura' => 128],
        'mapas.preview' => ['largura' => 640, 'altura' => 320],
        'mapas.zoom_satelite' => 18,
        'mapas.raio_fachada_metros' => 50,
        'mapas.cache_dias' => 30,
        'mapas.cambio_usd_brl' => 5.0,
        'mapas.teto_mensal_reais' => 0,
        'mapas.custos' => [
            'geocoding' => ['rotulo' => 'Geocodificação', 'usd_por_mil' => 5.0, 'franquia_mensal' => 2],
            'streetview-metadata' => ['rotulo' => 'Metadado', 'usd_por_mil' => 0.0, 'franquia_mensal' => 0],
            'staticmap' => ['rotulo' => 'Satélite', 'usd_por_mil' => 2.0, 'franquia_mensal' => 2],
            'streetview' => ['rotulo' => 'Fachada', 'usd_por_mil' => 7.0, 'franquia_mensal' => 2],
        ],
    ]);
});

/**
 * ⚠️ Nome único de propósito: função de topo em arquivo Pest é GLOBAL, e `admin()` já existe em
 * `PainelProvedoresTest`. Rodar as duas suítes juntas dava fatal de redeclare — que aparece como
 * uma enxurrada de falhas sem relação com a mudança, e some ao rodar o arquivo sozinho.
 */
function adminDeMapas(): User
{
    return User::factory()->create(['is_admin' => true]);
}

it('a franquia absorve: dentro dela o custo é ZERO, e isso é fato, não arredondamento', function () {
    $consumo = app(ConsumoMapasService::class);

    $consumo->registrar(ConsumoMapasService::GEOCODE);
    $consumo->registrar(ConsumoMapasService::GEOCODE);

    expect($consumo->custoDoMes())->toBe(0.0)
        // `billable=false` é o que separa "não custou" de "não sabemos": dentro da franquia a
        // chamada realmente não gera centavo na fatura.
        ->and(ProvedorCusto::where('provedor', 'google_maps')->where('billable', true)->count())->toBe(0);
});

it('cobra só o que passa da franquia, inclusive na chamada da virada', function () {
    $consumo = app(ConsumoMapasService::class);

    // Franquia de 2 no teste. As duas primeiras são grátis; a terceira é a primeira faturada.
    $consumo->registrar(ConsumoMapasService::GEOCODE);
    $consumo->registrar(ConsumoMapasService::GEOCODE);
    $consumo->registrar(ConsumoMapasService::GEOCODE);

    // US$ 5,00/mil × 1 unidade × câmbio 5,00 = R$ 0,025
    expect(round($consumo->custoDoMes(), 4))->toBe(0.025);
});

it('o teto é freio de mão: batido, a prévia para de emitir imagem', function () {
    app(ComercialParametroService::class)->definir('mapas_teto_mensal_reais', 0.01, null);

    ProvedorCusto::create([
        'provedor' => 'google_maps',
        'slug' => 'staticmap',
        'custo_reais' => 5.00,
        'billable' => true,
        'created_at' => now(),
    ]);

    Http::fake();

    // 🔴 Um painel que só mostra o número subindo não é "gerenciar o gasto". O freio precisa valer
    // nos DOIS caminhos (grafo e endpoint), e por isso mora em `habilitada()`.
    expect(app(ConsumoMapasService::class)->tetoAtingido())->toBeTrue()
        ->and(app(PreviaLocalizacao::class)->habilitada())->toBeFalse()
        ->and(app(PreviaLocalizacao::class)->preparar(['logradouro' => 'X', 'numero' => '1', 'municipio' => 'Y', 'uf' => 'SP']))->toBeNull();

    Http::assertNothingSent();
});

it('conta a geocodificação mesmo quando a origem não acha o endereço', function () {
    Http::fake(['maps.googleapis.com/maps/api/geocode/*' => Http::response(['status' => 'ZERO_RESULTS'])]);

    app(\App\Support\Mapas\Geocodificador::class)
        ->resolver(['logradouro' => 'RUA X', 'numero' => '1', 'municipio' => 'Y', 'uf' => 'SP']);

    // O Google cobra a CHAMADA, não o acerto. Contar só o sucesso esconderia justamente o gasto
    // que dói: consultar um endereço que não existe custa igual.
    expect(ProvedorCusto::where('slug', 'geocoding')->count())->toBe(1);
});

it('a tela do admin abre e mostra o consumo', function () {
    app(ConsumoMapasService::class)->registrar(ConsumoMapasService::SATELITE);

    $this->actingAs(adminDeMapas())
        ->get(route('app.admin.sistema', ['gaveta' => 'mapas']))
        ->assertOk()
        ->assertSee('Mapas e geolocalização', false)
        ->assertSee('Teto de Gasto Mensal', false);
});

it('avisa que sem a chave de servidor nenhuma fachada aparece', function () {
    config(['mapas.chave_servidor' => '']);

    // Sem este aviso, "0 fachadas" é indistinguível de "ninguém usou" — e a causa real (o geocode
    // cai no centro do CEP, precisão que barra a foto) fica invisível no contador.
    $this->actingAs(adminDeMapas())
        ->get(route('app.admin.sistema', ['gaveta' => 'mapas']))
        ->assertOk()
        ->assertSee('Sem chave de servidor', false);
});

it('o admin grava o teto sem deploy', function () {
    $this->actingAs(adminDeMapas())
        ->post('/app/admin/mapas/teto', ['teto_mensal_reais' => 250.50])
        ->assertRedirect();

    expect(app(ConsumoMapasService::class)->teto())->toBe(250.5);
});

it('recusa teto negativo', function () {
    $this->actingAs(adminDeMapas())
        ->post('/app/admin/mapas/teto', ['teto_mensal_reais' => -1])
        ->assertSessionHasErrors('teto_mensal_reais');
});

it('não abre para quem não é admin', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/app/admin/mapas')
        ->assertStatus(403);
});

it('o teto de mapas não aparece na tela de parâmetros comerciais', function () {
    // Dois controles para o mesmo valor divergem — foi o que proibiu a troca de visão em dois
    // lugares e o sino de alertas na sidebar. O controle mora em /app/admin/mapas.
    $genericos = array_filter(
        app(ComercialParametroService::class)->efetivos(),
        fn ($p) => ($p['grupo'] ?? null) === null,
    );

    expect($genericos)->not->toHaveKey('mapas_teto_mensal_reais');
});
