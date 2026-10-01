<?php

use App\Models\ConsultaLote;
use App\Models\SaldoTransacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Backfill do débito órfão: até 2026-09-12 a linha do ledger da consulta nascia sem
 * `source_type`/`source_id` porque o lote — o comprovante do que foi cobrado — só é criado
 * DEPOIS do dinheiro sair. Sem a amarra, a trilha do admin não sabe qual membro da equipe pediu
 * o lote e o estorno não herda o ator, deixando de devolver cota a quem gastou.
 *
 * A chave de reconciliação é (dono, valor, instante): o débito e o `create()` do lote acontecem
 * na MESMA requisição, e `creditos_cobrados` guarda exatamente o que saiu do caixa.
 */
function loteDeDebitoOrfao(User $user, float $valor, string $em, array $extra = []): ConsultaLote
{
    $lote = ConsultaLote::create(array_merge([
        'user_id' => $user->id, 'status' => 'concluido', 'total_participantes' => 1,
        'creditos_cobrados' => $valor, 'tab_id' => 'tab-backfill',
    ], $extra));

    // `created_at` não é fillable: escrever o instante pelo `create()` seria descartado em
    // silêncio, e TODO registro do teste nasceria em `now()` — o casamento por instante passaria
    // por acaso.
    return tap($lote->forceFill(['created_at' => $em, 'updated_at' => $em]))->save();
}

function debitoOrfao(User $user, float $valor, string $em, ?int $ator = null, string $tipo = 'consulta_lote'): SaldoTransacao
{
    $tx = SaldoTransacao::create([
        'user_id' => $user->id, 'actor_user_id' => $ator, 'amount' => -$valor,
        'balance_after' => 0, 'type' => $tipo, 'description' => 'Consulta à la carte',
    ]);

    return tap($tx->forceFill(['created_at' => $em, 'updated_at' => $em]))->save();
}

it('amarra o débito órfão ao lote de mesmo dono, valor e instante', function () {
    $user = User::factory()->create();
    $lote = loteDeDebitoOrfao($user, 0.24, '2026-09-09 13:26:00');
    $debito = debitoOrfao($user, 0.24, '2026-09-09 13:26:00');

    $this->artisan('saldo:vincular-debitos-orfaos')->assertSuccessful();

    expect($debito->fresh()->source_type)->toBe(ConsultaLote::class)
        ->and($debito->fresh()->source_id)->toBe($lote->id);
});

it('não rouba o lote já reivindicado por outro débito igual do mesmo minuto', function () {
    $user = User::factory()->create();
    $primeiro = loteDeDebitoOrfao($user, 1.00, '2026-08-26 19:58:07');
    $segundo = loteDeDebitoOrfao($user, 1.00, '2026-08-26 19:58:22');
    $debitoA = debitoOrfao($user, 1.00, '2026-08-26 19:58:07');
    $debitoB = debitoOrfao($user, 1.00, '2026-08-26 19:58:22');

    $this->artisan('saldo:vincular-debitos-orfaos')->assertSuccessful();

    expect($debitoA->fresh()->source_id)->toBe($primeiro->id)
        ->and($debitoB->fresh()->source_id)->toBe($segundo->id);
});

it('o débito cujo lote nunca nasceu não rouba o lote do débito seguinte', function () {
    // Caso real (user 1, 2026-08-28): a tx das 02:08:48 nunca virou lote — a execução morreu
    // antes do `create()`. A tx seguinte, das 02:09:12, é a dona do lote #427, criado no MESMO
    // segundo. Casar por janela sem preferir o instante exato transferia o lote para a tx errada,
    // e o executor exibido na trilha passaria a ser o de outro pedido.
    $user = User::factory()->create();
    $abortado = debitoOrfao($user, 1.00, '2026-08-28 02:08:48');
    $real = debitoOrfao($user, 1.00, '2026-08-28 02:09:12');
    $lote = loteDeDebitoOrfao($user, 1.00, '2026-08-28 02:09:12');

    $this->artisan('saldo:vincular-debitos-orfaos')->assertSuccessful();

    expect($real->fresh()->source_id)->toBe($lote->id)
        ->and($abortado->fresh()->source_type)->toBeNull();
});

it('deixa em paz o débito sem lote correspondente', function () {
    $user = User::factory()->create();
    // Investigação cobra com `type = consulta_lote` e nunca abre lote: valor igual, lote nenhum.
    $debito = debitoOrfao($user, 1.00, '2026-09-06 01:15:15');

    $this->artisan('saldo:vincular-debitos-orfaos')->assertSuccessful();

    expect($debito->fresh()->source_type)->toBeNull();
});

it('o estorno sem ator herda quem pagou o lote, devolvendo a cota', function () {
    $user = User::factory()->create();
    $assento = User::factory()->create();
    $lote = loteDeDebitoOrfao($user, 0.44, '2026-09-07 09:00:00');
    debitoOrfao($user, 0.44, '2026-09-07 09:00:00', $assento->id);

    $estorno = SaldoTransacao::create([
        'user_id' => $user->id, 'actor_user_id' => null, 'amount' => 0.20,
        'balance_after' => 0, 'type' => 'consulta_refund', 'description' => 'Fonte indisponível',
        'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    $this->artisan('saldo:vincular-debitos-orfaos')->assertSuccessful();

    expect($estorno->fresh()->actor_user_id)->toBe($assento->id);
});

it('--dry-run relata sem gravar', function () {
    $user = User::factory()->create();
    loteDeDebitoOrfao($user, 0.24, '2026-09-09 13:26:00');
    $debito = debitoOrfao($user, 0.24, '2026-09-09 13:26:00');

    $this->artisan('saldo:vincular-debitos-orfaos --dry-run')->assertSuccessful();

    expect($debito->fresh()->source_type)->toBeNull();
});

it('--dry-run conta o estorno que herdaria o ator do débito ainda não amarrado', function () {
    // O ensaio precisa relatar o efeito COMPLETO. Como a herança do ator depende da amarra que a
    // passada anterior faria, ler só o que já está no banco faria o ensaio dizer "0 estornos" e o
    // operador aprovaria a rodada sem saber que ela mexe em cota de gente.
    $user = User::factory()->create();
    $assento = User::factory()->create();
    $lote = loteDeDebitoOrfao($user, 0.44, '2026-09-07 09:00:00');
    debitoOrfao($user, 0.44, '2026-09-07 09:00:00', $assento->id);

    $estorno = SaldoTransacao::create([
        'user_id' => $user->id, 'actor_user_id' => null, 'amount' => 0.20,
        'balance_after' => 0, 'type' => 'consulta_refund', 'description' => 'Fonte indisponível',
        'source_type' => ConsultaLote::class, 'source_id' => $lote->id,
    ]);

    $this->artisan('saldo:vincular-debitos-orfaos --dry-run')
        ->expectsOutputToContain('Estornos que herdaram o ator: 1')
        ->assertSuccessful();

    expect($estorno->fresh()->actor_user_id)->toBeNull();
});
