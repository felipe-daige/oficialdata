<?php

use App\Services\Consultas\Dto\ImprobidadeClasse;
use App\Services\Consultas\Dto\ImprobidadeResultadoV1;

it('mapeia rótulo textual da InfoSimples para o enum', function () {
    expect(ImprobidadeClasse::deRotulo('Negativa'))->toBe(ImprobidadeClasse::NEGATIVA)
        ->and(ImprobidadeClasse::deRotulo('Positiva'))->toBe(ImprobidadeClasse::POSITIVA)
        ->and(ImprobidadeClasse::deRotulo('qualquer outra coisa'))->toBe(ImprobidadeClasse::INDETERMINADO)
        ->and(ImprobidadeClasse::deRotulo(null))->toBeNull();
});

it('projeta o rótulo canônico', function () {
    expect(ImprobidadeClasse::NEGATIVA->rotulo())->toBe('Negativa')
        ->and(ImprobidadeClasse::POSITIVA->rotulo())->toBe('Positiva');
});

it('nada consta: paraProvider imita o data[0] da InfoSimples', function () {
    $dto = ImprobidadeResultadoV1::de(ImprobidadeClasse::NEGATIVA, 0, [], ImprobidadeClasse::NEGATIVA, 'CNJ-2026-000123', '2026-09-03');

    expect($dto->paraProvider())->toMatchArray([
        'registros_lista' => [],
        'registros' => 0,
        'certidao_negativa' => true,
        'certidao_positiva' => false,
        'certidao_codigo' => 'CNJ-2026-000123',
        '_provider_efetivo' => 'cnj',
        '_certidao_oficial' => true,
    ]);
});

it('com condenação: registros e classe positiva', function () {
    $reg = [['cpf_cnpj' => '12345678909', 'nome' => 'FULANO', 'processo' => '0001', 'condenacao' => 'Art. 11']];
    $dto = ImprobidadeResultadoV1::de(ImprobidadeClasse::POSITIVA, 1, $reg, ImprobidadeClasse::POSITIVA, 'CNJ-2026-000999', '2026-09-03');

    expect($dto->paraProvider())->toMatchArray([
        'registros' => 1,
        'certidao_negativa' => false,
        'certidao_positiva' => true,
        'registros_lista' => $reg,
    ]);
});

it('deProvider reidrata o que paraProvider serializou (round-trip)', function () {
    $dto = ImprobidadeResultadoV1::de(ImprobidadeClasse::NEGATIVA, 0, [], ImprobidadeClasse::NEGATIVA, 'X/2026', '2026-09-03', null, 'rpa/improbidade/x.pdf');
    $volta = ImprobidadeResultadoV1::deProvider($dto->paraProvider());

    expect($volta->classe)->toBe(ImprobidadeClasse::NEGATIVA)
        ->and($volta->certidaoCodigo)->toBe('X/2026')
        ->and($volta->arquivoComprovante)->toBe('rpa/improbidade/x.pdf');
});

it('paraArrayV1 usa datas ISO e versão explícita', function () {
    $dto = ImprobidadeResultadoV1::de(ImprobidadeClasse::NEGATIVA, 0, [], ImprobidadeClasse::NEGATIVA, 'X/2026', '2026-09-03');

    expect($dto->paraArrayV1())->toMatchArray(['versao' => 'v1', 'classe' => 'NEGATIVA', 'emissao_data' => '2026-09-03', 'tem_condenacao' => false]);
});

it('deProvider não estoura com emissao_data malformada — vira null', function () {
    $dto = ImprobidadeResultadoV1::deProvider([
        'certidao_negativa' => true,
        'registros' => 0,
        'registros_lista' => [],
        'emissao_data' => 'not-a-date',
    ]);

    expect($dto)->toBeInstanceOf(ImprobidadeResultadoV1::class)
        ->and($dto->emissaoData)->toBeNull();
});

it('campo não lido é null, nunca 0/vazio', function () {
    $dto = ImprobidadeResultadoV1::de(ImprobidadeClasse::INDETERMINADO, 0, []);

    expect($dto->certidaoCodigo)->toBeNull()->and($dto->emissaoData)->toBeNull()->and($dto->arquivoComprovante)->toBeNull();
});
