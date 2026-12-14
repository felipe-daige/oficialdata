<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\User;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Matriz;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * AVCB do imóvel na tela (07/12/2026): três campos digitados chegam ao alvo do lote, número
 * inválido é barrado antes de cobrar, e alvo sem endereço vira "falta dado" com os rótulos da tela.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['avcb_imovel']);
});

function avcbImovelParticipante(float $saldo = 50.0): array
{
    $user = User::factory()->create(['credits' => $saldo]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id),
        'user_id' => $user->id, 'documento' => '19131243000197', 'razao_social' => 'PART',
        'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user, $pid];
}

it('os três campos do imóvel chegam ao alvo do lote', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = avcbImovelParticipante();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['avcb_imovel'],
        'tab_id' => 'tab-avcb',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'imovel_logradouro' => '  Rua Alfredo Pujol ', 'imovel_numero' => '930', 'imovel_cidade' => 'São Paulo',
        ]],
    ])->assertOk();

    $alvo = [];
    Bus::assertBatched(function ($batch) use (&$alvo) {
        $alvo = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob)?->alvo ?? [];

        return true;
    });

    expect($alvo)->toMatchArray([
        'imovel_logradouro' => 'Rua Alfredo Pujol',
        'imovel_numero' => '930',
        'imovel_cidade' => 'São Paulo',
    ]);
});

it('número com letra ou s/n é recusado sem cobrar', function (string $numero) {
    Bus::fake();
    Http::preventStrayRequests();
    [$user, $pid] = avcbImovelParticipante();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['avcb_imovel'],
        'tab_id' => 'tab-avcb',
        'dados_pf' => [[
            'tipo' => 'participante', 'id' => $pid,
            'imovel_logradouro' => 'Rua Alfredo Pujol', 'imovel_numero' => $numero, 'imovel_cidade' => 'São Paulo',
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors(['dados_pf.0.imovel_numero']);

    Bus::assertNothingDispatched();
    expect((float) $user->fresh()->credits)->toBe(50.0);
})->with(['930A', 's/n']);

it('PF sem endereço do imóvel vira falta dado com os rótulos da tela', function () {
    $alvo = ['tipo' => 'participante', 'id' => 1, 'tipo_pessoa' => 'PF', 'documento' => '85567990510'];

    $matriz = app(AplicabilidadeMatriz::class)->montar(['avcb_imovel'], [$alvo]);
    $exclusao = $matriz->exclusoesDe($alvo)['avcb_imovel'] ?? null;

    expect($matriz->vazia())->toBeTrue()
        ->and($exclusao)->not->toBeNull()
        ->and($exclusao['motivo'])->toBe(Matriz::FALTA_DADO)
        ->and($exclusao['detalhe'])->toContain('Logradouro do imóvel')
        ->and($exclusao['detalhe'])->toContain('Número do imóvel')
        ->and($exclusao['detalhe'])->toContain('Município do imóvel (SP)');
});

it('o endereço do imóvel fica no contexto do alvo para a reconsulta', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    app(\App\Services\Consultas\Persistencia\PersistenciaCnpj::class)->gravarContextoAlvo($lote->id, 'cliente', $cliente->id, [
        'documento' => '11444777000161', 'tipo_pessoa' => 'PJ',
        'imovel_logradouro' => 'Rua Alfredo Pujol', 'imovel_numero' => '930', 'imovel_cidade' => 'São Paulo',
    ]);

    $contexto = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_alvo_contexto'];

    expect($contexto)->toMatchArray([
        'imovel_logradouro' => 'Rua Alfredo Pujol', 'imovel_numero' => '930', 'imovel_cidade' => 'São Paulo',
    ]);
});

it('consultar novamente e o rascunho da tela devolvem os campos do imóvel', function () {
    $reconsulta = (string) file_get_contents(app_path('Services/Consultas/ReconsultaPelaTela.php'));
    $tela = (string) file_get_contents(public_path('js/consulta-fontes.js'));
    preg_match('/var CAMPOS_RASCUNHO = \[(.*?)\];/s', $tela, $rascunho);

    foreach (['imovel_logradouro', 'imovel_numero', 'imovel_cidade'] as $campo) {
        expect($reconsulta)->toContain("'{$campo}'")
            ->and($rascunho[1] ?? '')->toContain("'{$campo}'");
    }
});
