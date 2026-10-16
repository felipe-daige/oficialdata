<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Api\TokenApiService;
use App\Support\AcessoApi;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Piloto comercial de API por CONTA (2026-10-08): dispensa só o gate de PLANO até a data.
 *
 * Existe porque o acordo personalizado não serve para isso: ele troca a tabela de preço inteira. Na
 * conta 79 (Gratuito), o acordo em modo "normal" mudou 313 preços — CND de R$ 4,90 para R$ 0,40 — e
 * foi revertido. O piloto não toca em plano nem em preço; a liberação manual continua exigida.
 */
function contaGratuitaLiberada(): array
{
    $owner = User::factory()->create(['empresa' => 'Parceiro piloto']);
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    $conta->forceFill(['api_liberada_em' => now()])->save();

    return [$conta, $owner];
}

it('conta Gratuita em piloto vigente usa a API sem trocar de plano', function () {
    [$conta, $owner] = contaGratuitaLiberada();
    config(['api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->addDays(30)->toDateString()]]);

    expect(AcessoApi::bloqueio($conta))->toBeNull();

    $emitido = app(TokenApiService::class)->emitir($conta, $owner, 'ERP', ['consultas:pesquisa-previa-bens']);
    expect($emitido['texto'])->toBeString()->not->toBe('');
});

// Desde 2026-10-16 o piloto não decide ACESSO (a porta é só a liberação manual); ele segue
// existindo para a taxa de piloto do ONR (`PrecoOnr::taxasDoPiloto`).
it('o último dia do piloto ainda vale; depois dele a conta liberada segue com acesso', function () {
    [$conta] = contaGratuitaLiberada();

    config(['api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->toDateString()]]);
    expect(AcessoApi::emPiloto($conta))->toBeTrue();

    config(['api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->subDay()->toDateString()]]);
    expect(AcessoApi::emPiloto($conta))->toBeFalse()
        ->and(AcessoApi::bloqueio($conta))->toBeNull();
});

it('conta liberada fora do piloto usa a API sem plano', function () {
    [$conta] = contaGratuitaLiberada();
    config(['api.piloto_contas' => [$conta->id + 1000 => now('America/Sao_Paulo')->addDays(30)->toDateString()]]);

    expect(AcessoApi::bloqueio($conta))->toBeNull();
});

it('o piloto não dispensa a liberação manual', function () {
    [$conta] = contaGratuitaLiberada();
    $conta->forceFill(['api_liberada_em' => null])->save();
    config(['api.piloto_contas' => [$conta->id => now('America/Sao_Paulo')->addDays(30)->toDateString()]]);

    expect(AcessoApi::bloqueio($conta))->toBe(AcessoApi::BLOQUEIO_LIBERACAO);
});
