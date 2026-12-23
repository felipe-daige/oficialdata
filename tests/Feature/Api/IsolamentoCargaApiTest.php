<?php

use App\Models\ConsultaLote;
use App\Models\Participante;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Services\Consultas\Aplicabilidade\AplicabilidadeMatriz;
use App\Services\Consultas\Aplicabilidade\Modo;
use App\Services\Consultas\ExecutarLoteAvulsoService;
use App\Services\SaldoService;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Bus\PendingBatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/**
 * Fase 9 do padrão da API (2026-10-14): o integrador não pode atrasar quem usa a TELA.
 *
 * Três travas, cada uma com o seu teste:
 *  1. o lote da API roda na fila `api`, num worker só dela — nunca na `default` da tela;
 *  2. teto de consultas EM ANDAMENTO por conta e no total da API: passou, ESPERA A VEZ (07/12/2026; era `429`);
 *  3. balde por CONTA no rate limit, além do balde por token (20 tokens × 60/min = 1.200/min).
 */
function contaApiIsolamento(float $saldo = 500.0): array
{
    $owner = User::factory()->create(['empresa' => 'Integrador isolado']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);

    App\Models\Cliente::create([
        'user_id' => $owner->id,
        'tipo_pessoa' => 'PJ',
        'documento' => '11222333000181',
        'nome' => 'Integrador isolado',
        'razao_social' => 'Integrador isolado',
        'is_empresa_propria' => true,
        'ativo' => true,
    ]);

    $texto = app(TokenApiService::class)->emitir($conta->refresh(), $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];
    app(SaldoService::class)->add($owner, $saldo, type: 'purchase', description: 'Teste');

    return [$conta, $owner, $texto];
}

function pedirPesquisaPreviaApi(string $texto, ?string $chave = null): Illuminate\Testing\TestResponse
{
    Auth::forgetGuards();

    return test()->withHeaders([
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => $chave ?? (string) Str::uuid(),
    ])->postJson('/v1/consultas/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);
}

beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    config()->set('api.fila', 'api');
    config()->set('api.em_voo', ['por_conta' => 50, 'global' => 500, 'janela_minutos' => 120]);
    Bus::fake();
});

// ---------------------------------------------------------------- 1. fila própria

it('o lote aceito pela API vai para a fila api', function () {
    [, , $texto] = contaApiIsolamento();

    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === 'api');
});

it('a consulta da tela continua na fila padrão, e a mesma chamada com modo api vai para a api', function () {
    $this->seed(SubscriptionPlanSeeder::class);
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'token-de-teste');

    $owner = User::factory()->create();
    app(SaldoService::class)->add($owner, 100.0, type: 'purchase', description: 'Teste');
    $participante = Participante::create([
        'user_id' => $owner->id,
        'cliente_id' => donoTeste($owner->id),
        'documento' => '19131243000197',
        'razao_social' => 'ALVO',
    ]);
    $alvo = [
        'tipo' => 'participante', 'id' => $participante->id, 'tipo_pessoa' => 'PJ',
        'documento' => '19131243000197', 'cnpj' => '19131243000197',
    ];
    $matriz = app(AplicabilidadeMatriz::class)->montar(['cndt'], [$alvo], Modo::EXECUCAO);

    app(ExecutarLoteAvulsoService::class)->executar($owner, $matriz, ['tab_id' => (string) Str::uuid()]);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === null);
    Bus::assertBatchCount(1);

    app(ExecutarLoteAvulsoService::class)->executar($owner, $matriz, ['tab_id' => (string) Str::uuid(), 'modo' => 'api']);
    Bus::assertBatched(fn (PendingBatch $batch) => $batch->queue() === 'api');
});

// ---------------------------------------------------------------- 2. teto em andamento

/** Posição na espera do lote, ou `null` se ele entrou na vez. */
function esperaDoLote(ConsultaLote $lote): ?int
{
    $espera = $lote->refresh()->resultado_resumo['api_espera'] ?? null;

    return is_array($espera) ? (int) $espera['posicao'] : null;
}

/*
 * 🔴 Desde 07/12/2026 o teto NÃO recusa (decisão do Felipe, depois de o Marvin levar três `429` numa
 * rajada de pesquisas prévias): a consulta é aceita e cobrada, e o lote espera a vez da conta.
 */
it('passou do teto de consultas em andamento da conta: aceita, cobra e o lote espera a vez', function () {
    config()->set('api.em_voo.por_conta', 2);
    [, $owner, $texto] = contaApiIsolamento();

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    $saldo = app(SaldoService::class)->getBalance($owner);

    $r = pedirPesquisaPreviaApi($texto)->assertStatus(202);

    $lotes = ConsultaLote::where('user_id', $owner->id)->orderBy('id')->get();
    expect($lotes)->toHaveCount(3)
        ->and(esperaDoLote($lotes[0]))->toBeNull()
        ->and(esperaDoLote($lotes[1]))->toBeNull()
        ->and(esperaDoLote($lotes[2]))->toBe(1)
        ->and((string) $r->json('data.0.protocolo'))->toBe((string) $lotes[2]->id)
        ->and(app(SaldoService::class)->getBalance($owner))->toBeLessThan($saldo);
});

it('quem chega depois espera atrás de quem já esperava, mesmo que uma vaga abra', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    // A vaga abriu, mas o 2º ainda não a tomou: o 3º entra atrás dele.
    ConsultaLote::where('user_id', $owner->id)->orderBy('id')->first()->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    $lotes = ConsultaLote::where('user_id', $owner->id)->orderBy('id')->get();
    expect(esperaDoLote($lotes[1]))->toBe(1)->and(esperaDoLote($lotes[2]))->toBe(2);
});

