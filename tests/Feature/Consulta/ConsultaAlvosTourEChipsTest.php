<?php

use App\Models\Account;
use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SubscriptionPlanSeeder::class);
    config([
        'consulta_alvo.publico' => true,
        'advocacia.fontes_liberacao_por_conta' => ['titular_telefone', 'confirmacao_veicular'],
    ]);
});

function contaDoTourDe(User $dono, array $liberadas = []): Account
{
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta '.$dono->id]);
    $mapa = [];
    foreach ($liberadas as $chave) {
        $mapa[$chave] = ['em' => now()->toIso8601String(), 'por' => 1];
    }
    $conta->forceFill(['fontes_sensiveis_liberadas' => $mapa ?: null])->save();

    return $conta;
}

// ───────────────────────────────────────────── tour guiado

it('layout entrega ao tour os tours ja vistos pelo ator', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['tours' => ['consulta-alvos' => '2026-09-30T10:00:00-03:00']]]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas/alvos')->assertOk()
        ->assertSee('window.toursVistos = ["consulta-alvos"]', false)
        ->assertSee('js/tour-guiado.js', false);
});

it('marcar tour como visto grava no ator e preserva a visao', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['visao' => 'advogado']]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/consulta-alvos/visto')->assertOk()->assertJson(['success' => true]);

    $prefs = $dono->fresh()->dashboard_prefs;
    expect($prefs['visao'])->toBe('advogado')
        ->and($prefs['tours'])->toHaveKey('consulta-alvos');
});

it('marcar tour desconhecido responde 404 sem gravar', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/qualquer-coisa/visto')->assertNotFound();

    expect($dono->fresh()->dashboard_prefs['tours'] ?? null)->toBeNull();
});

it('a etapa de fontes tem visto proprio, independente da etapa de alvos', function () {
    $dono = User::factory()->create(['is_admin' => false, 'dashboard_prefs' => ['tours' => ['consulta-alvos' => '2026-09-30T10:00:00-03:00']]]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->postJson('/app/tour/consulta-alvos%3Afontes/visto')->assertOk();

    expect(\App\Support\ToursGuiados::vistosPor($dono->fresh()))->toBe(['consulta-alvos', 'consulta-alvos:fontes']);
});

// ───────────────────────────────────────────── virada: entradas seguem a flag

it('com a flag ligada, sidebar e ctrl+k levam ao fluxo por alvo', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consulta/historico')->assertOk()->getContent();
    $itens = collect(\App\Support\PaletteRegistry::build($dono));

    expect($html)->toContain('href="/app/consultas/alvos" data-link data-sidebar-link')
        ->and($itens->firstWhere('label', 'Nova consulta')['href'])->toBe('/app/consultas/alvos')
        ->and($itens->firstWhere('label', 'Catálogo de consultas')['href'])->toBe('/app/consultas')
        ->and($itens->pluck('label'))->not->toContain('Nova consulta pelo alvo (piloto)');
});

it('com a flag desligada, quem nao e admin segue no fluxo antigo', function () {
    config(['consulta_alvo.publico' => false]);
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $html = $this->actingAs($dono)->get('/app/consulta/historico')->assertOk()->getContent();
    $itens = collect(\App\Support\PaletteRegistry::build($dono));

    expect($html)->toContain('href="/app/consultas" data-link data-sidebar-link')
        ->not->toContain('href="/app/consultas/alvos"')
        ->and($itens->firstWhere('label', 'Nova consulta')['href'])->toBe('/app/consultas');
});

// ───────────────────────────────────────────── tela antiga: entrada sem parâmetro sai de cena

it('com a flag ligada, /app/consultas sem parametro vai para o fluxo por alvo', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas')->assertRedirect('/app/consultas/alvos');
});

it('com parametro, o monitoramento e a flag desligada, /app/consultas continua respondendo', function () {
    $dono = User::factory()->create(['is_admin' => false]);
    contaDoTourDe($dono);

    $this->actingAs($dono)->get('/app/consultas?fluxo=alvos')->assertOk();
    $this->actingAs($dono)->get('/app/consultas?documento=11222333000181')->assertOk();
    $this->actingAs($dono)->get('/app/monitoramento/contratar')->assertOk();

    config(['consulta_alvo.publico' => false]);
    $this->actingAs($dono)->get('/app/consultas')->assertOk();
});

it('a tela legada nova.blade e o ConsultaController::index nao existem mais', function () {
    expect(view()->exists('autenticado.consulta.nova'))->toBeFalse()
        ->and(method_exists(\App\Http\Controllers\Dashboard\ConsultaController::class, 'index'))->toBeFalse();
});
