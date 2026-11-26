<?php

use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * O piloto da API É o plano Integrador por prazo (Felipe, 2026-11-10). A tabela própria do piloto
 * (`api.onr_taxas_piloto`, 5/10/15, com a lista de contas que a tinham comprado) foi APAGADA: era um
 * terceiro preço de cartório que o sistema não oferece em lugar nenhum, então quem testava via um
 * número que não existiria depois. Agora o teste prova a condição real de quem assina — e, como é a
 * taxa do PLANO, vale nos dois canais, não só na API. Vencido o prazo, a conta volta sozinha para a
 * tabela do canal, sem que ninguém mexa em config.
 */
function donoEmPiloto(?string $ate): User
{
    $owner = User::factory()->create();
    $conta = app(AccountService::class)->ensureForOwner($owner)->account;
    config(['api.piloto_contas' => $ate === null ? [] : [$conta->id => $ate]]);

    return $owner;
}

beforeEach(function () {
    config([
        'api.onr_taxas' => ['pesquisa_previa_bens' => 10.0, 'registradores_matricula' => 15.0, 'registradores_certidao' => 20.0],
        'planos.integradores.integrador.taxas' => [
            'pesquisa_previa_bens' => 2.90, 'registradores_matricula' => 3.90, 'registradores_certidao' => 4.90,
        ],
    ]);
});

it('conta em piloto vigente paga a taxa do plano Integrador', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString());

    expect(PrecoOnr::condicao('registradores_matricula', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(3.90)
        ->and(PrecoOnr::condicao('pesquisa_previa_bens', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])->toBe(2.90);
});

it('a taxa do piloto absorve a execução, como a do plano', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString());

    $condicao = PrecoOnr::condicao('registradores_certidao', ['canal' => 'api', 'user_id' => $owner->id], $explicacao);

    expect($condicao['execucao_absorvida'])->toBeTrue()
        ->and($condicao['operacional'])->toBe(0.0)
        ->and($explicacao['motivo'])->toBe('taxa_integrador');
});

it('o piloto vale também na tela, porque é a taxa de um plano', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->addDays(5)->toDateString());

    expect(PrecoOnr::condicao('registradores_matricula', ['user_id' => $owner->id])['taxa'])->toBe(3.90);
});

it('piloto vencido volta para a tabela vigente', function () {
    $owner = donoEmPiloto(now('America/Sao_Paulo')->subDay()->toDateString());

    // Vencido, volta ao Gratuito, que paga pela API o mesmo da tela (Felipe, 25/11/2026).
    expect(PrecoOnr::condicao('registradores_matricula', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'))
        ->and(PrecoOnr::condicao('registradores_matricula', ['user_id' => $owner->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'));
});

it('conta fora do piloto paga a tabela vigente', function () {
    $owner = donoEmPiloto(null);

    expect(PrecoOnr::condicao('registradores_certidao', ['canal' => 'api', 'user_id' => $owner->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_certidao'));
});
