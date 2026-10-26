<?php

use App\Services\Investigacao\ResumoDoCaso;

it('conta entidades únicas em pastas abertas e fechadas sem somar hubs ou a pessoa raiz', function () {
    $empresa = ['id' => 'pj_123', 'estado' => 'consultavel', 'documento' => '123', 'tipo_pessoa' => 'PJ'];
    $bem = ['id' => 'bem_1', 'estado' => 'bem'];
    $pessoa = ['id' => 'info_1', 'estado' => 'informacao', 'tipo_informacao' => 'pessoa_relacionada'];
    $base = [
        ['id' => 'pf_001', 'estado' => 'raiz', 'documento' => '001', 'tipo_pessoa' => 'PF'],
        ['id' => 'grupo_1', 'estado' => 'grupo', 'grupo' => ['itens' => [$empresa, $bem, $pessoa]]],
        ['id' => 'hub', 'estado' => 'consulta', 'consulta' => ['hub' => true, 'total' => 999]],
        ['id' => 'telefone', 'estado' => 'informacao', 'tipo_informacao' => 'telefone'],
    ];
    $contador = new ResumoDoCaso;
    $esperado = ['empresas' => 1, 'bens' => 1, 'pessoas' => 1, 'documentos' => ['123', '001']];
    expect($contador->contar($base))->toBe($esperado)
        ->and($contador->contar([...$base, $empresa, $bem, $pessoa]))->toBe($esperado);
    // Nome/máscara/semente ainda sem documento também é a raiz, não uma pessoa ligada a ela.
    expect($contador->contar([
        ['id' => 'nome_alvo', 'estado' => 'incompleto', 'tipo_pessoa' => 'PF', 'raiz_provisoria' => true],
    ]))->toBe(['empresas' => 0, 'bens' => 0, 'pessoas' => 0, 'documentos' => []]);
});

it('não conta a empresa raiz entre as empresas ligadas ao caso', function () {
    $contagem = (new ResumoDoCaso)->contar([
        ['id' => 'pj_00000000000191', 'estado' => 'raiz', 'documento' => '00000000000191', 'tipo_pessoa' => 'PJ'],
        ['id' => 'pj_123', 'estado' => 'consultavel', 'documento' => '123', 'tipo_pessoa' => 'PJ'],
    ]);

    expect($contagem['empresas'])->toBe(1)
        // O documento da raiz continua contando para "consultas feitas".
        ->and($contagem['documentos'])->toContain('00000000000191');
});
