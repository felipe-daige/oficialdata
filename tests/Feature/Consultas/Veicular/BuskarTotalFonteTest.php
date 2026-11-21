<?php

use App\Services\Consultas\Fontes\Veicular\BuskarTotalFonte;

function fixtureBuskarTotal(): array
{
    return json_decode(file_get_contents(base_path('tests/Fixtures/AppConsultaAi/buskar-total.json')), true);
}

it('normaliza_dossie_do_bloco_organizado', function () {
    $fonte = new BuskarTotalFonte;
    $out = $fonte->normalizar(fixtureBuskarTotal());
    $b = $out['veicular_buskar_total'];

    expect($out['consultas_realizadas'])->toBe(['veicular_buskar_total'])
        ->and($b['status_consulta'])->toBe('SUCESSO')
        ->and($b['resultado']['selo'])->toBe('atencao')
        ->and($b['resultado']['motivos'][0]['descricao'])->toContain('713,49')
        ->and($b['veiculo']['marca_modelo'])->toBe('Fiat/Argo 1.0')
        ->and($b['veiculo']['ano'])->toBe('2021')
        ->and($b['veiculo']['chassi'])->toBe('1BD234A5NMYL67890')
        ->and($b['veiculo']['renavam'])->toBe('123456789')
        ->and($b['debitos']['situacao'])->toBe('com_registro')
        ->and($b['debitos']['total_centavos'])->toBe(71349)
        ->and($b['restricoes']['restricao_geral'])->toBeTrue()
        ->and($b['proprietario']['situacao'])->toBe('nao_incluido')
        ->and($b['leilao']['situacao'])->toBe('nao_incluido')
        ->and($b['leilao']['nota_danos'])->toBeNull()
        ->and($b['sinistro']['consta'])->toBeNull()
        ->and($b['indicadores_acesos'])->toContain('Maria Aparecida da Silva');
    expect($fonte->slug())->toBe('veicular/buskar-total')
        ->and($fonte->custoCreditos())->toBe(25.0);
});

it('secao_ausente_vira_null_nao_false', function () {
    $raw = fixtureBuskarTotal();
    unset($raw['data']['organizado']['sinistro'], $raw['data']['organizado']['indicadores_acesos']);
    $b = (new BuskarTotalFonte)->normalizar($raw)['veicular_buskar_total'];

    expect($b['sinistro'])->toBeNull()->and($b['indicadores_acesos'])->toBeNull();
});

it('sem_organizado_vira_indeterminado', function () {
    $b = (new BuskarTotalFonte)->normalizar(['data' => ['Id' => 'x']])['veicular_buskar_total'];
    expect($b['status_consulta'])->toBe('INDETERMINADO');
});
