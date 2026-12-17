<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\FranquiaConsumoRegistro;
use App\Models\Participante;
use App\Services\Consultas\Exceptions\UsoJustoAtingido;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\Consultas\FranquiaCota;
use App\Support\Consultas\EixoFranquia;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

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

test('Investigação 50 cobra R$ 2,97 pela 51ª localização do dia', function () {
    Http::preventStrayRequests();
    Bus::fake();
    $this->freezeTime();
    config([
        'telegram.ponte.ativa' => true,
        'telegram.skynet.comandos.cpf' => true,
        'advocacia.fontes_publicas_liberadas' => ['investigativa_cpf'],
        'advocacia.fontes_liberacao_por_conta' => [],
    ]);

    $user = usuarioNoPlano('investigacao_ilimitado');
    $user->forceFill(['credits' => 20])->save();
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'x']);
    FranquiaConsumoRegistro::create([
        'account_id' => $conta->id, 'eixo' => EixoFranquia::LOCALIZACAO, 'unidades' => 49,
        'fonte_chave' => 'investigativa_cpf', 'alvo_chave' => 'PF:localizacoes-anteriores', 'created_at' => now(),
    ]);
    $cliente = donoTeste($user->id);
    $this->actingAs($user);
    foreach (['52998224725' => 0, '24971563792' => 2.97] as $cpf => $preco) {
        $participante = Participante::create([
            'cliente_id' => $cliente, 'user_id' => $user->id, 'documento' => $cpf,
            'tipo_documento' => 'PF', 'razao_social' => 'Pessoa de Teste',
        ]);
        $r = $this->postJson('/app/consulta/nova/fontes/executar', [
            'participante_ids' => [$participante->id],
            'fontes' => ['investigativa_cpf'],
            'tab_id' => 'localizacao-'.$participante->id,
            'finalidade_sensivel' => 'Diligência patrimonial para exercício regular de direitos',
        ])->assertOk()->assertJsonPath('valor_cobrado_reais', $preco);

        $lote = ConsultaLote::findOrFail($r->json('consulta_lote_id'));
        expect((float) $lote->creditos_cobrados)->toBe((float) $preco)
            ->and(FranquiaConsumoRegistro::where('consulta_lote_id', $lote->id)->where('eixo', EixoFranquia::LOCALIZACAO)->count())
            ->toBe($preco === 0 ? 1 : 0);
    }

    expect((float) $user->fresh()->credits)->toBe(17.03)
        ->and(app(FranquiaCota::class)->restante($user, EixoFranquia::LOCALIZACAO))->toBe(0);
    Bus::assertBatched(fn ($batch) => $batch->jobs->contains(fn ($job) => $job instanceof ProcessarConsultaJob
        && $job->precosVenda['investigativa_cpf'] === 2.97));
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

test('executar traduz a exceção legada de uso justo em HTTP 429', function () {
    $u = usuarioNoPlano('investigacao_50');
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
