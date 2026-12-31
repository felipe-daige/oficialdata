<?php

use App\Services\Api\Kyc\ResultadoKycEmpresa;
use App\Services\Consultas\Fontes\Advocacia\PdpjProcessosFonte;

/**
 * `resultado_dados` de um alvo com tudo consultado e tudo limpo, no formato que as fontes gravam:
 * o cadastro é plano no topo e cada outra fonte é um bloco na própria chave.
 */
function dadosKyc(array $sobrepor = [], array $remover = []): array
{
    $dados = [
        'razao_social' => 'ACME LTDA',
        'situacao_cadastral' => 'ATIVA',
        'qsa' => [['nome' => 'FULANO', 'qualificacao' => 'Sócio']],
        'pgfn_devedores' => ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => [], 'total_divida' => null],
        'quod_restritivo_acoes' => [
            'negativacoes' => ['quantidade' => 0, 'valor_total' => 0.0, 'itens' => []],
            'acoes' => ['quantidade' => 0, 'valor_total' => 0.0, 'itens' => []],
            'falencias' => ['quantidade' => 0, 'valor_total' => 0.0, 'itens' => []],
            'ccf' => ['quantidade' => 0],
            'status' => 'Negativa',
            'nada_consta' => true,
        ],
        'cndt' => ['status' => 'Negativa', 'certidao_codigo' => '123456/2026', 'data_validade' => '20/06/2027'],
    ];
    foreach (PdpjProcessosFonte::chaves() as $chave) {
        $dados[$chave] = ['status' => 'Negativa', 'nada_consta' => true, 'total_registros' => 0, 'registros' => []];
    }

    return array_diff_key(array_merge($dados, $sobrepor), array_flip($remover));
}

function processosKyc(int $total, string $tribunal = '06'): array
{
    return [
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => $total,
        'registros' => array_map(fn (int $i) => ['processo' => "000000{$i}-00.2026.8.{$tribunal}.0001"], range(1, $total)),
    ];
}

function erroKyc(array $chaves, string $status = 'retry'): array
{
    return ['_fontes_erro' => array_fill_keys($chaves, ['origem' => 'integracao', 'status' => $status, 'codigo' => null, 'tentativas' => 0])];
}

it('dá sem apontamentos quando tudo rodou e nada consta', function () {
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc());

    expect($kyc['veredito'])->toBe('sem_apontamentos')
        ->and($kyc['resumo'])->toBe('sem processos, sem cobranças, sem dívida ativa, sem débitos trabalhistas')
        ->and(array_keys($kyc['blocos']))->toBe(['cadastro', 'dividas', 'cobrancas', 'trabalhista', 'processos'])
        ->and(array_unique(array_column($kyc['blocos'], 'situacao')))->toBe(['consultado'])
        ->and($kyc['blocos']['processos']['tribunais_consultados'])->toHaveCount(count(PdpjProcessosFonte::chaves()))
        ->and($kyc['blocos']['processos']['tribunais_nao_consultados'])->toBe([])
        ->and($kyc['blocos']['cadastro']['razao_social'])->toBe('ACME LTDA');
});

it('aponta o processo achado no PDPJ do TJCE', function () {
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc(['pdpj_processos_tjce' => processosKyc(1)]));

    expect($kyc['veredito'])->toBe('com_apontamentos')
        ->and($kyc['resumo'])->toStartWith('1 processo, ')
        ->and($kyc['blocos']['processos']['quantidade'])->toBe(1)
        ->and($kyc['blocos']['processos']['itens'][0]['tribunal'])->toBe('TJCE');
});

