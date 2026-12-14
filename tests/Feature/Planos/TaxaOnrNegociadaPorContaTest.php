<?php

use App\Models\Account;
use App\Models\User;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Illuminate\Foundation\Testing\RefreshDatabase;

// Cria usuário: sem transação, as linhas ficavam no banco para os testes seguintes da suíte.
uses(RefreshDatabase::class);

/**
 * Taxa de cartório combinada por CONTA (Felipe, 2026-10-29): a conta paga os números do acordo na
 * tela E na API, com a execução absorvida, como acontece dentro da cota.
 *
 * Existe porque os dois caminhos vizinhos não servem: o acordo personalizado troca a tabela de
 * preço INTEIRA (na conta 79 mudou 313 preços e foi revertido) e o piloto da API tem uma taxa só,
 * igual para todo mundo que entra nele.
 */
function contaComTaxaOnrCombinada(array $taxas): User
{
    $user = User::factory()->create();
    $conta = Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    config()->set('planos.onr.taxas_por_conta', [$conta->id => $taxas]);

    return $user;
}

it('cobra a taxa combinada com a conta na tela e na API', function (?string $canal) {
    $user = contaComTaxaOnrCombinada([
        'pesquisa_previa_bens' => 2.0, 'registradores_matricula' => 2.0, 'registradores_certidao' => 3.0,
    ]);

    foreach (['pesquisa_previa_bens' => 2.0, 'registradores_matricula' => 2.0, 'registradores_certidao' => 3.0] as $fonte => $esperado) {
        $alvo = ['user_id' => $user->id] + ($canal !== null ? ['canal' => $canal] : []);
        $condicao = PrecoOnr::condicao($fonte, $alvo, $explicacao);

        expect($condicao['taxa'])->toBe($esperado)
            ->and($condicao['operacional'])->toBe(0.0)
            ->and($explicacao['motivo'])->toBe('preco_negociado');
    }
})->with([null, MargemOnrResolver::CANAL_API]);

it('a execução fica por nossa conta: o total é emolumento + a taxa combinada', function () {
    $user = contaComTaxaOnrCombinada(['registradores_matricula' => 2.0]);
    $alvo = ['user_id' => $user->id, 'canal' => MargemOnrResolver::CANAL_API];

    $detalhe = PrecoOnr::detalhar('registradores_matricula', 23.36, 0.48, $alvo);

    expect($detalhe['total'])->toBe(25.36)
        ->and($detalhe['custo_api'])->toBe(0.0)
        ->and($detalhe['taxa_servico'])->toBe(2.0);
});

it('fonte fora do acordo e conta sem acordo seguem o preço normal', function () {
    $user = contaComTaxaOnrCombinada(['registradores_matricula' => 2.0]);

    // Tela do Gratuito: a taxa de tabela (`planos.onr.taxas`).
    expect(PrecoOnr::condicao('pesquisa_previa_bens', ['user_id' => $user->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.pesquisa_previa_bens'))
        // API fora do acordo: o Gratuito paga o mesmo da tela (Felipe, 25/11/2026).
        ->and(PrecoOnr::condicao('pesquisa_previa_bens', ['user_id' => $user->id, 'canal' => MargemOnrResolver::CANAL_API])['taxa'])
        ->toBe((float) config('planos.onr.taxas.pesquisa_previa_bens'));

    $outro = User::factory()->create();
    expect(PrecoOnr::condicao('registradores_matricula', ['user_id' => $outro->id])['taxa'])
        ->toBe((float) config('planos.onr.taxas.registradores_matricula'));
});

it('taxa zerada no acordo ainda paga o piso da API, e nada na tela', function () {
    $user = contaComTaxaOnrCombinada(['registradores_certidao' => 0.0]);
    config()->set('api.piso_taxa_cartorio', 0.30);

    $naApi = PrecoOnr::condicao('registradores_certidao', ['user_id' => $user->id, 'canal' => MargemOnrResolver::CANAL_API], $explicacao);

    expect($naApi['taxa'])->toBe(0.30)
        ->and($explicacao['piso_minimo_aplicado'])->toBeTrue()
        ->and(PrecoOnr::condicao('registradores_certidao', ['user_id' => $user->id])['taxa'])->toBe(0.0);
});
