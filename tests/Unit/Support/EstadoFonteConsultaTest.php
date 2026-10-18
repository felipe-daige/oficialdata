<?php

use App\Support\EstadoFonteConsulta;

it('classifica estado visual sem confundir irregularidade com falha', function ($label, $status, $esperado) {
    expect(EstadoFonteConsulta::classificar(['badge' => ['label' => $label], 'status_consulta' => $status]))->toBe($esperado);
})->with([
    ['Irregular', 'SUCESSO', 'irregular'], ['Positiva', 'SUCESSO', 'irregular'],
    ['Negativa', 'SUCESSO', 'regular'], ['Positiva com efeitos de negativa', 'SUCESSO', 'regular'],
    ['Regular', 'SUCESSO', 'regular'], ['Indeterminada', 'SUCESSO', 'atencao'],
    ['Regular', 'ERRO', 'atencao'], ['Fonte indisponível', 'INDISPONIVEL', 'atencao'],
    ['Não encontrado', 'NAO_ENCONTRADO', 'nao_encontrado'], ['12 processos encontrados', 'SUCESSO', 'informativo'],
    ['Correta', 'SUCESSO', 'regular'], ['Regular', 'NAO_ENCONTRADO', 'nao_encontrado'],
    ['Órgão fora do ar', 'SUCESSO', 'atencao'], ['NAO_ENCONTRADO', 'SUCESSO', 'nao_encontrado'],
]);

it('corrige o texto legado quando a fonte não entregou o resultado anunciado', function ($status, $label) {
    $resultado = EstadoFonteConsulta::resultado(['status_consulta' => $status, 'badge' => ['label' => 'Regular']]);
    expect($resultado['label'])->toBe($label);
})->with([
    ['ERRO', 'Consulta não concluída'], ['INDETERMINADO', 'Indeterminada'],
    ['INDISPONIVEL', 'Fonte indisponível'], ['NAO_ENCONTRADO', 'Não encontrado'],
]);

it('só anuncia documento disponível quando há arquivo acessível', function () {
    $bloco = ['status_consulta' => 'SUCESSO', 'badge' => ['label' => 'Documento disponível']];
    expect(EstadoFonteConsulta::resultado($bloco)['label'])->toBe('Consulta concluída')
        ->and(EstadoFonteConsulta::classificar($bloco + ['comprovante_url' => '/documento']))->toBe('documento')
        ->and(EstadoFonteConsulta::resultado($bloco + ['comprovante_url' => '/documento', 'comprovante_pendente' => true])['label'])->toBe('Consulta concluída');
});
