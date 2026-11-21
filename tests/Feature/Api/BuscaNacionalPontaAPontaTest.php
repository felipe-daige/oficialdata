<?php

use App\Models\Cliente;
use App\Models\ConsultaLote;
use App\Models\ConsultaPendencia;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Monitoramento\ComposicaoVarreduraJudicial;
use App\Services\SaldoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Busca nacional de ponta a ponta, sem `Bus::fake` (menor da revisão de 11/11/2026: "falta teste de
 * batch com cadeia real"): aceite → batch com a cadeia da fatia → job → fechamento do batch →
 * `GET` do protocolo. A fila é `sync` na suíte, então o batch roda inteiro dentro do `POST`.
 * Spec: docs/plataforma/api/busca-processual-nacional.md §5.
 */
beforeEach(function () {
    Storage::fake('local');
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    config()->set('consultas.providers.stj_certidoes.pausa_ms', 0);
    config()->set('consultas.retry.auto.max_tentativas', 0);
    config()->set('consultas.retry.auto.por_fonte', []);
    config()->set('advocacia.fontes_pf_liberadas', ['certidao_stj']);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('api.busca_nacional.fontes_fora', []);

    $composicao = Mockery::mock(ComposicaoVarreduraJudicial::class);
    $composicao->shouldReceive('paraPessoa')->andReturn(['fontes' => ['certidao_stj'], 'pendencias' => []]);
    app()->instance(ComposicaoVarreduraJudicial::class, $composicao);
});

it('tribunal que falha na cadeia real: estorno no fechamento, sem pendência, e o GET diz a verdade', function () {
    $owner = User::factory()->create(['is_admin' => true]);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Integrador', 'razao_social' => 'Integrador', 'is_empresa_propria' => true, 'ativo' => true,
    ]);
    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:todas'])['texto'];
    app(SaldoService::class)->add($owner, 100.0, type: 'purchase', description: 'Teste');
    // `600` não faturado: na tela vira pendência; na busca, estorno na hora.
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 600, 'code_message' => 'Erro inesperado',
        'header' => ['billable' => false, 'price' => '0.00'], 'errors' => ['instável'], 'data' => [],
    ], 200)]);

    $aceite = test()->withHeaders(['Authorization' => "Bearer {$texto}"])
        ->postJson('/v1/consultas/busca-processual-nacional', ['cpf_cnpj' => '19131243000197'])
        ->assertStatus(202);
    $protocolo = (int) $aceite->json('data.0.protocolo');

    $lote = ConsultaLote::findOrFail($protocolo);
    $estornado = (float) SaldoTransacao::where('type', 'consulta_refund')
        ->where('source_type', ConsultaLote::class)->where('source_id', $protocolo)->sum('amount');
    expect($lote->status)->toBe(ConsultaLote::STATUS_CONCLUIDO)
        ->and(round($estornado, 2))->toBe(round((float) $lote->creditos_cobrados, 2))
        ->and(ConsultaPendencia::where('referencia_id', $protocolo)->count())->toBe(0);

    Auth::forgetGuards();
    $r = test()->withHeaders(['Authorization' => "Bearer {$texto}"])->getJson("/v1/consultas/{$protocolo}")->assertOk();
    $tribunal = collect($r->json('data.0.tribunais'))->firstWhere('fonte', 'certidao_stj');

    expect($tribunal['estado'])->toBe('falhou')
        ->and($tribunal['estornado'])->toBeTrue()
        ->and((float) $r->json('header.price'))->toBe(0.0)
        ->and($r->json('data.0.resumo.tribunais_com_falha'))->toBe(1);
});
