<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\Processo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Tela inicial da entrega 2 da navegação (10/12/2026).

it('abre com a busca, os seis assuntos e o atendimento, sem o mapa de ferramentas', function () {
    $html = $this->actingAs(User::factory()->create())->get('/app/dashboard')->assertOk()->getContent();

    expect($html)->toContain('Quem você quer investigar?')
        ->toContain('action="'.route('app.dashboard.busca').'"')
        ->toContain('Falar no WhatsApp')
        ->toContain(config('support.comercial_whatsapp_url'))
        ->not->toContain('Suas ferramentas')
        ->not->toContain('inicio-rede');
    foreach (['Pessoas', 'Empresas', 'Imóveis', 'Veículos', 'Jurídico', 'Dívidas e restrições'] as $assunto) {
        expect($html)->toContain('<strong>'.$assunto.'</strong>');
    }
    expect($html)->toContain('href="/app/consultas?assunto=juridico"')
        ->toContain('href="/app/consultas?entrada=placa"');
});

it('o painel antigo cai no Início', function () {
    $this->actingAs(User::factory()->create(['is_admin' => true]))
        ->get('/app/dashboard?painel=1')->assertRedirect('/app/dashboard');
});

it('sem nada feito, convida para a primeira consulta e esconde o Acompanhando', function () {
    $this->actingAs(User::factory()->create())->get('/app/dashboard')->assertOk()
        ->assertSee('Sua primeira consulta aparece aqui.')
        ->assertDontSee('data-inicio-acompanhando', false);
});

it('lista as últimas consultas da conta com o selo do histórico', function () {
    $user = User::factory()->create();
    $lote = ConsultaLote::create(['user_id' => $user->id, 'status' => ConsultaLote::STATUS_PENDENTE,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-inicio-1', 'fontes_selecionadas' => ['cnd_federal']]);
    $outro = ConsultaLote::create(['user_id' => User::factory()->create()->id, 'status' => ConsultaLote::STATUS_PENDENTE,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-inicio-2', 'fontes_selecionadas' => ['cnd_federal']]);

    $this->actingAs($user)->get('/app/dashboard')->assertOk()
        ->assertSee('href="/app/consulta/lote/'.$lote->id.'"', false)
        ->assertDontSee('href="/app/consulta/lote/'.$outro->id.'"', false)
        ->assertSee('style="background-color: #9ca3af">Pendente</span>', false)
        ->assertDontSee('Sua primeira consulta aparece aqui.');
});

it('mostra Acompanhando só para quem monitora processo', function () {
    $user = User::factory()->create();
    Processo::create(['user_id' => $user->id, 'numero_cnj' => '10000000120258260100',
        'numero_formatado' => '1000000-01.2025.8.26.0100', 'tribunal' => 'TJSP', 'monitorado' => true]);

    $this->actingAs($user)->get('/app/dashboard')->assertOk()
        ->assertSee('data-inicio-acompanhando', false)
        ->assertSee('1 acompanhado');
});

it('a busca reconhece o formato e abre Consultas preenchida', function () {
    $this->actingAs(User::factory()->create())
        ->get('/app/inicio/busca?q='.urlencode('529.982.247-25'))
        ->assertRedirect('/app/consultas?documento=52998224725');
});

it('Consultas recebe placa e texto livre vindos da tela inicial', function () {
    config(['consulta_alvo.publico' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)->get('/app/consultas?entrada=placa&placa=ABC1D23')->assertOk()
        ->assertSee('data-entrada-inicial="placa"', false)
        ->assertSee('data-placa-inicial="ABC1D23"', false)
        ->assertSee('data-repasse=""', false);
    $this->actingAs($user)->get('/app/consultas?busca=Maria+da+Silva')->assertOk()
        ->assertSee('data-busca-inicial="Maria da Silva"', false);
});

it('o assunto chega à etapa de fontes com o chip marcado', function () {
    config(['consulta_alvo.publico' => true]);
    $user = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PJ', 'nome' => 'ACME LTDA',
        'razao_social' => 'ACME LTDA', 'documento' => '11222333000181']);

    $this->actingAs($user)->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id.'&assunto=juridico')->assertOk()
        ->assertSee('id="consulta-filtro-grupo" value="judicial"', false);
    $this->actingAs($user)->get('/app/consultas?fluxo=alvos&alvo=cliente:'.$cliente->id.'&assunto=inventado')->assertOk()
        ->assertSee('id="consulta-filtro-grupo" value=""', false);
});
