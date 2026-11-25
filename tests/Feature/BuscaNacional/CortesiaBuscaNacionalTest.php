<?php

use App\Models\Account;
use App\Models\ConsultaLote;
use App\Models\User;
use App\Support\Api\CortesiaBuscaNacional;
use App\Support\Api\PrecoBuscaNacional;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * Cortesia da busca nacional por CONTA, com teto de buscas (Felipe, 23/11/2026: piloto pela
 * plataforma, "o teto pra ele são 2 buscas"). Abre o portão só enquanto sobra cortesia, e a cotação
 * sai R$ 0 sem gastar a cota do plano. Acordo personalizado não serve aqui: por decisão, ele não muda
 * o preço da busca ({@see PrecoBuscaNacional}).
 */
function contaComCortesiaBusca(int $buscas): array
{
    User::factory()->create(); // ocupa o id 1, que tem a busca liberada por outro motivo
    $dono = User::factory()->create(['is_admin' => false]);
    $conta = Account::create(['owner_user_id' => $dono->id, 'nome' => 'Conta piloto']);
    config(['api.busca_nacional.cortesia' => $conta->id.':'.$buscas]);

    return [$dono, $conta];
}

function buscaNacionalDaConta(User $dono, string $status = 'concluido', bool $buscaNacional = true): ConsultaLote
{
    return ConsultaLote::create([
        'user_id' => $dono->id, 'status' => $status, 'total_participantes' => 1,
        'resultado_resumo' => $buscaNacional
            ? ['api_slug' => 'busca-processual-nacional', 'busca_nacional' => ['fontes' => ['trt1']]]
            : ['modo' => 'avulso'],
    ]);
}

it('lê a lista do env no formato conta:buscas', function () {
    config(['api.busca_nacional.cortesia' => '140:2, 99:5,lixo,7:0']);

    expect(CortesiaBuscaNacional::mapa())->toBe([140 => 2, 99 => 5]);
});

it('conta em cortesia vê a busca e a cotação sai R$ 0, sem gastar a cota do plano', function () {
    [$dono] = contaComCortesiaBusca(2);

    expect($dono->podeBuscaNacional())->toBeTrue();

    $cotacao = PrecoBuscaNacional::cotar($dono, ['trt1', 'trt2']);
    expect($cotacao['total'])->toBe(0.0)
        ->and($cotacao['coberta'])->toBeFalse()
        ->and($cotacao['motivo'])->toBe('cortesia')
        ->and($cotacao['precos'])->toBe(['trt1' => 0.0, 'trt2' => 0.0]);
});

it('esgotado o teto, a conta perde a busca e volta ao preço normal', function () {
    [$dono] = contaComCortesiaBusca(2);
    buscaNacionalDaConta($dono);
    buscaNacionalDaConta($dono);

    expect(CortesiaBuscaNacional::restantes($dono))->toBe(0)
        ->and($dono->podeBuscaNacional())->toBeFalse()
        ->and(PrecoBuscaNacional::cotar($dono, ['trt1'])['motivo'])->not->toBe('cortesia');
});

it('busca que deu erro inteiro e lote que não é busca nacional não gastam a cortesia', function () {
    [$dono] = contaComCortesiaBusca(1);
    buscaNacionalDaConta($dono, 'erro');
    buscaNacionalDaConta($dono, 'concluido', buscaNacional: false);

    expect(CortesiaBuscaNacional::restantes($dono))->toBe(1)
        ->and($dono->podeBuscaNacional())->toBeTrue();
});

it('conta fora da lista segue sem a busca', function () {
    contaComCortesiaBusca(2);
    $outro = User::factory()->create(['is_admin' => false]);
    Account::create(['owner_user_id' => $outro->id, 'nome' => 'Outra']);

    expect($outro->podeBuscaNacional())->toBeFalse()
        ->and(CortesiaBuscaNacional::restantes($outro))->toBe(0);
});
