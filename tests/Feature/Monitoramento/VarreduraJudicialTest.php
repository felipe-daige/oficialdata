<?php

use App\Jobs\ProcessarConsultaJob;
use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\User;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('falha de uma fonte preserva entrega da outra e estorna somente o preco que falhou', function () {
    Http::preventStrayRequests();
    Bus::fake();
    $chaves = ['tjal_esaj_primeiro_grau', 'tjce_esaj_primeiro_grau'];
    config()->set('advocacia.fontes_publicas_liberadas', $chaves);
    config()->set('advocacia.fontes_em_manutencao', []);
    $boa = new \App\Services\Consultas\Fontes\Advocacia\TjalEsajPrimeiroGrauFonte;
    $falha = new \App\Services\Consultas\Fontes\Advocacia\TjceEsajPrimeiroGrauFonte;
    app()->instance(\App\Services\Consultas\FonteRegistry::class, new \App\Services\Consultas\FonteRegistry([$boa, $falha]));
    $provider = Mockery::mock(\App\Services\Consultas\Contracts\ConsultaProvider::class);
    $provider->shouldReceive('consultar')->with('esaj/tjal/primeiro-grau', Mockery::type('array'))->once()->andReturn(new \App\Services\Consultas\Dto\RespostaProvider('sucesso', 200, ['data' => [[
        'processos' => [['processo' => '00000010420268020001', 'classe' => 'Cobrança']],
        'pagina_atual' => 1, 'paginas' => 1,
    ]]]));
    $provider->shouldReceive('consultar')->with('esaj/tjce/primeiro-grau', Mockery::type('array'))->once()
        ->andReturn(new \App\Services\Consultas\Dto\RespostaProvider('fatal', 500, [], 'Falha simulada sem entrega', billable: false));
    $resolver = Mockery::mock(\App\Services\Consultas\ProviderResolver::class);
    $resolver->shouldReceive('resolver')->with('esaj')->andReturn($provider);
    app()->instance(\App\Services\Consultas\ProviderResolver::class, $resolver);
    $user = User::factory()->create(['credits' => 100.0]);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Empresa teste', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ']);
    $resposta = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/executar', [
        'fontes' => $chaves, 'cliente_ids' => [$cliente->id], 'tab_id' => 'falha-parcial-kit',
    ])->assertOk();
    $lote = ConsultaLote::findOrFail($resposta->json('consulta_lote_id'));
    $saldoCobrado = app(\App\Services\SaldoService::class)->getBalance($user);
    $job = null;
    Bus::assertBatched(function ($batch) use (&$job) {
        $job = collect($batch->jobs)->first(fn ($j) => $j instanceof ProcessarConsultaJob);

        return $job !== null;
    });
    app()->call([$job, 'handle']);
    $fechar = app(\App\Services\Consultas\FecharLoteService::class);
    $fechar->fechar($lote->id, resumo: ['engine' => 'laravel']);
    $saldoFinal = app(\App\Services\SaldoService::class)->getBalance($user);
    expect($saldoFinal)->toBe(round($saldoCobrado + $job->precosVenda[$chaves[1]], 2));
    $snapshot = app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)->snapshot($lote->fresh());
    expect($snapshot['numeros'])->toContain('00000010420268020001')
        ->and(array_column($snapshot['fontes'], 'estado'))->toBe(['concluida', 'erro']);
    $fechar->fechar($lote->id, resumo: ['engine' => 'laravel']);
    expect(app(\App\Services\SaldoService::class)->getBalance($user))->toBe($saldoFinal);
    Http::assertNothingSent();
});

