<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\MonitoramentoPlano;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->trialAtivo()->create();
    $this->p = Participante::create(['cliente_id' => donoTeste($this->user->id), 'user_id' => $this->user->id, 'documento' => '07863768000138', 'razao_social' => 'ACME DOSSIE LTDA', 'uf' => 'SP', 'crt' => '3']);
    $plano = MonitoramentoPlano::ativos()->first() ?? MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true, 'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $this->user->id, 'plano_id' => $plano->id,
        'status' => ConsultaLote::STATUS_FINALIZADO, 'total_participantes' => 1, 'creditos_cobrados' => 0,
        'tab_id' => 'tab-'.uniqid(), 'processado_em' => now(),
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $this->p->id, 'status' => ConsultaResultado::STATUS_SUCESSO,
        'resultado_dados' => ['razao_social' => 'ACME DOSSIE LTDA', 'situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'NEGATIVA']],
        'consultado_em' => now(),
    ]);
});

it('baixa a planilha do perfil com dados da consulta', function () {
    $resp = $this->actingAs($this->user)->get("/app/participante/{$this->p->id}/exportar-xlsx");
    $resp->assertOk();
    expect($resp->headers->get('content-type'))->toContain('spreadsheetml.sheet');
});

it('bloqueia a planilha de participante de outro usuário', function () {
    $outro = User::factory()->trialAtivo()->create();
    $this->actingAs($outro)->get("/app/participante/{$this->p->id}/exportar-xlsx")->assertNotFound();
});
