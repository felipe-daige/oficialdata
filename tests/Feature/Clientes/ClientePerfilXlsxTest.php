<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->c = Cliente::create([
        'user_id' => $this->user->id, 'razao_social' => 'CLIENTE TESTE', 'documento' => '33333333000133',
        'tipo_pessoa' => 'PJ', 'is_empresa_propria' => false, 'uf' => 'SP',
    ]);
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true, 'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id, 'status' => ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-clipdf-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $this->c->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'regime_tributario' => 'Simples Nacional', 'cnd_federal' => ['status' => 'Negativa']],
        'consultado_em' => now(),
    ]);
});

it('baixa a planilha do perfil com dados da consulta', function () {
    $resp = $this->actingAs($this->user)->get("/app/cliente/{$this->c->id}/exportar-xlsx");
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('spreadsheetml.sheet');
});

it('bloqueia a planilha de cliente de outro usuário', function () {
    $outro = User::factory()->create();
    $this->actingAs($outro)->get("/app/cliente/{$this->c->id}/exportar-xlsx")->assertNotFound();
});
