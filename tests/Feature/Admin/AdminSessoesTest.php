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
    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()->assertSee('Sessões e logins');
});

it('atendente parado aparece em precisa de voce com a hora exata, o passo e a fonte fora', function () {
    Storage::disk('local')->put('rpa/tjto/status.json', json_encode(['ts' => '2026-10-17T12:32:35Z', 'graus' => [1 => true, 2 => true]]));
    Cache::forever('rpa:juntas:estado:tjto_atendente', ['estado' => 'VIVO', 'em' => '2026-10-17T12:32:35+00:00', 'vivo_em' => '2026-10-17T12:32:35+00:00']);
    IntegracaoStatus::create(['chave' => 'tjto_eproc_primeiro_grau', 'nome' => 'TJTO 1º grau', 'grupo' => 'consultas', 'status' => 'fora', 'origem' => 'auto']);

    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()
        ->assertSee('Precisa de você agora')
        ->assertSee('TJTO eproc (1º e 2º grau)')
        ->assertSee('17/10 09:32')
        ->assertSee('tjto-atendente.sh')
        ->assertSee('tjto_eproc_primeiro_grau');
});

it('sessao que nunca relatou aparece como sem sinal, nunca verde', function () {
    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()
        ->assertSee('Juntas comerciais (paradas de propósito)')
        ->assertSee('sem sinal')
        ->assertSee('Nada pendente');
});

it('sem inventario dos Chromes avisa que esta atrasado', function () {
    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()->assertSee('Inventário atrasado');
});

it('inventario recente mostra o display e a memoria de cada Chrome', function () {
    Storage::disk('local')->put('rpa/inventario/chromes.json', json_encode([
        'gerado_em' => now()->toIso8601String(),
        'chromes' => [['perfil' => '/tmp/login-humano-tjsp-eproc-processos/perfil', 'display' => ':92', 'pid' => 1, 'desde' => '2026-10-18T13:09:44Z',
            'memoria_mb' => 461, 'cpu_pct' => 12, 'cdp' => 'porta_dinamica', 'porta' => 46717, 'porta_escutando' => true, 'abas' => 4]],
        'vnc' => [], 'xvfb' => [],
    ]));

    $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()
        ->assertSee(':92')->assertSee('461 MB')->assertSee('tjsp-eproc-processos')
        ->assertDontSee('Inventário atrasado');
});

it('a Central leva ao painel de sessoes e a sidebar tem a trilha de consultas como item proprio', function () {
    $resposta = $this->actingAs($this->admin)->get('/app/admin/central')->assertOk();

    $resposta->assertSee('href="/app/admin/sessoes"', false)->assertSee('Sessões e logins');
    expect(\App\Support\AdminNav::grupos())->toHaveKey('trilha-consultas')
        ->and(\App\Support\AdminNav::grupos()['usuarios']['filhos'])->not->toHaveKey('trilha-consultas');
});

it('sessoes e logins e item proprio da sidebar, com contagem, e a aba continua ativa no painel', function () {
    $html = $this->actingAs($this->admin)->get('/app/admin/sessoes')->assertOk()->getContent();
    preg_match('/<aside\b.*?<\/aside>/s', $html, $sidebar);

    expect(\App\Support\AdminNav::grupos())->toHaveKey('sessoes')
        ->and(\App\Support\AdminNav::grupos()['fontes']['filhos'])->not->toHaveKey('sessoes')
        ->and(\App\Support\AdminNav::grupoDoCaminho('app/admin/sessoes'))->toBe('sessoes')
        ->and($sidebar[0])->toContain('Sessões e logins')->toContain('href="/app/admin/sessoes"');
});
