<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Consultas\VolumeMensal;
use App\Support\Consultas\EixoFranquia;
use App\Support\Consultas\MargemOnrResolver;
use App\Support\Consultas\PrecoOnr;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Taxa de cartório pela faixa de volume do mês (Felipe, 07/12/2026). Padrão 1 a 10, Volume 11 a 50,
 * Atacado 51 em diante; tela e API. Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
uses(RefreshDatabase::class);

function gratuitoComConta(): User
{
    $user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);

    return $user->fresh();
}

function taxaNaPosicao(User $user, string $fonte, int $posicao, ?string $canal, ?array &$explicacao = null): float
{
    $alvo = ['user_id' => $user->id, '_posicao_volume' => [$fonte => $posicao]] + ($canal !== null ? ['canal' => $canal] : []);

    return PrecoOnr::condicao($fonte, $alvo, $explicacao)['taxa'];
}

it('Gratuito paga a taxa da faixa pela posição', function (?string $canal) {
    $user = gratuitoComConta();
    $esperado = [
        'registradores_matricula' => [10 => 29.90, 11 => 14.90, 50 => 14.90, 51 => 4.90],
        'registradores_certidao' => [10 => 39.90, 11 => 19.90, 50 => 19.90, 51 => 7.90],
        'registradores_cadeia_dominial' => [10 => 59.90, 11 => 29.90, 50 => 29.90, 51 => 11.90],
        'pesquisa_previa_bens' => [1 => 29.90, 51 => 4.90],
    ];

    foreach ($esperado as $fonte => $porPosicao) {
        foreach ($porPosicao as $posicao => $taxa) {
            expect(taxaNaPosicao($user, $fonte, $posicao, $canal, $explicacao))->toBe($taxa, "{$fonte} na posição {$posicao}")
                ->and($explicacao['motivo'])->toBe('faixa_volume')
                ->and($explicacao['volume']['posicao'])->toBe($posicao);
        }
    }
})->with([MargemOnrResolver::CANAL_API]);

// Cota diária (08/12/2026): na TELA a faixa de volume não vale; o Gratuito paga a Padrão em qualquer posição.
it('na tela o Gratuito paga a taxa Padrão em qualquer posição', function () {
    $user = gratuitoComConta();

    expect(taxaNaPosicao($user, 'registradores_matricula', 51, null))->toBe(29.90)
        ->and(taxaNaPosicao($user, 'registradores_certidao', 60, null))->toBe(39.90);
});

it('sem posição no alvo, conta o mês da conta', function () {
    $user = gratuitoComConta();
    $volume = app(VolumeMensal::class);
    foreach (range(1, 10) as $i) {
        $volume->registrar($user, EixoFranquia::VOLUME_CARTORIO, 'registradores_matricula', "cliente:{$i}", null);
    }

    $condicao = PrecoOnr::condicao('registradores_matricula', ['user_id' => $user->id, 'canal' => MargemOnrResolver::CANAL_API], $explicacao);

    expect($condicao['taxa'])->toBe(14.90)
        ->and($explicacao['volume'])->toBe(['contador' => 'cartorio', 'posicao' => 11, 'faixa' => 'volume']);
});

it('sem usuário, vale a faixa Padrão', function () {
    expect(PrecoOnr::condicao('registradores_certidao', [])['taxa'])->toBe(39.90);
});

it('degrau da escada paga a menor entre o degrau e a faixa', function () {
    (new SubscriptionPlanSeeder)->run();
    $user = usuarioNoPlano('essencial');
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $user = $user->fresh();

    expect(taxaNaPosicao($user, 'pesquisa_previa_bens', 5, MargemOnrResolver::CANAL_API))->toBe(6.0)
        ->and(taxaNaPosicao($user, 'pesquisa_previa_bens', 60, MargemOnrResolver::CANAL_API))->toBe(4.90)
        ->and(taxaNaPosicao($user, 'registradores_certidao', 60, MargemOnrResolver::CANAL_API))->toBe(7.90)
        // Na tela vale só o degrau (08/12/2026).
        ->and(taxaNaPosicao($user, 'registradores_certidao', 60, null))->toBe(10.0);
});

it('conta com taxa combinada ignora a faixa', function () {
    $user = gratuitoComConta();
    $conta = Account::where('owner_user_id', $user->id)->first();
    config()->set('planos.onr.taxas_por_conta', [$conta->id => ['pesquisa_previa_bens' => 2.90]]);

    expect(taxaNaPosicao($user, 'pesquisa_previa_bens', 60, MargemOnrResolver::CANAL_API, $explicacao))->toBe(2.90)
        ->and($explicacao['motivo'])->toBe('preco_negociado');
});

it('assinatura Integrador existente não muda', function () {
    (new SubscriptionPlanSeeder)->run();
    $user = assinarPlanoTeste(gratuitoComConta(), 'integrador');

    expect(taxaNaPosicao($user, 'pesquisa_previa_bens', 60, MargemOnrResolver::CANAL_API, $explicacao))->toBe(2.90)
        ->and($explicacao['motivo'])->toBe('taxa_integrador');
});

it('condição congelada vale na tela também', function () {
    $user = gratuitoComConta();
    $congelada = ['taxa' => 14.90, 'cobertura_pct' => 0.0, 'operacional' => 0.0];

    $condicao = PrecoOnr::condicao('registradores_matricula', [
        'user_id' => $user->id,
        '_posicao_volume' => ['registradores_matricula' => 60],
        '_preco_onr' => ['registradores_matricula' => $congelada],
    ]);

    expect($condicao['taxa'])->toBe(14.90);
});
