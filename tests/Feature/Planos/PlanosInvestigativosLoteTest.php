<?php

use App\Models\Account;
use App\Services\Consultas\Exceptions\UsoJustoAtingido;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FranquiaCota;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

function precosLoteInvestigativo(array $fontes, float $valor = 9.9): array
{
    return ['alvo1' => ['precos' => array_fill_keys($fontes, $valor), 'total' => $valor * count($fontes), 'bruto' => $valor * count($fontes)]];
}

test('dentro da cota a localização e o crédito saem a R$ 0; o resto paga', function () {
    $u = usuarioNoPlano('investigacao_100');
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);

    $r = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($u->fresh(), precosLoteInvestigativo(['investigativa_cpf', 'credito_score_pf', 'cnd_federal']));

    expect($r['precos_por_alvo']['alvo1']['precos'])->toBe(['investigativa_cpf' => 0.0, 'credito_score_pf' => 0.0, 'cnd_federal' => 9.9])
        ->and($r['precos_por_alvo']['alvo1']['total'])->toBe(9.9);
});

test('Ilimitado sem unidade no dia: o lote é recusado antes de cobrar', function () {
    $u = usuarioNoPlano('investigacao_ilimitado');
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $u = $u->fresh();
    for ($i = 0; $i < 50; $i++) {
        app(FranquiaCota::class)->reservarUma($u, 'investigativa_cpf', 'cpf'.$i);
    }

    expect(fn () => app(ExecutarLoteAvulsoService::class)->aplicarFranquia($u, precosLoteInvestigativo(['investigativa_cpf'])))
        ->toThrow(UsoJustoAtingido::class);
    // Crédito não tem uso justo: segue cotado normalmente.
    $r = app(ExecutarLoteAvulsoService::class)->aplicarFranquia($u, precosLoteInvestigativo(['credito_score_pf']));
    expect($r['precos_por_alvo']['alvo1']['total'])->toBe(0.0);
});

test('lote investigativo trava a conta antes de precificar e libera ao falhar', function (string $codigo) {
    $u = usuarioNoPlano($codigo);
    $conta = Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $u = $u->fresh();
    $conexao = Illuminate\Support\Facades\DB::connection();
    $nivelAntes = $conexao->transactionLevel();
    $conexao->enableQueryLog();
    $conexao->flushQueryLog();
    $catalogo = Mockery::mock(App\Services\Advocacia\CatalogoFontesAvulsas::class);
    $catalogo->shouldReceive('precificar')->once()->andReturnUsing(function () use ($conexao, $nivelAntes, $conta) {
        expect($conexao->transactionLevel())->toBe($nivelAntes + 1);
        $travas = array_filter($conexao->getQueryLog(), fn ($q) => str_contains($q['query'], '"accounts"') && str_contains($q['query'], 'for update'));
        expect($travas)->not->toBeEmpty();
        expect(array_values($travas)[0]['bindings'])->toContain($conta->id);
        throw new RuntimeException('Interrupção da cotação para conferir rollback');
    });
    app()->instance(App\Services\Advocacia\CatalogoFontesAvulsas::class, $catalogo);
    $matriz = new App\Services\Consultas\Aplicabilidade\Matriz([], [], []);
    expect(fn () => app(ExecutarLoteAvulsoService::class)->executar($u, $matriz, ['tab_id' => 'trava-investigativa']))
        ->toThrow(RuntimeException::class, 'Interrupção da cotação');
    expect($conexao->transactionLevel())->toBe($nivelAntes)
        ->and(App\Models\ConsultaLote::count())->toBe(0);
    $conexao->disableQueryLog();
})->with(['investigacao_50', 'investigacao_100', 'investigacao_ilimitado']);

test('executar devolve 429 com a mensagem do uso justo, sem cobrar', function () {
    $u = usuarioNoPlano('investigacao_ilimitado');
    Account::firstOrCreate(['owner_user_id' => $u->id], ['nome' => 'x']);
    $pid = Illuminate\Support\Facades\DB::table('participantes')->insertGetId([
        'cliente_id' => donoTeste($u->id), 'user_id' => $u->id, 'documento' => '19131243000197',
        'razao_social' => 'PART', 'uf' => 'SP', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $servico = Mockery::mock(ExecutarLoteAvulsoService::class);
    $servico->shouldReceive('executar')->andThrow(new UsoJustoAtingido(50));
    app()->instance(ExecutarLoteAvulsoService::class, $servico);

    $this->actingAs($u)->postJson('/app/consulta/nova/fontes/executar', [
        'participante_ids' => [$pid], 'fontes' => ['cadastro'], 'tab_id' => 't-uso-justo',
    ])->assertStatus(429)
        ->assertJsonPath('uso_justo.teto', 50)
        ->assertJsonPath('error', 'Você usou as 50 localizações de hoje, o limite de uso justo do seu plano. Elas voltam à meia-noite.');
});