it('soma e pluraliza o que consta em cada bloco', function () {
    $quod = dadosKyc()['quod_restritivo_acoes'];
    $quod['status'] = 'Positiva';
    $quod['negativacoes'] = ['quantidade' => 1, 'valor_total' => 10.0, 'itens' => [['credor' => 'BANCO']]];
    $quod['acoes']['quantidade'] = 2;

    $kyc = ResultadoKycEmpresa::projetar(dadosKyc([
        'pdpj_processos_tjce' => processosKyc(1),
        'pdpj_processos_tjsp' => processosKyc(1, '26'),
        'quod_restritivo_acoes' => $quod,
        'pgfn_devedores' => ['status' => 'Positiva', 'total_registros' => 1, 'registros' => [['descricao' => 'Tributária']], 'total_divida' => '1.000,00'],
        'cndt' => ['status' => 'Positiva'],
    ]));

    expect($kyc['veredito'])->toBe('com_apontamentos')
        ->and($kyc['resumo'])->toBe('2 processos, 1 negativação, 2 ações de cobrança, com dívida ativa, com débitos trabalhistas')
        ->and($kyc['blocos']['cobrancas']['negativacoes']['itens'])->toHaveCount(1)
        ->and($kyc['blocos']['dividas']['valor_total'])->toBe('1.000,00')
        ->and($kyc['resumo'])->not->toContain('—');
});

it('fica incompleto quando os processos não foram consultados', function () {
    $chaves = PdpjProcessosFonte::chaves();

    // Transporte do PDPJ fora: todos os tribunais com `retry` e nenhum bloco.
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc(erroKyc($chaves), $chaves));

    expect($kyc['veredito'])->toBe('incompleto')
        ->and($kyc['resumo'])->toBe('sem cobranças, sem dívida ativa, sem débitos trabalhistas, não consultado: processos')
        ->and($kyc['blocos']['processos'])->toMatchArray(['situacao' => 'nao_consultado', 'tribunais_consultados' => []])
        ->and($kyc['blocos']['processos'])->not->toHaveKeys(['quantidade', 'itens', 'apontamento'])
        ->and($kyc['blocos']['processos']['tribunais_nao_consultados'])->toHaveCount(count($chaves));
});

it('não afirma ausência de processos quando faltam tribunais', function (array $dados) {
    $kyc = ResultadoKycEmpresa::projetar($dados);

    expect($kyc['veredito'])->toBe('incompleto')
        ->and($kyc['resumo'])->toStartWith('processos consultados em parte')
        ->and($kyc['resumo'])->not->toContain('sem processos')
        ->and($kyc['blocos']['processos'])->toMatchArray(['situacao' => 'consultado', 'parcial' => true]);
})->with([
    'tribunal com erro' => fn () => dadosKyc(erroKyc(['pdpj_processos_tjce']), ['pdpj_processos_tjce']),
    'tribunal ausente' => fn () => dadosKyc(remover: ['pdpj_processos_tjce']),
    'tribunal indeterminado' => fn () => dadosKyc(['pdpj_processos_tjce' => ['status' => 'INDETERMINADO']]),
    'relação parcial' => fn () => dadosKyc(['pdpj_processos_tjce' => ['status' => 'Negativa', 'relacao_parcial' => true]]),
]);

it('mantém o que achou e avisa que a consulta de processos foi parcial', function () {
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc(['pdpj_processos_tjce' => processosKyc(2)], ['pdpj_processos_tjsp']));

    expect($kyc['veredito'])->toBe('com_apontamentos')
        ->and($kyc['resumo'])->toStartWith('2 processos (consulta parcial), ')
        ->and($kyc['blocos']['processos']['tribunais_nao_consultados'])->toBe(['TJSP']);
});

