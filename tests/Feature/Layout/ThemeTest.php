<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;

uses(RefreshDatabase::class);

// Tema disponível para todos os perfis e visitantes, em qualquer host.

it('mantém um único alternador acessível e reutilizável para quem tem o tema liberado', function () {
    $admin = User::factory()->trialAtivo()->create(['is_admin' => true]);
    test()->actingAs($admin);

    $html = Blade::render('<x-theme-toggle class="theme-toggle--text" :label="true" />');

    expect($html)
        ->toContain('data-theme-toggle')
        ->toContain('aria-pressed="false"')
        ->toContain('theme-toggle__moon')
        ->toContain('theme-toggle__sun')
        ->toContain('Tema');
});

it('oferece o alternador para usuário comum sem depender de plano', function () {
    $usuario = User::factory()->trialAtivo()->create(['is_admin' => false]);
    test()->actingAs($usuario);

    $html = Blade::render('<x-theme-toggle class="theme-toggle--text" :label="true" />');

    expect($html)
        ->toContain('data-theme-toggle')
        ->not->toContain('disabled', 'em breve');
});

it('aplica o tema antes do css e preserva a preferência local', function () {
    $head = file_get_contents(resource_path('views/partials/theme-head.blade.php'));
    $script = file_get_contents(public_path('js/theme.js'));

    expect($head)
        ->toContain("localStorage.getItem('oficialdata-theme')")
        ->toContain("matchMedia('(prefers-color-scheme: dark)')")
        ->toContain('root.dataset.theme = theme')
        ->and($script)
        ->toContain('localStorage.setItem(STORAGE_KEY, theme)')
        ->toContain("window.addEventListener('storage'")
        ->toContain("CustomEvent('oficialdata:themechange'")
        ->toContain('MutationObserver');
});

it('oferece controles canônicos na topbar e no perfil, e em nenhum outro lugar', function () {
    // O alternador morava também no header do dashboard, do lado dos chips de Visão — no celular
    // (390px) brigava por espaço com os TRÊS chips, que já saíam apertados sozinhos. Mudou para
    // `topbar-acoes` (partial única, incluída pela topbar desktop E pela faixa mobile — ver
    // autenticado/layouts/app.blade.php), que existe em toda tela autenticada, não só dashboard.
    //
    // Saiu TAMBÉM da sidebar em 2026-09-04, a pedido do Felipe: com o alternador da topbar em
    // toda tela, o da sidebar era um segundo interruptor para a mesma preferência — o padrão que
    // esta sidebar vem desfazendo desde o sino de alertas.
    $sidebar = file_get_contents(resource_path('views/components/sidebar/layout.blade.php'));
    $topbarAcoes = file_get_contents(resource_path('views/autenticado/partials/topbar-acoes.blade.php'));
    $dashboard = file_get_contents(resource_path('views/autenticado/dashboard/index.blade.php'));
    $perfil = file_get_contents(resource_path('views/autenticado/usuario/perfil.blade.php'));

    expect($sidebar)->not->toContain('<x-theme-toggle')
        ->and($topbarAcoes)->toContain('<x-theme-toggle />')
        ->and($dashboard)->not->toContain('<x-theme-toggle')
        ->and($perfil)->toContain('<x-theme-toggle class="theme-toggle--text" :label="true" />');
});

it('renderiza o mesmo estado global nas telas autenticadas para quem tem o tema liberado', function () {
    $admin = User::factory()->trialAtivo()->create(['is_admin' => true]);

    $dashboard = $this->actingAs($admin)->get('/app/dashboard')->assertOk()->getContent();
    $perfil = $this->actingAs($admin)->get('/app/perfil')->assertOk()->getContent();

    // `topbar-acoes` é renderizada DUAS vezes por página — faixa mobile e topbar desktop
    // coexistem no DOM, uma escondida por media query (ver autenticado/layouts/app.blade.php).
    // Eram 3 enquanto a sidebar tinha o seu; o perfil soma o alternador próprio da tela.
    expect(substr_count($dashboard, 'data-theme-toggle'))->toBe(2)
        ->and(substr_count($perfil, 'data-theme-toggle'))->toBe(3)
        ->and($dashboard)->toContain("localStorage.getItem('oficialdata-theme')")
        ->and($perfil)->toContain("localStorage.getItem('oficialdata-theme')");
});

it('resolve a preferência nas telas autenticadas de usuário comum', function () {
    $usuario = User::factory()->trialAtivo()->create(['is_admin' => false]);

    $dashboard = $this->actingAs($usuario)->get('/app/dashboard')->assertOk()->getContent();

    expect(substr_count($dashboard, 'data-theme-toggle'))->toBe(2)
        ->and($dashboard)->toContain('root.dataset.theme = theme')
        ->and($dashboard)->toContain('content="light dark"', '/js/theme.js');
});

it('libera o tema para visitantes no site e no host dedicado da API', function () {
    config()->set('app.api_url', 'https://api.oficialdata.com.br');

    app()->instance('request', Request::create('https://api.oficialdata.com.br/docs'));
    $api = Blade::render("@include('partials.theme-head') <x-theme-toggle />");

    expect($api)
        ->toContain('content="light dark"')
        ->toContain('data-theme-toggle')
        ->toContain("localStorage.getItem('oficialdata-theme')")
        ->toContain('/js/theme.js');

    app()->instance('request', Request::create('https://oficialdata.com.br/'));
    $site = Blade::render("@include('partials.theme-head') <x-theme-toggle />");

    expect($site)
        ->toContain('content="light dark"', 'data-theme-toggle', '/js/theme.js')
        ->toContain('root.dataset.theme = theme');
});

it('centraliza a paleta escura em tokens sem alterar os tokens claros', function () {
    $css = file_get_contents(resource_path('css/dark-theme.css'));

    expect($css)
        ->toContain(':root[data-theme="dark"]')
        ->toContain('--ui-canvas: #10161b')
        ->toContain('--ui-surface: #171f26')
        ->toContain('--ui-text: #e6ecef')
        ->toContain('.apexcharts-tooltip')
        ->toContain('.od-tool .od-tool__card');
});

/**
 * 09/12/2026: regra que casa substring de `style=` roda em todo elemento. Começando por
 * `[data-tema-escuro]` (presença só no escuro), o tema claro a descarta pelo filtro de ancestrais;
 * com `[data-theme="dark"]` ela custava ~1 s de recálculo de estilo na etapa de fontes da consulta.
 */
it('mantém as regras de cor inline atrás do atributo que só existe no escuro', function () {
    $css = file_get_contents(resource_path('css/dark-theme.css'));
    $head = file_get_contents(resource_path('views/partials/theme-head.blade.php'));
    $script = file_get_contents(public_path('js/theme.js'));

    $lentas = collect(preg_split('/\R/', $css))
        ->filter(fn (string $linha) => str_contains($linha, '[data-theme="dark"]') && str_contains($linha, '[style*='));

    expect($lentas->values()->all())->toBe([])
        ->and(substr_count($css, '[data-tema-escuro]'))->toBeGreaterThan(30)
        ->and($head)->toContain("root.setAttribute('data-tema-escuro', '')")
        ->and($script)->toContain("toggleAttribute('data-tema-escuro'");
});
