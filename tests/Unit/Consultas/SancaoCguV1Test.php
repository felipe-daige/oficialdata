<?php

use App\Services\Consultas\Dto\SancaoCguConsultaV1;
use App\Services\Consultas\Dto\SancaoCguV1;
use App\Services\Consultas\PortalTransparencia\EndpointCgu;

it('mapeia slug para endpoint, param e capacidade de CPF', function () {
    expect(EndpointCgu::deSlug('portal-transparencia/ceis'))->toBe(EndpointCgu::CEIS);
    expect(EndpointCgu::CEIS->path())->toBe('ceis');
    expect(EndpointCgu::CEIS->paramAlvo())->toBe('codigoSancionado');
    expect(EndpointCgu::CEIS->aceitaCpf())->toBeTrue();

    expect(EndpointCgu::LENIENCIA->path())->toBe('acordos-leniencia');
    expect(EndpointCgu::CEPIM->paramAlvo())->toBe('cnpjSancionado');
    expect(EndpointCgu::CEPIM->aceitaCpf())->toBeFalse();
    expect(EndpointCgu::deSlug('portal-transparencia/ceaf'))->toBe(EndpointCgu::CEAF);
    expect(EndpointCgu::CEAF->path())->toBe('ceaf');
    expect(EndpointCgu::CEAF->paramAlvo())->toBe('cpfSancionado');
    expect(EndpointCgu::CEAF->aceitaCpf())->toBeTrue();
    expect(EndpointCgu::CEAF->apenasCpf())->toBeTrue();
    expect(EndpointCgu::CEIS->apenasCpf())->toBeFalse();

    expect(EndpointCgu::LENIENCIA->chaveFonte())->toBe('leniencia');
});

it('SancaoCguConsultaV1 lê o documento da chave do tipo e valida 11/14', function () {
    expect(SancaoCguConsultaV1::de(['cnpj' => '26.427.482/0001-54'])->documento)->toBe('26427482000154');
    expect(SancaoCguConsultaV1::de(['cnpj' => '26427482000154'])->documentoValido())->toBeTrue();
    expect(SancaoCguConsultaV1::de(['cpf' => '529.982.247-25'])->tipoPessoa)->toBe('PF');
    expect(SancaoCguConsultaV1::de(['documento' => 'abc'])->documentoValido())->toBeFalse();
});

it('deCeisCnep achata em sancao{}/orgao_sancionador{} e converte data', function () {
    $dto = SancaoCguV1::deCeisCnep([
        'dataInicioSancao' => '08/10/2025',
        'dataFimSancao' => '08/10/2027',
        'dataTransitadoJulgado' => 'Sem informação',
        'tipoSancao' => ['descricaoPortal' => 'Suspensão'],
        'fundamentacao' => [['descricao' => 'LEI 13303 - ART. 83, III'], ['descricao' => 'ART. 87']],
        'orgaoSancionador' => ['nome' => 'BANCO DO NORDESTE', 'siglaUf' => ''],
        'sancionado' => ['nome' => 'ÁGIL EIRELI'],
        'pessoa' => ['cnpjFormatado' => '26.427.482/0001-54', 'razaoSocialReceita' => 'AGIL LTDA'],
        'numeroProcesso' => '2025/115',
    ]);

    $reg = $dto->paraRegistro();
    expect($reg['nome_informado'])->toBe('ÁGIL EIRELI');
    expect($reg['cadastro_receita'])->toBe('AGIL LTDA');
    expect($reg['sancao']['tipo'])->toBe('Suspensão');
    expect($reg['sancao']['inicio_data'])->toBe('2025-10-08');
    expect($reg['sancao']['fim_data'])->toBe('2027-10-08');
    expect($reg['sancao']['fundamentacao_legal'])->toBe('LEI 13303 - ART. 83, III; ART. 87');
    expect($reg['sancao'])->not->toHaveKey('transito_julgado_data'); // "Sem informação" omitido
    expect($reg['orgao_sancionador'])->toBe(['nome' => 'BANCO DO NORDESTE']); // siglaUf "" omitido
    expect($dto->documento)->toBe('26427482000154');
});

it('deLeniencia filtra a razão social do alvo e junta as empresas do acordo', function () {
    $dto = SancaoCguV1::deLeniencia([
        'dataInicioAcordo' => '09/11/2022',
        'dataFimAcordo' => '01/10/2044',
        'orgaoResponsavel' => 'Tribunal de Justiça de Minas Gerais',
        'situacaoAcordo' => 'Em Execução',
        'sancoes' => [
            ['razaoSocial' => 'NOVONOR S.A', 'cnpj' => '05144757000172'],
            ['razaoSocial' => 'OEC S.A.', 'cnpj' => '33950222000124'],
        ],
    ], '05144757000172');

    $reg = $dto->paraRegistro();
    expect($reg['orgao_responsavel'])->toBe('Tribunal de Justiça de Minas Gerais');
    expect($reg['situacao'])->toBe('Em Execução');
    expect($reg['data_inicio'])->toBe('2022-11-09');
    expect($reg['empresas'])->toBe('NOVONOR S.A; OEC S.A.');
    expect($dto->cadastroReceita)->toBe('NOVONOR S.A');
});

it('deCepim mapeia motivo/orgao_superior/convenio', function () {
    $reg = SancaoCguV1::deCepim([
        'motivo' => 'NAO APRESENTACAO DE DOCUMENTACAO',
        'orgaoSuperior' => ['nome' => 'Ministério do Meio Ambiente'],
        'pessoaJuridica' => ['nome' => 'INSTITUTO X', 'razaoSocialReceita' => 'INSTITUTO X', 'cnpjFormatado' => '01.002.877/0001-84'],
        'convenio' => ['numero' => 'CV FNMA 019/2005', 'objeto' => 'IMPLANTACAO DE PROCESSO'],
    ])->paraRegistro();

    expect($reg)->toBe([
        'nome_informado' => 'INSTITUTO X',
        'motivo' => 'NAO APRESENTACAO DE DOCUMENTACAO',
        'orgao_superior' => 'Ministério do Meio Ambiente',
        'convenio' => 'CV FNMA 019/2005',
        'convenio_objeto' => 'IMPLANTACAO DE PROCESSO',
    ]);
});