it('não transforma fonte sem resposta em nada consta', function (string $chave, string $bloco, array $dados) {
    $kyc = ResultadoKycEmpresa::projetar($dados);

    expect($kyc['veredito'])->toBe('incompleto')
        ->and($kyc['blocos'][$bloco])->toBe(['situacao' => 'nao_consultado'])
        ->and($kyc['resumo'])->toContain('não consultado: ');
})->with([
    'cadastro ausente' => ['cadastro', 'cadastro', fn () => dadosKyc(remover: ['situacao_cadastral', 'razao_social'])],
    'cadastro com erro' => ['cadastro', 'cadastro', fn () => dadosKyc(erroKyc(['cadastro']))],
    'dívida ausente' => ['pgfn_devedores', 'dividas', fn () => dadosKyc(remover: ['pgfn_devedores'])],
    'bureau indeterminado' => ['quod_restritivo_acoes', 'cobrancas', fn () => dadosKyc(['quod_restritivo_acoes' => ['status' => 'INDETERMINADO']])],
    'bureau não consultado' => ['quod_restritivo_acoes', 'cobrancas', fn () => dadosKyc(erroKyc(['quod_restritivo_acoes'], 'nao_consultado'))],
    'certidão não encontrada' => ['cndt', 'trabalhista', fn () => dadosKyc(['cndt' => ['status' => 'NAO_ENCONTRADA']])],
    'certidão indisponível' => ['cndt', 'trabalhista', fn () => dadosKyc(['cndt' => ['status' => 'INDISPONIVEL']])],
]);

it('aponta situação cadastral diferente de ativa com o motivo no resumo', function () {
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc([
        'situacao_cadastral' => 'BAIXADA',
        'motivo_situacao_cadastral' => 'EXTINCAO POR ENCERRAMENTO',
    ]));

    expect($kyc['veredito'])->toBe('com_apontamentos')
        ->and($kyc['resumo'])->toStartWith('CNPJ com situação BAIXADA (EXTINCAO POR ENCERRAMENTO), ')
        ->and($kyc['blocos']['cadastro']['apontamento'])->toBeTrue();
});

it('trata a positiva com efeitos de negativa como regular, mas diz o que ela é', function () {
    $kyc = ResultadoKycEmpresa::projetar(dadosKyc(['cndt' => ['status' => 'Positiva com Efeitos de Negativa']]));

    expect($kyc['veredito'])->toBe('sem_apontamentos')
        ->and($kyc['resumo'])->toEndWith('certidão trabalhista positiva com efeitos de negativa');
});

it('omite o bloco que o cliente não comprou', function () {
    $dados = dadosKyc(remover: ['pgfn_devedores', 'quod_restritivo_acoes', 'cndt']);

    $kyc = ResultadoKycEmpresa::projetar($dados, ['processos']);

    expect(array_keys($kyc['blocos']))->toBe(['cadastro', 'processos'])
        ->and($kyc['veredito'])->toBe('sem_apontamentos')
        ->and($kyc['resumo'])->toBe('sem processos');
});

it('diz as inscrições parceladas ou suspensas sem transformá-las em apontamento', function (int $quantas, string $frase) {
    $outras = array_fill(0, $quantas, ['inscricao' => '80224165738', 'tipo_situacao' => 'Benefício Fiscal', 'valor_divida' => 100.0]);

    $kyc = ResultadoKycEmpresa::projetar(dadosKyc([
        'pgfn_devedores' => ['status' => 'Negativa', 'total_registros' => 0, 'registros' => [], 'outras_inscricoes' => $outras],
    ]));

    expect($kyc['veredito'])->toBe('sem_apontamentos')
        ->and($kyc['blocos']['dividas']['outras_inscricoes'])->toBe($outras)
        ->and($kyc['resumo'])->toContain("sem dívida ativa em cobrança, {$frase}");
})->with([
    'uma' => [1, '1 inscrição parcelada, garantida ou suspensa'],
    'duas' => [2, '2 inscrições parceladas, garantidas ou suspensas'],
]);

it('conta uma vez o mesmo processo visto em dois tribunais, mais o que a origem não listou', function () {
    $stj = processosKyc(1);
    $stj['total_registros'] = 4;

    $kyc = ResultadoKycEmpresa::projetar(dadosKyc(['pdpj_processos_tjsp' => processosKyc(2), 'pdpj_processos_stj' => $stj]));

    // TJSP lista os processos 1 e 2; o STJ repete o 1 e declara mais 3 além dele.
    expect($kyc['blocos']['processos']['quantidade'])->toBe(5)
        ->and($kyc['blocos']['processos']['itens'])->toHaveCount(3)
        ->and($kyc['resumo'])->toStartWith('5 processos, ');
});
