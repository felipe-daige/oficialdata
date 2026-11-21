<?php

use App\Support\CertidaoBadge;

it('retorna vazio para valor nulo ou string vazia', function () {
    expect(CertidaoBadge::classificar(null)['label'])->toBe('—');
    expect(CertidaoBadge::classificar('')['label'])->toBe('—');
    expect(CertidaoBadge::classificar([])['label'])->toBe('—');
});

it('classifica REGULAR/regular como Regular (verde)', function () {
    expect(CertidaoBadge::classificar('regular'))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
    expect(CertidaoBadge::classificar(['status' => 'REGULAR']))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
});

it('classifica certidão Negativa como Regular (verde) — corrige o bug str_contains negativa', function () {
    expect(CertidaoBadge::classificar(['status' => 'Negativa']))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
});

it('classifica Positiva com efeitos de negativa como Regular (verde)', function () {
    expect(CertidaoBadge::classificar(['status' => 'Positiva com efeitos de negativa']))
        ->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
});

it('usa status (não situacao) para a regularidade — shape real da CND Federal', function () {
    // CND Federal traz situacao="Válida" (validade do documento) + status=regularidade.
    // A classificação tem que vir do status, senão "Válida" cai em cinza/neutro.
    expect(CertidaoBadge::classificar([
        'situacao' => 'Válida',
        'status' => 'Positiva com efeitos de negativa',
        'conseguiu_emitir' => true,
    ], true))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);

    expect(CertidaoBadge::classificar([
        'situacao' => 'Válida',
        'status' => 'Negativa',
    ]))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
});

it('classifica Positiva pura (com débitos) como Irregular (vermelho)', function () {
    expect(CertidaoBadge::classificar(['status' => 'Positiva']))->toMatchArray(['label' => 'Irregular', 'hex' => '#dc2626']);
    expect(CertidaoBadge::classificar(['status' => 'Irregular']))->toMatchArray(['label' => 'Irregular', 'hex' => '#dc2626']);
});

it('classifica situação HABILITADO (sintegra) como Regular', function () {
    expect(CertidaoBadge::classificar(['situacao' => 'HABILITADO']))->toMatchArray(['label' => 'Regular', 'hex' => '#047857']);
});

it('classifica INDETERMINADO como Indeterminada (âmbar)', function () {
    expect(CertidaoBadge::classificar(['status' => 'INDETERMINADO']))
        ->toMatchArray(['label' => 'Indeterminada', 'hex' => '#b45309']);
});

it('classifica INDISPONIVEL e NAO_ENCONTRADA como neutros', function () {
    expect(CertidaoBadge::classificar(['status' => 'INDISPONIVEL'])['hex'])->toBe('#9ca3af');
    expect(CertidaoBadge::classificar(['status' => 'NAO_ENCONTRADA'])['hex'])->toBe('#6b7280');
});

it('com aplicarIndeterminado, conseguiu_emitir=false vira Indeterminada com motivo', function () {
    $r = CertidaoBadge::classificar(
        ['status' => 'Positiva', 'conseguiu_emitir' => false, 'mensagem' => 'Receita sem dados.'],
        true
    );
    expect($r['label'])->toBe('Indeterminada');
    expect($r['hex'])->toBe('#b45309');
    expect($r['indeterminado'])->toBeTrue();
    expect($r['motivo'])->toBe('Receita sem dados.');
});

it('com aplicarIndeterminado, Positiva EMITIDA (nº/data) segue Irregular', function () {
    expect(CertidaoBadge::classificar(
        ['status' => 'Positiva', 'conseguiu_emitir' => false, 'certidao_codigo' => '9999', 'emissao_data' => '01/07/2026'],
        true
    ))->toMatchArray(['label' => 'Irregular', 'hex' => '#dc2626']);
});

it('sem aplicarIndeterminado, Positiva continua Irregular', function () {
    expect(CertidaoBadge::classificar(['status' => 'Positiva', 'conseguiu_emitir' => false]))
        ->toMatchArray(['label' => 'Irregular', 'hex' => '#dc2626']);
});

it('Restrita ao contribuinte é atenção âmbar, nunca Regular nem Irregular', function () {
    // SEFAZ-MG (403) e SEFAZ-RS (página "disponível apenas para o sujeito") só entregam a certidão
    // que NÃO é negativa ao próprio contribuinte. O literal não pode conter "negativa": o
    // classificador textual pintaria de verde quem justamente não conseguiu certidão negativa.
    $badge = CertidaoBadge::classificar(['status' => CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE]);

    expect(CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE)->not->toContain('negativ')
        ->and($badge)->toMatchArray(['label' => 'Restrita ao contribuinte', 'hex' => CertidaoBadge::HEX_INDETERMINADO]);
});

it('NAO_CONSULTADA (status gravado pelo motor) vira Indisponível, nunca a chave crua', function () {
    expect(CertidaoBadge::classificar(['status' => 'NAO_CONSULTADA', 'status_consulta' => 'INDISPONIVEL']))
        ->toMatchArray(['label' => 'Indisponível', 'hex' => CertidaoBadge::HEX_NEUTRO]);
});
