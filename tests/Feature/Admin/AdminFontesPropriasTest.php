<?php

use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Aba "Todas as fontes" do painel de sessões (`/app/admin/sessoes/fontes`,
 * docs/plataforma/camada-consultas/monitor-fontes-proprias.md, etapa 1).
 */
beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
    config([
        'rpa.vigilancia.raiz_app' => Storage::disk('local')->path('raiz-app'),
        'consultas.certificado_a1.caminho' => '', 'consultas.certificado_a1.senha' => '',
    ]);
    $this->admin = User::factory()->create(['is_admin' => true]);
});

it('só admin abre a aba', function () {
    $this->actingAs(User::factory()->create(['is_admin' => false]))->get('/app/admin/sessoes/fontes')->assertForbidden();
    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertOk()->assertSee('Todas as fontes');
});

it('padrão mostra só o que precisa de atenção', function () {
    FonteChamada::create(['provedor' => 'portal_transparencia', 'slug' => 'x', 'fonte_chave' => 'ceis',
        'status' => 'sucesso', 'duracao_ms' => 10, 'created_at' => now()]);
    IntegracaoStatus::create(['chave' => 'cetesb_licenciamento', 'nome' => 'CETESB licenciamento', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto', 'detectado_em' => now()->subHour()]);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertOk()
        ->assertSee('data-fonte="cetesb_licenciamento"', false)
        ->assertDontSee('data-fonte="ceis"', false);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes?todas=1')->assertOk()
        ->assertSee('data-fonte="cetesb_licenciamento"', false)
        ->assertSee('data-fonte="ceis"', false);
});

it('mostra os contadores e os estados por extenso', function () {
    IntegracaoStatus::create(['chave' => 'cetesb_licenciamento', 'nome' => 'CETESB licenciamento', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto']);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertOk()
        ->assertSee('Funcionando')->assertSee('Fora da venda')->assertSee('Sem prova')
        ->assertSee('fora da venda')->assertSee('nenhuma');
});

it('as duas telas do grupo aparecem como abas', function () {
    foreach (['/app/admin/sessoes', '/app/admin/sessoes/fontes'] as $url) {
        $this->actingAs($this->admin)->get($url)->assertOk()
            ->assertSee('href="/app/admin/sessoes/fontes"', false)
            ->assertSee('href="/app/admin/sessoes"', false);
    }

    expect(AdminNav::grupoDoCaminho('app/admin/sessoes/fontes'))->toBe('sessoes')
        ->and(AdminNav::grupoAtivo('todas-fontes'))->toBe('sessoes');
});
