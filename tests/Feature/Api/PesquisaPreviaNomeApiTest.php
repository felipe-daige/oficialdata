<?php

use App\Models\ConsultaLote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;

uses(RefreshDatabase::class);

/**
 * O ONR exige o nome do pesquisado (`422`, "nome_pesquisado é obrigatório" — lotes 904/905,
 * 2026-10-08). Para CNPJ o motor resolve pela Receita; para CPF não há fonte grátis do nome, então a
 * API recusa NA ENTRADA, antes de cobrar — e não depois, com estorno e pedido parado.
 */
beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
    Bus::fake();
});

/** @return array{0: \App\Models\User, 1: string} */
function contaApiNomePrevia(): array
{
    $owner = \App\Models\User::factory()->create(['empresa' => 'Conta nome']);
    assinarPlanoTeste($owner);
    $conta = app(\App\Services\Accounts\AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);

    \App\Models\Cliente::create([
        'user_id' => $owner->id, 'tipo_pessoa' => 'PJ', 'documento' => '11222333000181',
        'nome' => 'Conta nome', 'razao_social' => 'Conta nome', 'is_empresa_propria' => true, 'ativo' => true,
    ]);

    $texto = app(\App\Services\Api\TokenApiService::class)
        ->emitir($conta->refresh(), $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto'];
    app(\App\Services\SaldoService::class)->add($owner, 200.0, type: 'purchase', description: 'Teste');

    return [$owner, $texto];
}

function postPrevia(object $teste, string $texto, array $corpo): \Illuminate\Testing\TestResponse
{
    return $teste->withHeaders([
        'Authorization' => "Bearer {$texto}",
        'Idempotency-Key' => (string) \Illuminate\Support\Str::uuid(),
    ])->postJson('/v1/consultas/pesquisa-previa-bens', $corpo);
}

it('CPF sem nome é recusado na entrada, sem cobrar nem criar lote', function () {
    [$owner, $texto] = contaApiNomePrevia();
    $saldo = (float) app(\App\Services\SaldoService::class)->getBalance($owner);

    $r = postPrevia($this, $texto, [
        'cpf_cnpj' => '44227304873', 'uf' => 'SP',
        'finalidade' => 'Execução de título extrajudicial, processo 1234567-89.2026.8.26.0100.',
    ]);

    expect($r->status())->toBe(422)
        ->and(json_encode($r->json('errors'), JSON_UNESCAPED_UNICODE))->toContain('nome')
        ->and(ConsultaLote::count())->toBe(0)
        ->and((float) app(\App\Services\SaldoService::class)->getBalance($owner->fresh()))->toBe($saldo);
});

it('CPF com nome segue normalmente', function () {
    [, $texto] = contaApiNomePrevia();

    $r = postPrevia($this, $texto, [
        'cpf_cnpj' => '44227304873', 'uf' => 'SP', 'nome' => 'FULANO DE TAL',
        'finalidade' => 'Execução de título extrajudicial, processo 1234567-89.2026.8.26.0100.',
    ]);

    expect($r->status())->toBe(202);
});

it('CNPJ sem nome segue: a razão social vem da Receita no motor', function () {
    [, $texto] = contaApiNomePrevia();

    $r = postPrevia($this, $texto, ['cpf_cnpj' => '18236120000158', 'uf' => 'SP']);

    expect($r->status())->toBe(202);
});
