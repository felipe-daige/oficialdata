<?php

use App\Models\FonteChamada;
use App\Models\IntegracaoStatus;
use App\Models\User;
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
    $this->actingAs($this->admin)->get('/app/admin/sessoes/fontes')->assertRedirect(route('app.admin.fontes', ['ver' => 'atencao']));
});

it('padrão mostra só o que precisa de atenção', function () {
    FonteChamada::create(['provedor' => 'portal_transparencia', 'slug' => 'x', 'fonte_chave' => 'ceis',
        'status' => 'sucesso', 'duracao_ms' => 10, 'created_at' => now()]);
    IntegracaoStatus::create(['chave' => 'cnep', 'nome' => 'CNEP', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto', 'detectado_em' => now()->subHour()]);

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'atencao']))->assertOk()
        ->assertSee('data-fonte="cnep"', false)
        ->assertDontSee('data-fonte="ceis"', false);

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'proprias']))->assertOk()
        ->assertSee('data-fonte="cnep"', false)
        ->assertSee('data-fonte="ceis"', false);
});

it('mostra os contadores e os estados por extenso', function () {
    IntegracaoStatus::create(['chave' => 'cnep', 'nome' => 'CNEP', 'grupo' => 'consultas',
        'status' => IntegracaoStatus::STATUS_FORA, 'origem' => 'auto']);

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'atencao']))->assertOk()
        ->assertSee('Funcionando')->assertSee('Acessível, Consulta Não Comprovada')->assertSee('Fora da Venda')->assertSee('Sem Prova')
        ->assertSee('Fora pelo Breaker')->assertSee('Porta de Entrada')->assertSee('Consulta Funcional')
        ->assertSee('Saúde Técnica')->assertSee('Falha Publicada');
});

it('preserva os destinos antigos de inventário, atenção e todas as fontes', function () {
    $this->actingAs($this->admin)->get('/app/admin/sessoes')
        ->assertRedirect(route('app.admin.fontes', ['ver' => 'inventario']));
    $this->get('/app/admin/sessoes/fontes')->assertRedirect(route('app.admin.fontes', ['ver' => 'atencao']));
    $this->get('/app/admin/sessoes/fontes?todas=1')->assertRedirect(route('app.admin.fontes', ['ver' => 'proprias']));
});

it('o botão aparece onde há teste e o motivo onde não há', function () {
    config(['consultas.providers.esaj.portais.tjms.custo_captcha' => 0.01]);

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'proprias']))->assertOk()
        ->assertSee('/app/admin/sessoes/fontes/spu_dados_imoveis/verificar', false)
        ->assertDontSee('/app/admin/sessoes/fontes/cndt/verificar', false)
        ->assertSee('aguarda a infraestrutura comum dos navegadores')
        ->assertSee("até R$\u{A0}0,06");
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

    $this->actingAs($this->admin)->get(route('app.admin.fontes', ['ver' => 'proprias']))->assertOk()->assertSee('Verificação pedida em');
});
