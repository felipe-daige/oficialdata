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
 *  2. teto de consultas EM ANDAMENTO por conta e no total da API: passou, `429` sem cobrar;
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

it('passou do teto de consultas em andamento da conta: 429 com Retry-After, sem lote e sem débito', function () {
    config()->set('api.em_voo.por_conta', 2);
    [, $owner, $texto] = contaApiIsolamento();

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    $saldo = app(SaldoService::class)->getBalance($owner);

    $r = pedirPesquisaPreviaApi($texto);

    $r->assertStatus(429)->assertJsonPath('header.billable', false);
    expect($r->headers->get('Retry-After'))->not->toBeNull()
        ->and(ConsultaLote::where('user_id', $owner->id)->count())->toBe(2)
        ->and(app(SaldoService::class)->getBalance($owner))->toBe($saldo)
        // A recusa não manda o cliente usar cabeçalho que não pedimos (27/10/2026).
        ->and($r->getContent())->not->toContain('Idempotency')
        ->and($r->getContent())->not->toContain('identificador opcional');
});

it('a recusa por teto não fica gravada na chave: repetir depois que liberar executa', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    $chave = (string) Str::uuid();
    pedirPesquisaPreviaApi($texto, $chave)->assertStatus(429);

    ConsultaLote::where('user_id', $owner->id)->update(['status' => ConsultaLote::STATUS_CONCLUIDO]);

    pedirPesquisaPreviaApi($texto, $chave)->assertStatus(202);
});

it('lote travado há mais que a janela não prende a conta para sempre', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);

    ConsultaLote::where('user_id', $owner->id)->update(['created_at' => now()->subMinutes(121)]);

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
});

it('consulta da TELA em andamento não conta no teto da API', function () {
    config()->set('api.em_voo.por_conta', 1);
    [, $owner, $texto] = contaApiIsolamento();
    pedirPesquisaPreviaApi($texto)->assertStatus(202);
    ConsultaLote::where('user_id', $owner->id)->update(['origem' => null]);

    pedirPesquisaPreviaApi($texto)->assertStatus(202);
});

it('o teto global da API vale somando todas as contas', function () {
    config()->set('api.em_voo.global', 2);
    [, , $a] = contaApiIsolamento();
    [, , $b] = contaApiIsolamento();
    [, $ownerC, $c] = contaApiIsolamento();

    pedirPesquisaPreviaApi($a)->assertStatus(202);
    pedirPesquisaPreviaApi($b)->assertStatus(202);

    $r = pedirPesquisaPreviaApi($c)->assertStatus(429);
    expect(ConsultaLote::where('user_id', $ownerC->id)->count())->toBe(0)
        ->and($r->getContent())->not->toContain('Idempotency');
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
