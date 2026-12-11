<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\CteConsulta;
use App\Models\Participante;
use App\Models\ParticipanteScore;
use App\Models\User;
use App\Services\Consultas\FecharLoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('pagina o histórico unificado em grupos de cinco consultas', function () {
    $user = User::factory()->create();
    $cliente = Cliente::create([
        'user_id' => $user->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '45997418000153',
        'razao_social' => 'Cliente com Histórico Longo Ltda',
        'is_empresa_propria' => false,
        'ativo' => true,
    ]);

    foreach (range(1, 7) as $indice) {
        $lote = \App\Models\ConsultaLote::create([
            'user_id' => $user->id, 'status' => \App\Models\ConsultaLote::STATUS_FINALIZADO,
            'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-pag-'.$indice,
            'fontes_selecionadas' => ['cnd_federal'],
        ]);
        $lote->forceFill(['created_at' => now()->subMinutes($indice)])->save();
        \App\Models\ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'cliente_id' => $cliente->id,
            'status' => \App\Models\ConsultaResultado::STATUS_SUCESSO,
            'resultado_dados' => [], 'consultado_em' => now()->subMinutes($indice),
        ]);
    }

    $primeiraPagina = $this->actingAs($user)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/cliente/'.$cliente->id.'?secao=historico');

    $primeiraPagina->assertOk()
        ->assertSee('7 consultas')
        ->assertSee('Exibindo 1–5 de 7')
        ->assertSee('consultas_page=2', false)
        ->assertSee('Próxima');

    $segundaPagina = $this->actingAs($user)
        ->withHeader('X-Requested-With', 'XMLHttpRequest')
        ->get('/app/cliente/'.$cliente->id.'?secao=historico&consultas_page=2');

    $segundaPagina->assertOk()
        ->assertSee('Exibindo 6–7 de 7')
        ->assertSee('Anterior');
});

