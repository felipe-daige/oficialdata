<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

/**
 * Fase 7 de docs/plataforma/api/padrao-de-implementacao.md.
 *
 * Sem esta linha todo suporte vira "reproduz aí que eu olho": o cliente cita o `request_id` e não
 * há onde procurar. E sem `duracao_ms` gravado desde a primeira chamada, nunca haverá p95 — que é
 * exatamente por que a documentação de hoje publica "não medido".
 */
function contaObs(): array
{
    $owner = User::factory()->create(['empresa' => 'Conta Log']);
    assinarPlanoTeste($owner);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    liberarApiTeste($owner);
    $conta->refresh();

    return [$conta, app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens'])['texto']];
}

beforeEach(function () {
    config()->set('rpa.ativo', true);
    config()->set('rpa.token', 'token-de-teste');
});

it('grava uma linha por chamada, com duracao_ms e o mesmo request_id da resposta', function () {
    [$conta, $texto] = contaObs();
    Log::spy();

    $r = $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19131243000197', 'uf' => 'MS']);

    Log::shouldHaveReceived('info')
        ->withArgs(function (string $mensagem, array $ctx) use ($r, $conta) {
            return $mensagem === 'API pública · chamada'
                && ($ctx['request_id'] ?? null) === $r->json('header.request_id')
                && ($ctx['conta_id'] ?? null) === $conta->id
                && ($ctx['endpoint'] ?? null) === 'api.v1.orcamento.pesquisa-previa-bens'
                && ($ctx['code'] ?? null) === 200
                && ($ctx['billable'] ?? null) === false
                && is_int($ctx['duracao_ms'] ?? null);
        })
        ->once();
});

it('nunca grava o documento inteiro — só os 4 últimos', function () {
    [, $texto] = contaObs();
    Log::spy();

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '19.131.243/0001-97', 'uf' => 'MS']);

    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $m, array $ctx) => $m === 'API pública · chamada'
            && ($ctx['alvo'] ?? null) === '***0197'
            && ! str_contains((string) json_encode($ctx), '19131243000197'))
        ->once();
});

it('registra também a chamada que falhou — é a que vira chamado', function () {
    [, $texto] = contaObs();
    Log::spy();

    $this->withHeader('Authorization', "Bearer {$texto}")
        ->postJson('/v1/orcamento/pesquisa-previa-bens', ['cpf_cnpj' => '11111111111111', 'uf' => 'MS'])
        ->assertStatus(422);

    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $m, array $ctx) => $m === 'API pública · chamada'
            && ($ctx['code'] ?? null) === 422
            && ($ctx['billable'] ?? null) === false)
        ->once();
});