test('kit completo contrata todas as candidatas disponiveis sem perder fontes no lote ou job', function (string $pessoa) {
    Http::preventStrayRequests();
    Bus::fake();
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    config()->set('advocacia.fontes_publicas_liberadas', array_keys(config('varredura_judicial.fontes')));
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'fixture');
    $user = User::factory()->create(['credits' => 1000.0]);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Alvo sintético', 'documento' => $pessoa === 'PF' ? '00000000191' : '00000000000191', 'tipo_pessoa' => $pessoa]);
    $chaves = app(ComposicaoVarreduraJudicial::class)->paraPessoa($pessoa, $user->id)['fontes'];
    if ($pessoa === 'PF') {
        // Lista FECHADA de propósito: fonte só entra em PF com positivo próprio medido. As três
        // últimas entraram em 02/11/2026 (MG 1º grau em laço fechado; SC 1º e 2º com positivo em
        // cada grau). O 2º grau de MG ficou fora por não ter prova própria.
        expect($chaves)->toEqualCanonicalizing(['tjgo_projudi_processos', 'tjmt_processos', 'trf1_pje_processos',
            'tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau',
            'tjmg_eproc_primeiro_grau', 'tjsc_eproc_primeiro_grau', 'tjsc_eproc_segundo_grau',
            'tjal_esaj_primeiro_grau', 'tjal_esaj_segundo_grau', 'tjce_esaj_segundo_grau',
            'tjac_esaj_primeiro_grau', 'tjac_eproc_primeiro_grau', 'tjdft_pje_primeiro_grau',
            'tjrj_eproc_primeiro_grau', 'tjse_eproc_primeiro_grau',
            'tjms_esaj_primeiro_grau', 'tjms_esaj_segundo_grau',
            'tjpr_projudi_primeiro_grau', 'tjpr_projudi_segundo_grau', 'trf4_processos_primeiro_grau']);
    } else {
        expect(count($chaves))->toBeGreaterThanOrEqual(30);
    }
    $payload = ['fontes' => $chaves, 'cliente_ids' => [$cliente->id], 'quantidade' => 1,
        'dados_pf' => [['tipo' => 'cliente', 'id' => $cliente->id, 'documento' => $cliente->documento]],
        'tab_id' => 'ea32fe06-b019-48f3-a466-5dbbf049dcb2',
        'pedido_busca' => 'ea32fe06-b019-48f3-a466-5dbbf049dcb2'];
    $cotacao = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', $payload)->assertOk();
    $payload['total_confirmado'] = $cotacao->json('custo_total_reais');
    $resposta = $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk()->assertJsonPath('success', true);
    $lote = ConsultaLote::findOrFail($resposta->json('consulta_lote_id'));
    expect($lote->fontes_selecionadas)->toEqualCanonicalizing($chaves)
        ->and(array_keys($lote->resultado_resumo['pedido_busca']['cobertura']))->toEqualCanonicalizing($chaves)
        ->and((float) $resposta->json('valor_cobrado_reais'))->toBe((float) $payload['total_confirmado']);
    $job = null;
    Bus::assertBatched(function ($batch) use (&$job) {
        $job = collect($batch->jobs)->first(fn ($job) => $job instanceof ProcessarConsultaJob);

        return $job !== null;
    });
    expect($job->somenteFontes)->toEqualCanonicalizing($pessoa === 'PF' ? $chaves : [...$chaves, 'cadastro']);
    $saldo = $user->fresh()->credits;
    $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect($user->fresh()->credits)->toBe($saldo);
    Http::assertNothingSent();
})->with(['CNPJ' => ['PJ'], 'CPF' => ['PF']]);

