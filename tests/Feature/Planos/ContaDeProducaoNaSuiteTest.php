<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Consultas\PrecoOnr;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * 🔴 `planos.onr.taxas_por_conta` e `planos.onr.cota_sem_taxa_contas` guardam ids de conta de
 * PRODUÇÃO (101, 86), e na suíte os ids de conta só crescem: a sequence do Postgres não volta no
 * rollback, e arquivo sem RefreshDatabase grava de vez. Quando uma conta de teste caía no 101, o
 * `PlanoIntegradorTest` via 'preco_negociado' no lugar de 'taxa_integrador' (intermitente,
 * 08/12/2026). O `TestCase` zera os dois mapas; quem testa a regra monta o próprio.
 */
it('conta de teste com o id de uma conta de produção não herda a taxa combinada dela', function () {
    $producao = (require base_path('config/planos.php'))['onr']['taxas_por_conta'];
    expect($producao)->not->toBeEmpty();
    $id = array_key_first($producao);

    $conta = Account::find($id) ?? Account::forceCreate([
        'id' => $id, 'owner_user_id' => User::factory()->create()->id, 'nome' => 'Conta '.$id,
    ]);

    PrecoOnr::condicao('registradores_matricula', ['user_id' => $conta->owner_user_id], $explicacao);

    expect($conta->id)->toBe($id)
        ->and($explicacao['motivo'] ?? null)->not->toBe('preco_negociado');
});

it('a suíte começa sem as contas de produção nos mapas de cartório', function () {
    expect(config('planos.onr.taxas_por_conta'))->toBe([])
        ->and(config('planos.onr.cota_sem_taxa_contas'))->toBe([]);
});
