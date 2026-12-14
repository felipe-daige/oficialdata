<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Situação fiscal do imóvel pela tela (07/12/2026): a cidade da lista é a UNIÃO das coberturas da
 * certidão e da situação; Itapecerica (só situação) passa na validação e chega ao alvo.
 */
beforeEach(function () {
    config()->set('advocacia.fontes_publicas_liberadas', ['situacao_fiscal_imovel', 'cnd_imovel_municipal']);
    config()->set('consultas.situacao_fiscal_imovel.municipios', [
        'sp:itapecerica-da-serra' => ['nome' => 'Itapecerica da Serra', 'uf' => 'SP', 'sistema' => 'prescon',
            'base_url' => 'https://prescon.test/ords/pmis/', 'app' => '1679'],
    ]);
});

function situacaoTelaAlvo(): array
{
    $user = User::factory()->create(['credits' => 50.0]);
    $pid = DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($user->id), 'user_id' => $user->id, 'documento' => '19131243000197',
        'razao_social' => 'PART', 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$user, $pid];
}

it('cidade só da situação fiscal passa na validação e chega ao alvo, sem a cadastral', function () {
    Bus::fake();
    Http::fake();
    [$user, $pid] = situacaoTelaAlvo();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['situacao_fiscal_imovel'],
        'tab_id' => 'tab-sit',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '22212.22.73.0001.00.000']],
    ])->assertOk();

    $alvo = [];
    Bus::assertBatched(function ($batch) use (&$alvo) {
        $alvo = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob)?->alvo ?? [];

        return true;
    });

    expect($alvo)->toMatchArray(['imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '22212.22.73.0001.00.000'])
        ->and(app(\App\Services\Advocacia\CatalogoFontesAvulsas::class)->fontesExecutaveisPara(['situacao_fiscal_imovel'], 'PJ'))->toBe(['situacao_fiscal_imovel']);
});

it('cidade fora das duas listas é recusada sem cobrar', function () {
    Bus::fake();
    Http::preventStrayRequests();
    [$user, $pid] = situacaoTelaAlvo();

    $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid],
        'fontes' => ['situacao_fiscal_imovel'],
        'tab_id' => 'tab-sit',
        'dados_pf' => [['tipo' => 'participante', 'id' => $pid, 'imovel_prefeitura' => 'rr:boa-vista', 'inscricao_imobiliaria' => '1']],
    ])->assertStatus(422)->assertJsonValidationErrors(['dados_pf.0.imovel_prefeitura']);

    Bus::assertNothingDispatched();
    expect((float) $user->fresh()->credits)->toBe(50.0);
});

/*
 * Cidade e inscrição no contexto do alvo (08/12/2026). Sem elas, "Consultar novamente" voltava com
 * os campos vazios e a nova tentativa depois de a prefeitura cair rodava sem inscrição e dava
 * INDISPONÍVEL (lote 1331 guardou só documento, nome, UF e município). Vale para a certidão de
 * IPTU também, que usa os mesmos dois campos.
 */
it('cidade e inscrição do imóvel ficam no contexto do alvo', function () {
    $user = User::factory()->create();
    $lote = \App\Models\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'total_participantes' => 1]);
    $cliente = \App\Models\Cliente::create([
        'user_id' => $user->id, 'documento' => '11444777000161', 'razao_social' => 'ALVO LTDA', 'ativo' => true,
    ]);

    app(\App\Services\Consultas\Persistencia\PersistenciaCnpj::class)->gravarContextoAlvo($lote->id, 'cliente', $cliente->id, [
        'documento' => '11444777000161', 'tipo_pessoa' => 'PJ',
        'imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '22212.22.73.0001.00.000',
    ]);

    $contexto = \App\Models\ConsultaResultado::where('consulta_lote_id', $lote->id)
        ->where('cliente_id', $cliente->id)
        ->value('resultado_dados')['_alvo_contexto'];

    expect($contexto)->toMatchArray([
        'imovel_prefeitura' => 'sp:itapecerica-da-serra', 'inscricao_imobiliaria' => '22212.22.73.0001.00.000',
    ]);
});

it('consultar novamente devolve cidade e inscrição à tela', function () {
    $reconsulta = (string) file_get_contents(app_path('Services/Consultas/ReconsultaPelaTela.php'));

    foreach (['imovel_prefeitura', 'inscricao_imobiliaria'] as $campo) {
        expect($reconsulta)->toContain("'{$campo}'");
    }
});
