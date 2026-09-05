<?php

use App\Services\Consultas\PortalTransparencia\PortalTransparenciaTradutor;

function fxCgu(string $nome): array
{
    return json_decode(
        file_get_contents(base_path("tests/Fixtures/Consultas/portal-transparencia/{$nome}.json")),
        true,
    );
}

it('CEIS: cada item vira um registro achatado, com data_count e nome do bloco', function () {
    $itens = fxCgu('ceis-positivo'); // 15 itens, alvo 26427482000154
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/ceis', $itens, '26427482000154',
    );

    expect($env['data_count'])->toBe(15);
    expect($env['data'])->toHaveCount(15);
    expect($env['_relacao_completa'])->toBeTrue();
    expect($env['nome'])->toBe($itens[0]['pessoa']['razaoSocialReceita']); // "AGIL LTDA"

    $r0 = $env['data'][0];
    expect($r0['cadastro_receita'])->toBe($itens[0]['pessoa']['razaoSocialReceita']);
    expect($r0['nome_informado'])->toBe($itens[0]['sancionado']['nome']);
    expect($r0['sancao']['tipo'])->toBe($itens[0]['tipoSancao']['descricaoPortal']);
    expect($r0['sancao']['inicio_data'])->toBe('2025-10-08'); // de 08/10/2025
    expect($r0['orgao_sancionador']['nome'])->toBe($itens[0]['orgaoSancionador']['nome']);
    // siglaUf "" no fixture → omitido
    expect($r0['orgao_sancionador'])->not->toHaveKey('uf');
    // dataTransitadoJulgado "Sem informação" → omitido
    expect($r0['sancao'])->not->toHaveKey('transito_julgado_data');
});

it('CNEP: traz valor_multa do topo do item', function () {
    $itens = fxCgu('cnep-positivo'); // 10 itens
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/cnep', $itens, '10435582000192',
    );

    expect($env['data_count'])->toBe(10);
    expect($env['data'][0]['sancao'])->toHaveKey('valor_multa'); // "0,00"
    // dataFimSancao "Sem informação" no item 0 → omitido
    expect($env['data'][0]['sancao'])->not->toHaveKey('fim_data');
});

it('CEPIM: registro chato com motivo/orgao_superior/convenio', function () {
    $itens = fxCgu('cepim-positivo'); // 2 itens
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/cepim', $itens, '01002877000184',
    );

    expect($env['data_count'])->toBe(2);
    $r0 = $env['data'][0];
    expect($r0)->toHaveKeys(['nome_informado', 'motivo', 'orgao_superior', 'convenio', 'convenio_objeto']);
    expect($env['nome'])->toBe($itens[0]['pessoaJuridica']['razaoSocialReceita']);
});

it('leniência: 1 acordo = 1 registro, filtrando por sancoes[].cnpj do alvo', function () {
    $itens = fxCgu('leniencia-positivo'); // 3 acordos, alvo 05144757000172
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/leniencia', $itens, '05144757000172',
    );

    // só entram acordos cujo sancoes[] contém o alvo (verificar no fixture quantos batem)
    expect($env['data_count'])->toBe(count(array_filter(
        $itens,
        fn ($a) => in_array('05144757000172', array_map(
            fn ($s) => preg_replace('/\D/', '', $s['cnpj'] ?? ''),
            $a['sancoes'] ?? [],
        ), true),
    )));
    $r0 = $env['data'][0];
    expect($r0)->toHaveKeys(['orgao_responsavel', 'situacao', 'data_inicio', 'data_termino', 'empresas']);
    expect($r0['data_inicio'])->toBe('2022-11-09');
    expect($r0['empresas'])->toContain('NOVONOR');
});

it('lista vazia → envelope com data_count 0 e data []', function () {
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/ceis', fxCgu('ceis-vazio'), '99999999999999',
    );
    expect($env['data'])->toBe([]);
    expect($env['data_count'])->toBe(0);
    expect($env['nome'])->toBeNull();
});

it('marca _relacao_completa=false quando o provider avisa que truncou', function () {
    $env = (new PortalTransparenciaTradutor)->paraEnvelope(
        'portal-transparencia/ceis', fxCgu('ceis-positivo'), '26427482000154', truncado: true,
    );
    expect($env['_relacao_completa'])->toBeFalse();
});
