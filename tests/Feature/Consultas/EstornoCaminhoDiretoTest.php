<?php

use App\Jobs\ProcessarConsultaJob;

/**
 * Regressão do estorno ZERO no caminho direto (lotes 754/755, 2026-09-24).
 *
 * O lote avulso guarda o preço pela chave VENDIDA (`jucesp_nire_socio`), mas o job troca a
 * instância pelo robô próprio (`CaminhoDiretoResolver::efetiva`) antes de rodar, e dali em diante
 * `$fonte->chave()` é a da direta (`jucesp_nire_socio_direta`). O `valorEstornavel` procurava o
 * preço por essa chave, não achava e devolvia R$ 0: cinco falhas da JUCESP, R$ 5,00 cobrados,
 * nada estornado — e a pendência encerrada dizendo que o valor tinha voltado ao saldo.
 */
function valorEstornavelDoJob(?array $precosVenda, string $chave, float $custoInterno = 0.0): float
{
    $job = new ProcessarConsultaJob(
        loteId: 1,
        alvoTipo: 'participante',
        alvoId: 1,
        userId: 1,
        tabId: 'tab-test',
        consultasIncluidas: [],
        alvo: [],
        etapas: [],
        precosVenda: $precosVenda,
    );

    $metodo = new ReflectionMethod($job, 'valorEstornavel');

    return $metodo->invoke($job, $chave, $custoInterno);
}

it('estorna o preço da chave vendida quando a fonte rodou pelo caminho direto', function () {
    expect(valorEstornavelDoJob(['jucesp_nire_socio' => 1.0], 'jucesp_nire_socio_direta'))->toBe(1.0);
    expect(valorEstornavelDoJob(['cnd_federal' => 0.4], 'cnd_federal_direta'))->toBe(0.4);
    expect(valorEstornavelDoJob(['cnd_estadual' => 0.4], 'cnd_estadual_direta_mg'))->toBe(0.4);
});

it('chave direta que também é vendida mantém o próprio preço', function () {
    // `tjsp_esaj_primeiro_grau` é a direta de `tjsp_primeiro_grau` E é vendida na vitrine atual.
    $precos = ['tjsp_primeiro_grau' => 0.2, 'tjsp_esaj_primeiro_grau' => 0.5];

    expect(valorEstornavelDoJob($precos, 'tjsp_esaj_primeiro_grau'))->toBe(0.5);
});

it('chave sem preço e sem par vendido continua estornando zero', function () {
    expect(valorEstornavelDoJob(['cndt' => 1.0], 'jucesp_nire_socio_direta'))->toBe(0.0);
    expect(valorEstornavelDoJob(['cndt' => 1.0], 'fonte_inexistente'))->toBe(0.0);
});

it('lote de plano segue estornando o custo interno', function () {
    expect(valorEstornavelDoJob(null, 'jucesp_nire_socio_direta', 0.28))->toBe(0.28);
});
