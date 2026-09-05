<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\CvmProcessoAdministrativoFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('CVM permanece em manutenção e não selecionável até liberação pública', function () {
    $fonte = new CvmProcessoAdministrativoFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'cvm_processo_administrativo');

    expect($fonte->pronta())->toBeFalse()
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse();
});

test('CVM usa CPF ou CNPJ sem inferir nome ou número de processo', function () {
    $fonte = new CvmProcessoAdministrativoFonte;

    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '11.111.111/1111-11',
        'nome' => 'Nome não enviado',
        'numero_processo' => '0000000',
    ]))->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params([
            'tipo_pessoa' => 'PF',
            'documento' => '529.982.247-25',
            'nome' => 'Nome não enviado',
            'numero_processo' => '0000000',
        ]))->toBe(['cpf' => '52998224725']);
});

test('CVM normaliza lista e detalhe do primeiro processo do 200', function () {
    $resultado = (new CvmProcessoAdministrativoFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'lista_processos' => [
                [
                    'processo' => '1111111-11.1111.1.11.1111',
                    'objeto' => 'Objeto de exemplo',
                    'ementa' => 'Ementa de exemplo',
                    'acusados' => 'Exemplo de Nomes',
                ],
                [
                    'processo' => '2222222-22.2222.2.22.2222',
                    'objeto' => 'Outro objeto',
                    'ementa' => 'Outra ementa',
                    'acusados' => 'Outros nomes',
                ],
            ],
            'primeiro_processo_listado' => [
                'numero_processo' => '111111-11.1111.1.11.1111',
                'assunto' => 'Apuração de eventuais irregularidades.',
                'data_abertura' => '11/11/1111',
                'data_rel_com_inquerito' => '',
                'encarregao_instrucao_processo' => 'GPS-3',
                'fase_atual' => 'Ativo - Fase de Penalidade',
                'sub_fase_atual' => 'Autos no CRSFN aguardando julgamento de recursos',
                'data_ultima_mudanca_fase' => '11/11/1111 11:11:11',
                'local_atual' => 'Divisão de Controle de Processos Administrativos',
                'data_ultima_movimentacao_local' => '11/11/1111 11:11:11',
                'movimentos' => [[
                    'data' => '11/11/2011',
                    'sub_fase' => 'Aguardando recurso ao CRSFN',
                    'local' => '',
                ]],
                'acusados' => [[
                    'acusado' => 'Exemplo de Nome',
                    'situacao_acusado_processo' => 'Normal',
                    'data' => '11/11/2011',
                ]],
            ],
            'site_receipt' => 'https://example.test/cvm.pdf',
        ]],
        'site_receipts' => ['https://example.test/cvm.pdf'],
    ], 'sucesso')['cvm_processo_administrativo'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'comprovante' => 'https://example.test/cvm.pdf',
    ])->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['processo'])->toBe('1111111-11.1111.1.11.1111')
        ->and($resultado['registros'][0]['ementa'])->toBe('Ementa de exemplo')
        ->and($resultado['primeiro_processo_listado']['fase_atual'])->toBe('Ativo - Fase de Penalidade')
        ->and($resultado['primeiro_processo_listado']['movimentos'][0]['sub_fase'])->toContain('CRSFN')
        ->and($resultado['primeiro_processo_listado']['acusados'][0]['situacao_acusado_processo'])->toBe('Normal');
});

test('CVM mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new CvmProcessoAdministrativoFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/cvm-611.pdf'],
    ], 'indeterminado')['cvm_processo_administrativo'];
    $ausente = $fonte->normalizar([
        'errors' => ['N縊 foram encontrados Processos Administrativos Sancionadores para esta consulta.'],
        'site_receipts' => ['https://example.test/cvm-612.pdf'],
    ], 'nao_encontrado')['cvm_processo_administrativo'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/cvm-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/cvm-612.pdf',
        ])->and($ausente['mensagem'])->toBe('Nada consta para este documento.')
        ->and($ausente['mensagem'])->not->toContain('N縊');
});
