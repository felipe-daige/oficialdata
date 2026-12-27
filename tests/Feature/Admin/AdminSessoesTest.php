<?php

use App\Models\IntegracaoStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Painel de sessões e logins (`/app/admin/sessoes`, docs/plataforma/rpa/sessoes-logadas.md).
 * Nasceu porque o atendente do TJTO parou no reboot de 17/10 e, com alerta e tudo, ninguém soube a
 * hora nem o comando para recuperar; a tela diz as duas coisas.
 */
beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
    config([
        'rpa.vigilancia.raiz_app' => Storage::disk('local')->path('raiz-app'),
        'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '',
        'advocacia.fontes_publicas_liberadas' => ['tjto_eproc_primeiro_grau'],
    ]);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('so admin abre o painel de sessoes', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin/sessoes')->assertForbidden();
    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertRedirect(route('app.admin.fontes', ['ver' => 'inventario']));
});

it('atendente parado aparece em precisa de voce com a hora exata, o passo e a fonte fora', function () {
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => '2026-10-17T12:32:35Z', 'graus' => [1 => true, 2 => true]]));
    Cache::forever('rpa:juntas:estado:tjto_atendente', ['estado' => 'VIVO', 'em' => '2026-10-17T12:32:35+00:00', 'vivo_em' => '2026-10-17T12:32:35+00:00']);
    IntegracaoStatus::create(['chave' => 'tjto_eproc_primeiro_grau', 'nome' => 'TJTO 1º grau', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'inventario']))->assertOk()
        ->assertSee('Como religar')
        ->assertSee('TJTO eproc (1º e 2º grau)')
        ->assertSee('17/10 09:32')
        ->assertSee('tjto-atendente.sh')
        ->assertSee('tjto_eproc_primeiro_grau');
});

it('sessao que nunca relatou aparece como sem sinal, nunca verde', function () {
    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'inventario']))->assertOk()
        ->assertSee('Juntas comerciais (paradas de propósito)')
        ->assertSee('Sem sinal')
        ->assertViewHas('painelSessoes', fn ($painel) => $painel['acoes']->isEmpty());
});

it('sem inventario dos Chromes avisa que esta atrasado', function () {
    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'inventario']))->assertOk()->assertSee('Inventário atrasado');
});

it('inventario recente mostra o display e a memoria de cada Chrome', function () {
    Storage::disk('local')->put('rpa/inventario/chromes.json', json_encode([
        'gerado_em' => now()->toIso8601String(),
        'chromes' => [['perfil' => '/tmp/login-humano-tjsp-eproc-processos/perfil', 'display' => ':92', 'pid' => 1, 'desde' => '2026-10-18T13:09:44Z',
            'memoria_mb' => 461, 'cpu_pct' => 12, 'cdp' => 'porta_dinamica', 'porta' => 46717, 'porta_escutando' => true, 'abas' => 4]],
        'vnc' => [], 'xvfb' => [],
    ]));

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'inventario']))->assertOk()
        ->assertSee(':92')->assertSee('461 MB')->assertSee('tjsp-eproc-processos')
        ->assertDontSee('Inventário atrasado');
});

it('Fontes oferece o inventário e a prova de vida, com acesso à aba Consultas', function () {
    $this->actingAs($this->admin)->get(route('app.admin.fontes'))->assertOk()
        ->assertSee(route('app.admin.fontes', ['ver' => 'inventario']), false)
        ->assertSee(route('app.admin.fontes', ['ver' => 'atencao']), false)
        ->assertSee('Sessões dos robôs')->assertSee(route('app.admin.consultas'), false);
});

it('o inventário abre com Fontes ativa e mostra a contagem de ações', function () {
    $resposta = $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'inventario']))->assertOk();
    $resposta->assertSee('data-gaveta-aberta="inventario"', false)
        ->assertSee('href="'.route('app.admin.fontes').'"  aria-current="page"', false);
    $quantidade = $resposta->viewData('painelSessoes')['acoes']->count();
    if ($quantidade > 0) {
        $resposta->assertSee($quantidade === 1 ? '1 caiu' : $quantidade.' caíram');
    } else {
        $resposta->assertDontSee('1 caiu');
    }
});
