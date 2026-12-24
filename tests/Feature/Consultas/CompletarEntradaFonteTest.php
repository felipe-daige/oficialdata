<?php

use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\Participante;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    // São Bernardo usa a revenda, que pode estar desligada independentemente da CND própria.
    config(['consultas.cnd_municipal.infosimples_ativo' => true]);
});

/**
 * Lote à la carte FINALIZADO de um CNPJ de São Bernardo com a CND Municipal INDISPONÍVEL por falta
 * de inscrição municipal — o estado do lote #815 (2026-09-30).
 *
 * @return array{0: ConsultaLote, 1: Participante, 2: User}
 */
function loteSaoBernardoSemIm(array $user = []): array
{
    config()->set('consultas.cnd_municipal.slugs_indisponiveis', []);
    config()->set('consultas.cnd_municipal.requer_im', ['sp:sao-bernardo-do-campo']);
    config()->set('consultas.cnd_municipal.requer_requerente', ['pref/sp/sao-bernardo/cnd']);
    config()->set('consultas.cnd_municipal.param_im', ['pref/sp/sao-bernardo/cnd' => 'inscricao']);

    $u = User::factory()->create(array_merge([
        'cpf' => '11144477735', 'telefone' => '(11) 99999-8888', 'sobrenome' => 'Teste',
    ], $user));
    $clienteId = DB::table('clientes')->insertGetId([
        'user_id' => $u->id, 'razao_social' => 'EMP', 'documento' => '00000000000100',
        'is_empresa_propria' => true, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $p = Participante::create([
        'user_id' => $u->id, 'cliente_id' => $clienteId, 'documento' => '58071614000144',
        'razao_social' => 'MASIPACK', 'uf' => 'SP', 'municipio' => 'São Bernardo do Campo',
    ]);
    $lote = ConsultaLote::create([
        'user_id' => $u->id, 'cliente_id' => $clienteId, 'status' => 'concluido',
        'total_participantes' => 1, 'creditos_cobrados' => 0, 'tab_id' => 'tab-x',
        'fontes_selecionadas' => ['cnd_municipal'],
    ]);
    ConsultaResultado::create([
        'consulta_lote_id' => $lote->id, 'participante_id' => $p->id, 'status' => 'sucesso',
        'resultado_dados' => [
            '_alvo_contexto' => ['uf' => 'SP', 'municipio' => 'São Bernardo do Campo', 'documento' => '58071614000144', 'tipo_pessoa' => 'PJ'],
            'cnd_municipal' => ['status' => 'INDISPONIVEL', 'mensagem' => 'exige inscrição municipal'],
        ],
    ]);

    return [$lote, $p, $u];
}

function postarIm(ConsultaLote $lote, Participante $p, User $u, string $valor = '123456')
{
    return test()->actingAs($u)->postJson(route('app.consulta.lote.completar-entrada', ['id' => $lote->id]), [
        'alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'cnd_municipal',
        'campo' => 'inscricao_municipal', 'valor' => $valor,
    ]);
}

it('grava a IM no cadastro e roda só a CND Municipal daquele alvo', function () {
    Bus::fake();
    [$lote, $p, $u] = loteSaoBernardoSemIm();

    app(\App\Services\SaldoService::class)->add($u, 50, 'manual_add', 'teste');
    $antes = app(\App\Services\SaldoService::class)->getBalance($u);

    $r = postarIm($lote, $p, $u)->assertOk()->assertJson(['success' => true]);

    // Cobra o preço de venda da fonte no lote — e o envelope que o FecharRetryService liquida.
    $cobrado = (float) $r->json('valor_cobrado_reais');
    expect($cobrado)->toBeGreaterThan(0);
    expect(app(\App\Services\SaldoService::class)->getBalance($u->fresh()))->toBe(round($antes - $cobrado, 2));
    expect(\Illuminate\Support\Facades\Cache::get("consulta_retry_charge:{$lote->id}:participante:{$p->id}"))
        ->toBe(['fontes' => ['cnd_municipal' => $cobrado]]);

    expect($p->fresh()->inscricao_municipal)->toBe('123456');
    expect($lote->fresh()->status)->toBe(ConsultaLote::STATUS_PROCESSANDO);
    // O bloco INDISPONÍVEL antigo sai — senão o job leria a fonte como "já consultada" e pularia.
    expect(ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados)
        ->not->toHaveKey('cnd_municipal');
    Bus::assertBatched(fn ($batch) => $batch->jobs->count() === 1
        && $batch->jobs->first()->somenteFontes === ['cnd_municipal']
        && $batch->jobs->first()->alvoId === $p->id);
});

it('sem telefone do dono da conta recusa ANTES de cobrar e não grava nada', function () {
    Bus::fake();
    [$lote, $p, $u] = loteSaoBernardoSemIm(['telefone' => '']);

    // Dono sem celular já para na porta (`ExigeVerificacaoContato`, 409) antes de chegar aqui; a
    // checagem do requerente segue valendo para o colaborador com celular cujo DONO não tem
    // telefone. Tirar a porta isola essa segunda trava.
    postarIm($lote, $p, $u)->assertStatus(409);
    test()->withoutMiddleware(\App\Http\Middleware\ExigeVerificacaoContato::class);

    postarIm($lote, $p, $u)->assertStatus(422)->assertJsonFragment(['message' => 'CND Municipal de São Bernardo do Campo/SP exige os dados de quem pede a certidão. Complete no seu perfil: telefone.']);

    expect($p->fresh()->inscricao_municipal)->toBeNull();
    expect($lote->fresh()->status)->toBe('concluido');
    Bus::assertNothingBatched();
});

it('sem saldo devolve 402 e não despacha', function () {
    Bus::fake();
    [$lote, $p, $u] = loteSaoBernardoSemIm();

    postarIm($lote, $p, $u)->assertStatus(402);
    expect($p->fresh()->inscricao_municipal)->toBeNull();
    expect($lote->fresh()->status)->toBe('concluido');
    Bus::assertNothingBatched();
});

it('recusa campo que a fonte não pediu e lote de outro usuário', function () {
    Bus::fake();
    [$lote, $p, $u] = loteSaoBernardoSemIm();

    test()->actingAs($u)->postJson(route('app.consulta.lote.completar-entrada', ['id' => $lote->id]), [
        'alvo_tipo' => 'participante', 'alvo_id' => $p->id, 'fonte' => 'cnd_municipal',
        'campo' => 'razao_social', 'valor' => 'X',
    ])->assertStatus(422);

    postarIm($lote, $p, User::factory()->create())->assertNotFound();
    Bus::assertNothingBatched();
});

it('o card da CND Municipal mostra o campo para informar a IM', function () {
    [$lote, $p, $u] = loteSaoBernardoSemIm();

    $this->actingAs($u)->get(route('app.consulta.lote.show', ['id' => $lote->id]))
        ->assertOk()
        // A URL do POST só existe no FORMULÁRIO (o JS lê de `data-url`) — `data-pede-entrada`
        // sozinho casava com o seletor do script e passava sem formulário nenhum.
        ->assertSee('/app/consulta/lote/'.$lote->id.'/completar-entrada', false)
        ->assertSee('só emite a CND com a inscrição municipal');
});

it('ponta a ponta: continuar chama São Bernardo com `inscricao` e o requerente, e grava a CND', function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'tok');
    Http::fake(['api.infosimples.com/*' => Http::response([
        'code' => 200, 'header' => ['billable' => true, 'price' => '0.24'],
        'data' => [['conseguiu_emitir_certidao_negativa' => true, 'mensagem' => 'Certidão negativa emitida']],
    ], 200)]);
    [$lote, $p, $u] = loteSaoBernardoSemIm();
    app(\App\Services\SaldoService::class)->add($u, 50, 'manual_add', 'teste');

    postarIm($lote, $p, $u)->assertOk();

    Http::assertSent(fn ($req) => str_contains($req->url(), 'pref/sp/sao-bernardo/cnd')
        && ($req['inscricao'] ?? null) === '123456'
        && ($req['requerente_cpf'] ?? null) === '11144477735'
        && ($req['requerente_telefone'] ?? null) === '11999998888'
        && filled($req['requerente_email'] ?? null)
        && filled($req['requerente_nome'] ?? null));

    $dados = ConsultaResultado::where('consulta_lote_id', $lote->id)->first()->resultado_dados;
    expect(strtoupper((string) ($dados['cnd_municipal']['status'] ?? '')))->not->toBe('INDISPONIVEL');
});
