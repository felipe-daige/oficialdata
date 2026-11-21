<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('busca nome sem acento e documento com máscara em todos os alvos sem vazar outra conta', function () {
    $user = User::factory()->create();
    $outro = User::factory()->create();
    $cliente = Cliente::create(['user_id' => $user->id, 'tipo_pessoa' => 'PF', 'nome' => 'Lúcia Helena', 'documento' => '00801432294']);
    $criar = function ($dono, $dados, $clienteId = null) {
        $lote = ConsultaLote::create([
            'user_id' => $dono->id, 'fontes_selecionadas' => ['cadastro'],
            'status' => 'concluido', 'total_participantes' => 1, 'creditos_cobrados' => 0,
            'tab_id' => uniqid('busca-'),
        ]);
        ConsultaResultado::create([
            'consulta_lote_id' => $lote->id, 'cliente_id' => $clienteId,
            'status' => 'sucesso', 'resultado_dados' => $dados,
        ]);

        return $lote;
    };
    $cadastro = $criar($user, [], $cliente->id);
    $contexto = $criar($user, ['_alvo_contexto' => ['nome' => 'LÚCIA Maria', 'documento' => '00801432294']]);
    $criar($user, ['nome' => 'Maria']);
    $criar($outro, ['nome' => 'Lúcia']);

    foreach (['lucia', 'LÚCIA', '008.014.322-94'] as $busca) {
        $response = $this->actingAs($user)->get('/app/consulta/historico?'.http_build_query(['busca' => $busca]))->assertOk();
        expect($response->viewData('lotes')->pluck('id')->sort()->values()->all())
            ->toBe(collect([$cadastro->id, $contexto->id])->sort()->values()->all());
    }
    $this->actingAs($user)->get('/app/consulta/historico?busca=zzzinexistente')->assertOk()
        ->assertSee('Nenhuma consulta encontrada');
    $response = $this->actingAs($user)->get('/app/consulta/historico?busca='.$cadastro->id)->assertOk();
    expect($response->viewData('lotes')->pluck('id'))->toContain($cadastro->id);
});
