<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\ResultadoDetalhePresenter;

/**
 * 🔴 CEAT positiva mostra QUAIS processos.
 *
 * O card de certidão exibia só "Irregular" + a frase da certidão — `processos_cnpj` e
 * `processos_por_vara` eram gravados e nunca apareciam, em TRT nenhum. No lote 763 (2026-09-24) o
 * cliente via duas empresas "Irregular" sem saber de quais ações; a certidão listava duas, na
 * Vara de Jundiaí.
 */
function listasCeat(array $bloco): array
{
    $r = new ConsultaResultado;
    $r->status = ConsultaResultado::STATUS_SUCESSO;
    $r->resultado_dados = ['ceat_trt' => $bloco, 'consultas_realizadas' => ['ceat_trt']];

    return collect((new ResultadoDetalhePresenter)->blocos($r))
        ->flatMap(fn ($b) => (array) ($b['listas'] ?? []))
        ->all();
}

it('lista os processos lidos da certidão', function () {
    $listas = listasCeat([
        'status' => 'Positiva',
        'processos_cnpj' => ['0010481-57.2024.5.15.0060', '0011079-11.2024.5.15.0060'],
        'total_processos' => 2,
    ]);

    expect(json_encode($listas))->toContain('0010481-57.2024.5.15.0060')->toContain('0011079-11.2024.5.15.0060');
});

it('agrupa por vara quando a origem manda a vara', function () {
    $listas = listasCeat([
        'status' => 'Positiva',
        'processos_cnpj' => ['0000001-11.2024.5.23.0001'],
        'processos_por_vara' => [['vara' => '1ª Vara do Trabalho de Cuiabá', 'processos' => ['0000001-11.2024.5.23.0001']]],
    ]);

    expect(json_encode($listas, JSON_UNESCAPED_UNICODE))->toContain('1ª Vara do Trabalho de Cuiabá')->toContain('0000001-11.2024.5.23.0001');
});

it('negativa não ganha lista', function () {
    expect(listasCeat(['status' => 'Negativa', 'processos_cnpj' => []]))->toBe([]);
});
