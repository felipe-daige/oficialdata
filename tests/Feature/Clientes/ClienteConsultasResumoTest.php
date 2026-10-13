<?php

use App\Models\Certidao;
use App\Models\ConsultaResultado;
use App\Services\Cadastros\ConsultaResumo;

function resultadoResumoCliente(int $id, string $data, array $dados): ConsultaResultado
{
    $resultado = new ConsultaResultado(['consultado_em' => $data, 'resultado_dados' => $dados, 'consulta_lote_id' => $id]);
    $resultado->id = $id;

    return $resultado;
}

it('preserva fontes antigas ausentes da consulta nova e substitui o retorno da mesma fonte', function () {
    $antigo = resultadoResumoCliente(1, '2026-09-01', ['cnd_federal' => ['status' => 'POSITIVA'], 'cndt' => ['status' => 'NEGATIVA']]);
    $novo = resultadoResumoCliente(2, '2026-09-24', ['cnd_federal' => ['status' => 'NEGATIVA']]);
    $resumo = app(ConsultaResumo::class)->resumir(collect([$antigo, $novo]), collect());
    $fontes = collect($resumo['fontes'])->keyBy('chave');
    expect($fontes)->toHaveCount(2)
        ->and($fontes['cnd_federal']['label'])->toBe('Regular')
        ->and($fontes['cnd_federal']['lote_id'])->toBe(2)
        ->and($fontes['cndt']['lote_id'])->toBe(1)
        ->and($resumo['contagens']['atencao'])->toBe(0);
});

it('nao esconde falha nova atras de certidao regular antiga', function () {
    $antigo = resultadoResumoCliente(1, '2026-09-01', ['cndt' => ['status' => 'NEGATIVA']]);
    $novo = resultadoResumoCliente(2, '2026-09-24', ['_fontes_erro' => ['cndt' => ['tipo' => 'fatal', 'mensagem' => 'Origem indisponível']]]);
    $resumo = app(ConsultaResumo::class)->resumir(collect([$antigo, $novo]), collect());
    expect($resumo['fontes'])->toHaveCount(1)
        ->and($resumo['fontes'][0]['lote_id'])->toBe(2)
        ->and($resumo['fontes'][0]['label'])->not->toBe('Regular');
});

it('distingue documento vencido de irregularidade e aceita validade ate hoje', function () {
    $this->travelTo(now()->setDate(2026, 9, 24)->setTime(12, 0));
    $resultado = resultadoResumoCliente(1, '2026-09-01', ['cnd_federal' => ['status' => 'NEGATIVA'], 'cndt' => ['status' => 'NEGATIVA']]);
    $certidoes = collect([
        new Certidao(['tipo' => 'cnd_federal', 'valida_ate' => '2026-09-23']),
        new Certidao(['tipo' => 'cndt', 'valida_ate' => '2026-09-24']),
    ]);
    $resumo = app(ConsultaResumo::class)->resumir(collect([$resultado]), $certidoes);
    expect($resumo['contagens']['vencidas'])->toBe(1)
        ->and($resumo['contagens']['atencao'])->toBe(0);
});

it('nao inventa avaliacao nem validade para fontes ausentes', function () {
    $resumo = app(ConsultaResumo::class)->resumir(collect(), collect());
    expect($resumo['fontes'])->toBe([])->and(array_sum($resumo['contagens']))->toBe(0);
});

it('inclui certidao arquivada mesmo sem resultado e sinaliza vencimento', function () {
    $this->travelTo(now()->setDate(2026, 9, 24)->setTime(12, 0));
    $registro = new Certidao(['tipo' => 'cndt', 'status' => 'Negativa', 'valida_ate' => '2026-09-23']);
    $resumo = app(ConsultaResumo::class)->resumir(collect(), collect([$registro]));
    expect($resumo['fontes'])->toHaveCount(1)
        ->and($resumo['fontes'][0]['label'])->toBe('Regular')
        ->and($resumo['contagens']['vencidas'])->toBe(1);
});
