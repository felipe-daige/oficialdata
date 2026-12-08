<?php

use App\Models\Account;
use App\Models\User;
use App\Services\Consultas\VolumeMensal;
use App\Support\Api\FaixaPrecoApi;
use App\Support\Consultas\EixoFranquia;

/**
 * Preço por chamada das demais APIs pela faixa de volume do mês (Felipe, 07/12/2026): Padrão 1 a 500,
 * Volume 501 a 2.000, Atacado 2.001 em diante. Consultas de R$ 0,33 (caminho nosso) e de R$ 0,66
 * (revenda). Spec: docs/superpowers/specs/2026-12-07-faixas-volume-cartorio-design.md.
 */
uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);

function naPosicaoApi(string $chave, int $posicao, array $alvo = [], ?int $userId = null): float
{
    return FaixaPrecoApi::de($chave, $userId, $alvo + ['_posicao_volume' => [$chave => $posicao]]);
}

it('consultas de R$ 0,33 descem pela faixa', function () {
    expect(naPosicaoApi('certidao_tjmg_civel', 500))->toBe(0.33)
        ->and(naPosicaoApi('certidao_tjmg_civel', 501))->toBe(0.25)
        ->and(naPosicaoApi('certidao_tjmg_civel', 2000))->toBe(0.25)
        ->and(naPosicaoApi('certidao_tjmg_civel', 2001))->toBe(0.19);
});

it('consultas de R$ 0,66 descem pela faixa sem passar de 0,39', function () {
    expect(naPosicaoApi('cafir_imovel', 500))->toBe(0.66)
        ->and(naPosicaoApi('cafir_imovel', 501))->toBe(0.52)
        ->and(naPosicaoApi('cafir_imovel', 2000))->toBe(0.52)
        ->and(naPosicaoApi('cafir_imovel', 2001))->toBe(0.39);
});

it('CND estadual segue o caminho da UF dentro da faixa', function () {
    expect(naPosicaoApi('cnd_estadual', 600, ['uf' => 'MG']))->toBe(0.25)
        ->and(naPosicaoApi('cnd_estadual', 600, ['uf' => 'AC']))->toBe(0.52);
});

it('sem posição no alvo, conta o mês da conta', function () {
    $user = User::factory()->create();
    Account::firstOrCreate(['owner_user_id' => $user->id], ['nome' => 'Conta '.$user->id]);
    $volume = app(VolumeMensal::class);
    foreach (range(1, 3) as $i) {
        $volume->registrar($user->fresh(), EixoFranquia::VOLUME_API, 'certidao_tjmg_civel', "cliente:{$i}", null);
    }
    config(['api.faixas_volume.divisas' => ['padrao' => 2, 'volume' => 3]]);

    expect(FaixaPrecoApi::de('certidao_tjmg_civel', $user->id))->toBe(0.19);
});

it('preço próprio da fonte fica fora da faixa', function () {
    config(['api.precos_por_fonte' => ['protestos' => 4.49]]);

    expect(FaixaPrecoApi::precoDe('protestos', alvo: ['_posicao_volume' => ['protestos' => 3000]]))->toBe(4.49)
        ->and(FaixaPrecoApi::contaNoVolume('protestos'))->toBeFalse()
        ->and(FaixaPrecoApi::contaNoVolume('registradores_matricula'))->toBeFalse()
        ->and(FaixaPrecoApi::contaNoVolume('certidao_tjmg_civel'))->toBeTrue();
});

it('assinante Integrador existente paga a menor', function () {
    $assinante = usuarioNoPlano('integrador')->id;

    expect(naPosicaoApi('certidao_tjmg_civel', 1, [], $assinante))->toBe(0.19)
        ->and(naPosicaoApi('cafir_imovel', 1, [], $assinante))->toBe(0.39);
});

it('a escada da vitrine sai da config', function () {
    expect(FaixaPrecoApi::escada('certidao_tjmg_civel'))->toBe(['padrao' => 0.33, 'volume' => 0.25, 'atacado' => 0.19])
        ->and(FaixaPrecoApi::escada('cafir_imovel'))->toBe(['padrao' => 0.66, 'volume' => 0.52, 'atacado' => 0.39]);
});

it('a trava de custo olha a faixa mais barata', function () {
    // `cafir_imovel` sai pela revenda (custo R$ 0,26): o Atacado de R$ 0,39 cobre.
    expect(FaixaPrecoApi::precoCobreCusto('cafir_imovel'))->toBeTrue();

    config(['api.faixas_volume.base_066.atacado' => 0.20]);
    expect(FaixaPrecoApi::precoCobreCusto('cafir_imovel'))->toBeFalse();
});
