<?php

use App\Support\CertidaoBadge;
use App\Support\Reports\SinteseFontesPdf;

it('separa apontamentos das pendências sem reclassificar certidão com efeitos de negativa', function () {
    $grupos = SinteseFontesPdf::de([
        ['titulo' => 'Federal', 'badge' => CertidaoBadge::classificar('Positiva com efeitos de negativa'), 'itens' => []],
        ['titulo' => 'CADIN', 'badge' => ['hex' => CertidaoBadge::HEX_IRREGULAR, 'label' => 'Consta inscrição'], 'itens' => [['label' => 'Valor total', 'valor' => 'R$ 6.011,53'], ['label' => 'Inscrição', 'valor' => '000123']]],
        ['titulo' => 'Municipal', 'badge' => ['hex' => CertidaoBadge::HEX_FALHOU, 'label' => 'Não respondeu'], 'itens' => []],
    ]);

    expect($grupos['apontamentos'])->toHaveCount(1)
        ->and($grupos['apontamentos'][0])->toContain('CADIN', 'R$ 6.011,53', '000123', 'resultado 2')
        ->and($grupos['pendencias'])->toHaveCount(1)
        ->and($grupos['pendencias'][0])->toContain('Municipal', 'Não respondeu')
        ->and($grupos['dados'])->toHaveCount(1)
        ->and($grupos['dados'][0])->toContain('Federal', 'Regular');
});

it('preserva zero informado e valores a receber como achado sem afirmar dívida', function () {
    $grupos = SinteseFontesPdf::de([
        ['titulo' => 'Banco Central', 'badge' => ['hex' => CertidaoBadge::HEX_IRREGULAR, 'label' => 'Valores a receber'], 'itens' => [['label' => 'Valor', 'valor' => 'R$ 0,00']]],
    ]);

    expect($grupos['apontamentos'][0])->toContain('Valores a receber', 'R$ 0,00')
        ->not->toContain('dívida', 'Irregular');
});

it('sintese mantém achados antes das pendências e não inventa data ausente', function () {
    $html = view('reports.partials._sintese', [
        'tituloSintese' => 'Resultado',
        'fonteSintese' => 'Fonte demonstrativa',
        'dataSintese' => null,
        'indicadoresSintese' => [['label' => 'Valor', 'valor' => 'R$ 0,00']],
        'apontamentosSintese' => ['Inscrição 000123 — R$ 6.011,53'],
        'pendenciasSintese' => ['Fonte municipal sem confirmação'],
        'detalhesSintese' => 'resultado 2',
    ])->render();

    expect($html)->toContain('R$ 0,00', 'Inscrição 000123', 'Fonte demonstrativa', 'não informada no registro', 'resultado 2')
        ->and(strpos($html, 'Apontamentos no recorte'))->toBeLessThan(strpos($html, 'Pendências de confirmação'));
});

it('separa ressalvas de compra e locação preservando os gatilhos e suas cores', function () {
    $gatilhos = [
        ['cor' => 'vermelho', 'texto' => 'Penhora em vigor (AV.3).'],
        ['cor' => 'amarelo', 'texto' => 'A base não estimou a renda do pretendente: peça comprovante de renda'],
        ['cor' => 'amarelo', 'texto' => 'Não conseguimos ler a matrícula com segurança; confira o PDF anexo.'],
    ];
    $grupos = SinteseFontesPdf::gatilhos($gatilhos);
    expect($grupos['apontamentos'])->toBe([$gatilhos[0]])
        ->and($grupos['pendencias'])->toBe([$gatilhos[1], $gatilhos[2]]);
});
