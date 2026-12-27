<?php

use App\Models\User;
use App\Services\Consultas\Dto\ResultadoFonte;
use App\Services\Consultas\Persistencia\PersistenciaCnpj;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Redesenho da trilha (21/10/2026, docs/produtos/admin/trilha-redesenho.md): os números de cada aba
 * saem da frase corrida e viram cartões; os filtros ficam numa faixa só, com o raro em "Mais filtros".
 */
beforeEach(function () {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

test('cartões da aba Pedidos trazem os números do resumo', function () {
    [$loteId, $participanteId, $clienteId] = montarLoteParticipante();
    (new PersistenciaCnpj)->gravar($loteId, 'participante', $participanteId, new ResultadoFonte(
        chave: 'cnd_federal',
        dados: ['cnd_federal' => ['status' => 'REGULAR'], 'consultas_realizadas' => ['cnd_federal']],
        status: 'sucesso', custoCreditos: 0.40, billable: true, codigo: 200,
    ));
    DB::table('consulta_lotes')->where('id', $loteId)->update(['creditos_cobrados' => 3]);
    DB::table('credit_transactions')->insert([
        'user_id' => $clienteId, 'amount' => -3, 'balance_after' => 0, 'type' => 'consulta_lote',
        'source_type' => \App\Models\ConsultaLote::class, 'source_id' => $loteId,
        'valor_promocional' => 0, 'saldo_promocional_apos' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('provedor_custos')->insert([
        'provedor' => 'infosimples', 'slug' => 'x/cnd_federal', 'fonte_chave' => 'cnd_federal',
        'custo_reais' => 1.0, 'billable' => true, 'code' => 200, 'status' => 'sucesso',
        'consulta_lote_id' => $loteId, 'origem' => 'consulta', 'created_at' => now(),
    ]);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('data-trilha-cartoes', false)
        ->assertSeeInOrder(['data-cartao="Custo provedor"', "R$\u{A0}1,00", 'data-cartao="Cobrado"', "R$\u{A0}3,00",
            'data-cartao="Margem"', "R$\u{A0}2,00"], false);
});

test('cada aba mostra os seus cartões', function (string $aba, array $rotulos) {
    $html = $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba='.$aba)->assertOk()->getContent();

    foreach ($rotulos as $rotulo) {
        expect($html)->toContain('data-cartao="'.$rotulo.'"');
    }
})->with([
    'certidões' => ['certidoes', ['Em monitoramento', 'Pausadas', 'Encerradas', 'Disparos', 'Cobrado']],
    'processos' => ['processos', ['Em monitoramento', 'Pausados', 'Encerrados', 'Verificações', 'Sem resposta', 'Cobrado líquido']],
    'fora' => ['fora', ['Chamadas', 'Custo', 'Sem cliente']],
]);

test('a situação dos monitorados é filtro da faixa, não seletor solto', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos&monitoramento_situacao=encerrado')->assertOk()
        ->assertSee('<select name="monitoramento_situacao"', false)
        ->assertSee('<option value="encerrado" selected', false)
        ->assertDontSee('data-situacoes-monitoramento', false);
});

test('código mora em Mais filtros e abre quando preenchido', function () {
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha')->assertOk()
        ->assertSee('<details class="trilha-mais-filtros"', false)
        ->assertDontSee('<details class="trilha-mais-filtros" open', false);

    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&codigo=620')->assertOk()
        ->assertSee('<details class="trilha-mais-filtros" open', false);
});

test('o cartão de monitorados separa processos, partes e OAB', function () {
    $u = User::factory()->create();
    \App\Models\Processo::create(['user_id' => $u->id, 'numero_cnj' => '00000010020258260100', 'tribunal' => '8.26',
        'monitorado' => true, 'monitorado_desde' => now()]);
    \App\Models\OabMonitorada::create(['user_id' => $u->id, 'numero' => '117177', 'uf' => 'SP']);

    expect(app(\App\Services\Admin\TrilhaMonitoramentoService::class)->contagemMonitoramentos([])->por_tipo)
        ->toBe(['processo' => 1, 'parte' => 0, 'oab' => 1]);
    $this->actingAs($this->admin)->get('/app/admin/consultas?gaveta=trilha&aba=processos')->assertOk()
        ->assertSee('1 processo · 0 partes · 1 OAB');
});
