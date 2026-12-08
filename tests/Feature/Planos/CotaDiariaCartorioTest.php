<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;

/*
 * Cartório com a cota diária (Felipe, 08/12/2026): fora da cota, a taxa do degrau do plano (o
 * Comercial ganha degrau próprio); dentro da cota diária de cartório do Escritório e do Comercial,
 * só o emolumento. A faixa de volume do cartório vale só pela API: na tela, quem não assina paga o
 * cheio e o desconto é o plano.
 * Spec: docs/superpowers/specs/2026-12-08-planos-cota-diaria-design.md
 */

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Http::preventStrayRequests();
    config(['planos.cota_diaria.ativa' => true]);
});

function contaCartorioDiaria(string $codigo): User
{
    $user = usuarioNoPlano($codigo);
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

test('fora da cota, cada plano paga a taxa do seu degrau; o Comercial tem degrau próprio', function (string $codigo, array $esperado) {
    $user = contaCartorioDiaria($codigo);

    foreach ([null, MargemOnrResolver::CANAL_API] as $canal) {
        foreach (array_combine(PrecoOnr::FONTES, $esperado) as $fonte => $taxa) {
            $alvo = ['user_id' => $user->id, '_posicao_volume' => [$fonte => 1]] + ($canal !== null ? ['canal' => $canal] : []);

            expect(PrecoOnr::condicao($fonte, $alvo, $explicacao)['taxa'])->toBe($taxa)
                ->and($explicacao['motivo'])->toBe('taxa_do_plano');
        }
    }
})->with([
    ['essencial', [6.0, 8.0, 10.0]],
    ['escritorio', [2.90, 3.90, 4.90]],
    ['corporativo', [1.90, 1.90, 2.90]],
]);

test('dentro da cota diária de cartório o ato sai só pelo emolumento', function (string $codigo) {
    $user = contaCartorioDiaria($codigo);

    foreach (PrecoOnr::FONTES as $fonte) {
        expect(PrecoOnr::taxaNaCota($fonte, $user))->toBe(0.0);
    }
})->with(['escritorio', 'corporativo']);

test('na tela quem não assina paga o cheio no 60º ato do mês; pela API, a faixa de atacado', function () {
    $user = contaCartorioDiaria('free');
    $fonte = 'registradores_certidao';
    $alvo = ['user_id' => $user->id, '_posicao_volume' => [$fonte => 60]];

    expect(PrecoOnr::condicao($fonte, $alvo)['taxa'])->toBe((float) config('planos.onr.taxas.'.$fonte))
        ->and(PrecoOnr::condicao($fonte, $alvo + ['canal' => MargemOnrResolver::CANAL_API])['taxa'])
        ->toBe((float) config('planos.onr.faixas_volume.taxas.atacado.'.$fonte));
});

test('o texto das taxas por plano inclui o Comercial', function () {
    expect(PrecoOnr::textoTaxasNaCota())->toContain('Comercial');
});
