<?php

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);
it('mostra contador compartilhado de consultas gratuitas no drawer', function () {
    Illuminate\Support\Facades\Http::preventStrayRequests();
    config(['busca_bens.publica' => true, 'rfb.disponivel_forcado' => true]);
    $user = App\Models\User::factory()->create(['credits' => 0]);
    App\Models\ConsultaLote::create(['user_id' => $user->id, 'fontes_selecionadas' => ['cadastro'], 'total_participantes' => 2, 'creditos_cobrados' => 0, 'status' => 'concluido', 'tab_id' => 'preview']);
    $response = $this->actingAs($user)->get('/app/consultas')->assertOk();
    $investigacao = App\Models\Investigacao::create(['user_id' => $user->id, 'nome' => 'Exemplo visual', 'alvo_documento' => '19131243000197']);
    $response = $this->getJson('/app/investigacao/'.$investigacao->id.'/acoes?documento=19131243000197')->assertOk();
    $fonte = collect($response->json('expansoes'))->first(fn ($f) => in_array('participacao_societaria', $f['chaves']));
    expect($fonte['cap_gratuito']['usados'])->toBe(2)->and($fonte['cap_gratuito']['limite'])->toBe(15);
});