it('lote travado há mais que a janela não prende a conta para sempre', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    ConsultaLote::where('user_id', $owner->id)->update(['created_at' => now()->subMinutes(121)]);

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    expect(esperaDoLote(ConsultaLote::where('user_id', $owner->id)->latest('id')->first()))->toBeNull();
});

it('consulta da TELA em andamento não conta no teto da API', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    ConsultaLote::where('user_id', $owner->id)->update(['origem' => null]);

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    expect(esperaDoLote(ConsultaLote::where('user_id', $owner->id)->latest('id')->first()))->toBeNull();
});

it('o teto global da API vale somando todas as contas, e quem passa dele espera', function () {
    config()->set('api.em_voo.global', 2);
    [, , $a] = contaApiIsolamento();
    [, , $b] = contaApiIsolamento();
    [, $ownerC, $c] = contaApiIsolamento();

    pedirPesquisaPreviaApi($a)->assertStatus(202);
    pedirPesquisaPreviaApi($b)->assertStatus(202);

    pedirPesquisaPreviaApi($c)->assertStatus(202);
    expect(esperaDoLote(ConsultaLote::where('user_id', $ownerC->id)->firstOrFail()))->toBe(1);
});

it('o job de lote na espera só roda quando a conta tem vez, e o mais antigo vai primeiro', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    [$primeiro, $segundo, $terceiro] = ConsultaLote::where('user_id', $owner->id)->orderBy('id')->get()->all();
    $vaga = app(App\Services\Api\VagaApiConta::class);

    expect($vaga->tomar($segundo->id))->toBeFalse();

    $primeiro->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);
    expect($vaga->tomar($terceiro->id))->toBeFalse()
        ->and($vaga->tomar($segundo->id))->toBeTrue()
        ->and($vaga->esperando($segundo->refresh()))->toBeFalse()
        // Tomou a vez: o 3º continua esperando, e o 2º não perde a vaga numa reentrega.
        ->and($vaga->tomar($terceiro->id))->toBeFalse()
        ->and($vaga->tomar($segundo->id))->toBeTrue();
});

it('o job na espera volta à fila sem rodar, e sem gastar tentativa', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs) {
        $jobs = [...$jobs, ...$batch->jobs->all()];

        return true;
    });
    $job = collect($jobs)->first(fn ($j) => $j instanceof App\Jobs\ProcessarConsultaJob && $j->esperaVagaApi);

    expect($job)->not->toBeNull()
        ->and($job->posicaoEsperaApi)->toBe(1)
        ->and($job->retryUntil())->not->toBeNull()
        ->and($job->maxExceptions)->toBe(3);
});

it('lote que esperou a vez não é devolvido pelo expirar-travados por ter esperado', function () {
    config()->set('consultas.lote.stale_minutos', 20);
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    [$primeiro, $segundo] = ConsultaLote::where('user_id', $owner->id)->orderBy('id')->get()->all();
    ConsultaLote::whereKey([$primeiro->id, $segundo->id])->update(['created_at' => now()->subMinutes(30)]);

    $desfecho = app(App\Services\Consultas\DesfechoLoteResolver::class);
    expect($desfecho->expirado($primeiro->refresh()))->toBeTrue()
        ->and($desfecho->expirado($segundo->refresh()))->toBeFalse()
        ->and($desfecho->janelaMinutosDe($segundo))->toBe(40);
});

// ---------------------------------------------------------------- 3. balde por conta

it('dois tokens da MESMA conta dividem um balde só por minuto', function () {
    config()->set('api.rate_limit.por_minuto', 100);
    config()->set('api.rate_limit.por_conta_minuto', 3);
    [$conta, $owner, $primeiro] = contaApiIsolamento();
    $segundo = app(TokenApiService::class)->emitir($conta, $owner, 'Outro script', ['consultas:pesquisa-previa-bens'])['texto'];

    foreach ([$primeiro, $segundo, $primeiro] as $texto) {
        Auth::forgetGuards();
        $this->withHeader('Authorization', "Bearer {$texto}")->getJson('/v1/token')->assertOk();
    }

    Auth::forgetGuards();
    $r = $this->withHeader('Authorization', "Bearer {$segundo}")->getJson('/v1/token');

    $r->assertStatus(429);
    expect($r->headers->get('Retry-After'))->not->toBeNull();
});

it('o balde de uma conta não esvazia o de outra', function () {
    config()->set('api.rate_limit.por_minuto', 100);
    config()->set('api.rate_limit.por_conta_minuto', 1);
    [, , $a] = contaApiIsolamento();
    [, , $b] = contaApiIsolamento();

    $this->withHeader('Authorization', "Bearer {$a}")->getJson('/v1/token')->assertOk();
    Auth::forgetGuards();
    $this->withHeader('Authorization', "Bearer {$b}")->getJson('/v1/token')->assertOk();
});

it('a exceção de uma conta vale para o token e para a soma de tokens, sem atingir a vizinha', function () {
    [$conta, $owner, $a] = contaApiIsolamento();
    $b = app(TokenApiService::class)->emitir($conta, $owner, 'Segundo', ['consultas:pesquisa-previa-bens'])['texto'];
    [, , $outra] = contaApiIsolamento();
    config(['api.rate_limit.contas' => [$conta->id => 62], 'api.rate_limit.por_minuto' => 60, 'api.rate_limit.por_conta_minuto' => 120]);
    $this->freezeTime();
    $token = function ($texto) {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$texto)->getJson('/v1/token');
    };
    foreach (range(1, 60) as $_) {
        $token($a)->assertOk();
        $token($outra)->assertOk();
    }
    $token($outra)->assertStatus(429);
    $token($a)->assertOk();
    $token($b)->assertOk();
    $token($b)->assertStatus(429);
});
