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
        // O SPU roda pelo caminho próprio (como em produção): é ele que tem verificação manual.
        'consultas.spu_dados_imoveis_provider' => 'spu_cadastro',
        // CEIS e CNEP pelo Portal da Transparência (caminho próprio): o painel só lista fonte nossa.
        'consultas.ceis_provider' => 'portal_transparencia', 'consultas.cnep_provider' => 'portal_transparencia',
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
    IntegracaoStatus::create(['chave' => 'cnep', 'nome' => 'CNEP', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto', 'detectado_em' => now()->subHour()]);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertOk()
        ->assertSee('data-fonte="cnep"', false)
        ->assertDontSee('data-fonte="ceis"', false);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes?todas=1')->assertOk()
        ->assertSee('data-fonte="cnep"', false)
        ->assertSee('data-fonte="ceis"', false);
});

it('mostra os contadores e os estados por extenso', function () {
    IntegracaoStatus::create(['chave' => 'cnep', 'nome' => 'CNEP', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto']);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertOk()
        ->assertSee('Funcionando')->assertSee('Só porta ou sessão')->assertSee('Fora da venda')->assertSee('Sem prova')
        ->assertSee('fora da venda')->assertSee('fora (breaker)')->assertSee('Porta de entrada')->assertSee('Consulta funcional')
        ->assertSee('Saúde técnica')->assertSee('falha publicada');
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

it('o botão aparece onde há teste e o motivo onde não há', function () {
    config(['consultas.providers.esaj.portais.tjms.custo_captcha' => 0.01]);

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes?todas=1')->assertOk()
        ->assertSee('/app/admin/sessoes/fontes/spu_dados_imoveis/verificar', false)
        ->assertDontSee('/app/admin/sessoes/fontes/cndt/verificar', false)
        ->assertSee('aguarda a infraestrutura comum dos navegadores')
        ->assertSee('até R$ 0,06');
});

it('verificar enfileira e avisa; só admin', function () {
    Illuminate\Support\Facades\Queue::fake();

    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->post('/app/admin/sessoes/fontes/spu_dados_imoveis/verificar')->assertForbidden();

    $this->actingAs($this->admin)->post('/app/admin/sessoes/fontes/spu_dados_imoveis/verificar')
        ->assertRedirect()->assertSessionHas('sucesso');
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\VerificarFonteManualJob::class, 1);

    $this->actingAs($this->admin)->post('/app/admin/sessoes/fontes/cndt/verificar')
        ->assertRedirect()->assertSessionHas('erro');
    Illuminate\Support\Facades\Queue::assertPushed(App\Jobs\VerificarFonteManualJob::class, 1);
});

it('corrida pedida aparece na linha durante a trava', function () {
    Illuminate\Support\Facades\Queue::fake();
    app(App\Services\Consultas\Saude\VerificacaoManual::class)->pedir('spu_dados_imoveis');

    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes?todas=1')->assertOk()->assertSee('pedida às');
});
