<?php

use App\Models\User;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('perfil do cliente mostra detalhamento do score quando há consulta', function () {
    $user = User::factory()->create();
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'razao_social' => 'CLIENTE Y', 'documento' => '33333333000133',
        'is_empresa_propria' => false, 'tipo_pessoa' => 'PJ', 'ativo' => true,
    ]);
    $plano = \App\Models\MonitoramentoPlano::ativos()->first() ?? \App\Models\MonitoramentoPlano::create([
        'nome' => 'Gratuito', 'codigo' => 'gratuito', 'ativo' => true,
        'creditos_por_consulta' => 0, 'consultas_incluidas' => [], 'etapas' => [],
    ]);
    $lote = \App\Models\ConsultaLote::create([
        'user_id' => $user->id, 'plano_id' => $plano->id, 'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tabc-'.uniqid(), 'processado_em' => now(),
    ]);
    \App\Models\ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id, 'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
        'consultado_em' => now(),
        'resultado_dados' => ['situacao_cadastral' => 'ATIVA', 'cnd_federal' => ['status' => 'Negativa']],
    ]);

    // Perfil executivo em seções (18/10/2026): situação no resumo, score na aba Cadastro. O rótulo
    // "Peso efetivo" saiu do detalhamento em 21/11/2026.
    $this->actingAs($user)->get("/app/cliente/{$cliente->id}")->assertOk()->assertSee('Situação cadastral');
    $this->get("/app/cliente/{$cliente->id}?secao=cadastro")->assertOk()->assertSee('Score de risco');
});

