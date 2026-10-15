<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Reajuste das taxas ONR de 2026-10-14 (API 5/10/15 → 10/15/20): quem está em PILOTO de API segue
 * na taxa combinada até o último dia do piloto — mudar o preço no meio do teste é mudar a regra do
 * teste. Vencido o piloto, a conta paga a tabela vigente sem que ninguém mexa nela.
 */
function donoEmPiloto(?string $ate, bool $vendidoNaTaxaDoPiloto = true): User
{
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    config([
        'api.piloto_contas' => $ate === null ? [] : [$conta->id => $ate],
        'api.onr_taxas_piloto_contas' => $vendidoNaTaxaDoPiloto ? [$conta->id] : [],
    ]);

    return $owner;
}

beforeEach(function () {
    config([
        'api.onr_taxas' => ['pesquisa_previa_bens' => 10.0, 'registradores_matricula' => 15.0, 'registradores_certidao' => 20.0],
        'api.onr_taxas_piloto' => ['pesquisa_previa_bens' => 5.0, 'registradores_matricula' => 10.0, 'registradores_certidao' => 15.0],
    ]);
});

it('conta em piloto vigente paga a taxa de API do piloto', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString());

    expect(PrecoOnr::condicao('registradores_matricula', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(10.0)
        ->and(PrecoOnr::condicao('pesquisa_previa_bens', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(5.0);
});

it('piloto que não foi vendido na taxa do piloto paga a tabela vigente', function () {
    // José (conta 86, 2026-10-15): piloto abre o acesso, mas a proposta dele foi em 10/15/20.
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString(), vendidoNaTaxaDoPiloto: false);

    expect(PrecoOnr::condicao('registradores_matricula', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(15.0)
        ->and(PrecoOnr::condicao('pesquisa_previa_bens', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(10.0);
});

it('piloto vencido volta para a tabela vigente', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->subDay()->toDateString());

    expect(PrecoOnr::condicao('registradores_matricula', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(15.0);
});

it('conta fora do piloto paga a tabela vigente', function () {
    $owner = donoEmPiloto(null);

    expect(PrecoOnr::condicao('registradores_certidao', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(20.0);
});

it('o piloto vale só no canal da API, nunca na tela', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString());

    expect(PrecoOnr::condicao('registradores_matricula', ['user_id' => $owner->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'));
});