test('kit usa cotacao e executor existentes mesmo com certidao negativa anterior', function (string $pessoa) {
    Http::preventStrayRequests();
    Bus::fake();
    config()->set('varredura_judicial.pessoas_lancamento', ['PF', 'PJ']);
    $chaves = $pessoa === 'PF'
        ? ['tjsp_esaj_primeiro_grau', 'tjsp_esaj_segundo_grau']
        : ['tjal_esaj_primeiro_grau', 'tjce_esaj_primeiro_grau'];
    config()->set('advocacia.fontes_publicas_liberadas', $chaves);
    config()->set('advocacia.fontes_em_manutencao', []);
    config()->set('varredura_judicial.fontes', array_intersect_key(config('varredura_judicial.fontes'), array_flip($chaves)));

    $user = User::factory()->create(['credits' => 100.0]);
    $cliente = Cliente::create(['user_id' => $user->id, 'nome' => 'Alvo sintético', 'documento' => $pessoa === 'PF' ? '00000000191' : '00000000000191', 'tipo_pessoa' => $pessoa]);
    $certidao = ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => 0, 'fontes_selecionadas' => ['certidao_stj']]);
    ConsultaResultado::create(['consulta_lote_id' => $certidao->id, 'cliente_id' => $cliente->id,
        'status' => 'sucesso', 'resultado_dados' => ['certidao_stj' => ['status' => 'Negativa', 'nada_consta' => true]]]);

    $selecao = app(ComposicaoVarreduraJudicial::class)->paraPessoa($pessoa, $user->id);
    expect($selecao['fontes'])->toEqualCanonicalizing($chaves);
    $payload = ['fontes' => $selecao['fontes'], 'cliente_ids' => [$cliente->id], 'quantidade' => 1,
        'dados_pf' => [['tipo' => 'cliente', 'id' => $cliente->id, 'documento' => $cliente->documento]],
        'tab_id' => 'f9f91b24-d134-4683-9d76-abee386ad168',
        'pedido_busca' => 'f9f91b24-d134-4683-9d76-abee386ad168'];
    $cotacao = $this->actingAs($user)->postJson('/app/consulta/nova/fontes/calcular-custo', $payload)->assertOk();
    $payload['total_confirmado'] = $cotacao->json('custo_total_reais');
    $precoDivergente = $payload;
    $precoDivergente['total_confirmado'] += 1;
    $this->postJson('/app/consulta/nova/fontes/executar', $precoDivergente)->assertStatus(422);
    expect(ConsultaLote::where('tab_id', $payload['tab_id'])->exists())->toBeFalse()
        ->and((float) $user->fresh()->credits)->toBe(100.0);
    $execucao = $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk()->assertJsonPath('success', true);
    expect((float) $execucao->json('valor_cobrado_reais'))->toBe((float) $cotacao->json('custo_total_reais'));
    $lote = ConsultaLote::findOrFail($execucao->json('consulta_lote_id'));
    expect($lote->fontes_selecionadas)->toEqualCanonicalizing($chaves)
        ->and($lote->id)->not->toBe($certidao->id)
        ->and($execucao->json('monitoramento'))->toBeNull();
    $saldoDepois = $user->fresh()->credits;
    $limiteOriginal = config('varredura_judicial.fontes.'.$chaves[0].'.limite');
    config()->set('varredura_judicial.fontes.'.$chaves[0].'.limite', 'Catálogo alterado após contratação');
    expect(app(\App\Services\Monitoramento\ResultadoBuscaProcessos::class)->snapshot($lote->fresh())['fontes'][0]['limite_contratado'])
        ->toBe($limiteOriginal);
    $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('consulta_lote_id', $lote->id);
    expect($user->fresh()->credits)->toBe($saldoDepois)
        ->and(ConsultaLote::where('tab_id', $payload['tab_id'])->count())->toBe(1);
    $alterado = $payload;
    $alterado['fontes'] = [$chaves[0]];
    $this->postJson('/app/consulta/nova/fontes/executar', $alterado)->assertStatus(409);
    app(\App\Services\Consultas\FecharLoteService::class)->fechar($lote->id, resumo: ['engine' => 'laravel']);
    expect($lote->fresh()->resultado_resumo['pedido_busca']['resposta']['consulta_lote_id'])->toBe($lote->id);
    expect($lote->fresh()->resultado_resumo['pedido_busca']['cobertura'][$chaves[0]]['limite'])->toBe($limiteOriginal);
    $this->postJson('/app/consulta/nova/fontes/executar', $payload)->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('consulta_lote_id', $lote->id);
    Bus::assertBatched(fn ($batch) => collect($batch->jobs)->contains(fn ($job) => $job instanceof ProcessarConsultaJob));
    Http::assertNothingSent();
})->with(['CNPJ' => ['PJ'], 'CPF' => ['PF']]);
