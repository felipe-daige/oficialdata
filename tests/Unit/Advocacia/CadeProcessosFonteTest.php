<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\CadeProcessosFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['cade_processos']);
});

test('CADE permanece em manutenção e não selecionável mesmo com allowlist', function () {
    $fonte = new CadeProcessosFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'cade_processos');

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aceitaPessoa())->toBe([])
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse()
        ->and($item['documentos_aceitos_label'])->toBe('Nº do processo')
        ->and($item['motivo_manutencao'])->toContain('política de paginação');
});

test('CADE prepara apenas consulta explícita por processo sem inferir busca ampla ou página', function () {
    $fonte = new CadeProcessosFonte;

    expect($fonte->params(['processo' => ' 11111.111111/1111-11 ']))
        ->toBe(['processo' => '11111.111111/1111-11'])
        ->and($fonte->aplicavelPara(['processo' => '11111.111111/1111-11']))->toBeTrue()
        ->and($fonte->params([
            'query' => 'termo amplo',
            'interessado_remetente' => 'Nome de Exemplo',
            'pagina' => 7,
            'tipo_pesquisa' => 'processos',
        ]))->toBe([])
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('número de processo');
});

test('CADE normaliza processos com paginação andamentos protocolos e URL do 200', function () {
    config()->set('consultas.lista_max_registros_processual', 200);

    $resultado = (new CadeProcessosFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'pagina' => 1,
            'total_paginas' => 3,
            'andamentos' => [[
                'datahora' => '11/11/1111 11:11',
                'unidade' => 'CGOFL',
                'descricao' => 'Descrição de exemplo',
            ]],
            'data_registro' => '11/11/1111',
            'interessados' => 'Nome de Exemplo',
            'processo' => '11111.111111/1111-11',
            'protocolos' => [[
                'documento' => '1111111',
                'tipo' => 'Anexo Proposta Curso',
                'data' => '11/11/1111',
                'data_registro' => '11/11/1111',
                'unidade' => 'SETED',
            ]],
            'tipo' => 'Pessoal: Curso Promovido por outra Instituição',
            'mensagem' => 'Exemplo de texto',
            'codigo_autenticidade' => '11111111111111111',
            'url' => 'https://example.test/cade/processo',
            'site_receipt' => 'https://example.test/cade.pdf',
        ]],
        'site_receipts' => [],
    ], 'sucesso')['cade_processos'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'comprovante' => 'https://example.test/cade.pdf',
    ])->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0]['pagina'])->toBe(1)
        ->and($resultado['registros'][0]['total_paginas'])->toBe(3)
        ->and($resultado['registros'][0]['processo'])->toBe('11111.111111/1111-11')
        ->and($resultado['registros'][0]['andamentos'][0]['unidade'])->toBe('CGOFL')
        ->and($resultado['registros'][0]['protocolos'][0]['documento'])->toBe('1111111')
        ->and($resultado['registros'][0]['url'])->toBe('https://example.test/cade/processo')
        ->and($resultado['registros'][0])->not->toHaveKey('site_receipt');
});

test('CADE preserva os seis processos e o comprovante de topo observados no smoke real', function () {
    config()->set('consultas.lista_max_registros_processual', 200);

    $processos = array_map(fn (int $indice) => [
        'pagina' => 1,
        'total_paginas' => 1,
        'andamentos' => [],
        'data_registro' => '11/11/1111',
        'interessados' => 'Nome de Exemplo',
        'processo' => "11111.11111{$indice}/1111-11",
        'protocolos' => [],
        'tipo' => 'Processo administrativo',
        'mensagem' => '',
        'codigo_autenticidade' => "codigo-{$indice}",
        'url' => "https://example.test/cade/{$indice}",
        'site_receipt' => null,
    ], range(1, 6));

    $resultado = (new CadeProcessosFonte)->normalizar([
        'data_count' => 6,
        'data' => $processos,
        'site_receipts' => array_map(
            fn (int $indice) => "https://example.test/cade/recibo-{$indice}.pdf",
            range(1, 6),
        ),
    ], 'sucesso')['cade_processos'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['total_registros'])->toBe(6)
        ->and($resultado['registros'])->toHaveCount(6)
        ->and($resultado['comprovante'])->toBe('https://example.test/cade/recibo-1.pdf');
});

test('CADE mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new CadeProcessosFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/cade-611.pdf'],
    ], 'indeterminado')['cade_processos'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/cade-612.pdf'],
    ], 'nao_encontrado')['cade_processos'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/cade-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/cade-612.pdf',
        ]);
});
