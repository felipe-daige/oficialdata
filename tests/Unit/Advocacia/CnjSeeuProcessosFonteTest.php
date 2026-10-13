<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\CnjSeeuProcessosFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['cnj_seeu_processos']);
    config()->set('advocacia.fontes_sensiveis.cnj_seeu_processos', false);
});

test('SEEU não transforma resposta incompleta em negativa nem grava acervo parcial', function (array $data) {
    $fonte = new CnjSeeuProcessosFonte;
    $raw = ['data' => [$data]];
    $resultado = $fonte->normalizar($raw)['cnj_seeu_processos'];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['nada_consta'] ?? false)->toBeFalse()
        ->and($fonte->registrosDe($raw))->toBe([]);
})->with([
    'lista ausente e detalhe vazio' => [['primeiro_processo' => []]],
    'lista nula e detalhe vazio' => [['processos_encontrados' => null, 'primeiro_processo' => []]],
    'lista em texto' => [['processos_encontrados' => 'consulta bloqueada', 'primeiro_processo' => []]],
    'lista de escalares' => [['processos_encontrados' => ['indisponível']]],
    'registro sem número' => [['processos_encontrados' => [[]]]],
    'registro com número em estrutura inesperada' => [['processos_encontrados' => [['numero_processo' => []]]]],
    'lista mista' => [['processos_encontrados' => [['numero_processo' => '1111111-11.1111.8.09.1111'], 'bloqueado']]],
    'detalhe sem campos de processo' => [['processos_encontrados' => [], 'primeiro_processo' => ['erro' => 'bloqueado']]],
    'detalhe com campos vazios' => [['processos_encontrados' => [], 'primeiro_processo' => ['partes' => [], 'informacoes_gerais' => []]]],
    'movimentações em texto' => [['processos_encontrados' => [], 'primeiro_processo' => ['movimentacoes' => 'bloqueadas']]],
]);

test('SEEU preserva negativa explícita e avisa o corte local sem reduzir total recebido', function () {
    $fonte = new CnjSeeuProcessosFonte;
    $vazio = $fonte->normalizar(['data' => [['processos_encontrados' => []]]])['cnj_seeu_processos'];
    config(['consultas.lista_max_registros_processual' => 1]);
    $raw = ['data' => [['processos_encontrados' => [
        ['numero_processo' => '1111111-11.1111.8.09.1111'],
        ['numero_processo' => '2222222-22.2222.8.09.2222'],
    ]]]];
    $resultado = $fonte->normalizar($raw)['cnj_seeu_processos'];

    expect($vazio['nada_consta'])->toBeTrue()
        ->and($resultado['total_registros'])->toBe(2)
        ->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros_truncados'])->toBeTrue()
        ->and($resultado['mensagem'])->toContain('primeiros 1 registros recebidos')
        ->and($fonte->registrosDe($raw))->toHaveCount(2)
        ->and($fonte->tribunaisAtendidos())->toBe([])
        ->and($fonte->pronta())->toBeFalse();
});

test('SEEU permanece em manutenção sem liberação LGPD mesmo com allowlist pública', function () {
    $fonte = new CnjSeeuProcessosFonte;
    $item = collect(app(CatalogoFontesAvulsas::class)->grupos())
        ->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'cnj_seeu_processos');

    expect($fonte->pronta())->toBeFalse()
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse()
        ->and($item['sensivel'])->toBeTrue()
        ->and($item['motivo_manutencao'])->toContain('decisão LGPD');

    config()->set('advocacia.fontes_sensiveis.cnj_seeu_processos', true);
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect($fonte->pronta())->toBeFalse();
});

test('SEEU usa exatamente CPF ou CNPJ sem combinar nomes e número do processo', function () {
    $fonte = new CnjSeeuProcessosFonte;
    $extras = [
        'nome_parte' => 'Nome não enviado',
        'nome_mae' => 'Nome não enviado',
        'numero_processo' => '0000000',
    ];

    expect($fonte->params($extras + [
        'tipo_pessoa' => 'PJ',
        'documento' => '11.111.111/1111-11',
    ]))->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params($extras + [
            'tipo_pessoa' => 'PF',
            'documento' => '529.982.247-25',
        ]))->toBe(['cpf' => '52998224725']);
});

test('SEEU normaliza lista e detalhe sensível do primeiro processo do 200', function () {
    $resultado = (new CnjSeeuProcessosFonte)->normalizar([
        'data_count' => 1,
        'data' => [[
            'primeiro_processo' => [
                'movimentacoes' => [[
                    'sequencia' => '1',
                    'datahora' => '18/09/2019 12:19:22',
                    'evento' => 'Evento de exemplo',
                    'movimentado_por' => 'Nome de Exemplo',
                ]],
                'informacoes_gerais' => [
                    'comarca' => 'TRF2 - SJRJ - Subseção Judiciária de Itaboraí',
                    'competencia' => 'Vara de Execução em Meio Aberto',
                    'autuacao_datahora' => '11/11/1111 11:11:11',
                    'juizo' => '1ª Vara Federal de Itaboraí',
                    'distribuicao_datahora' => '11/11/1111 11:11:11',
                    'juiz' => 'Nome de Exemplo',
                    'extinto' => false,
                ],
                'partes' => [
                    'polo_ativo' => [[
                        'nome' => 'Nome de Exemplo',
                        'observacao' => 'Observação de exemplo',
                        'advogados' => 'Exemplo de Nomes',
                    ]],
                    'polo_passivo' => [],
                    'terceiros' => [],
                ],
            ],
            'processos_encontrados' => [[
                'numero_processo' => '111111-11.1111.1.11.1111',
                'partes' => [[
                    'nome' => 'Polo Ativo',
                    'valor' => 'UNIÃO FEDERAL',
                ]],
                'data_distribuicao' => '11/11/1111',
                'classe_processual' => 'Execução da Pena (Pena Restritiva de Direitos)',
            ]],
            'site_receipt' => 'https://example.test/seeu.pdf',
        ]],
        'site_receipts' => ['https://example.test/seeu.pdf'],
    ], 'sucesso')['cnj_seeu_processos'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'comprovante' => 'https://example.test/seeu.pdf',
    ])->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0]['numero_processo'])->toBe('111111-11.1111.1.11.1111')
        ->and($resultado['registros'][0]['classe_processual'])->toContain('Execução da Pena')
        ->and($resultado['primeiro_processo']['informacoes_gerais']['extinto'])->toBeFalse()
        ->and($resultado['primeiro_processo']['movimentacoes'][0]['sequencia'])->toBe('1')
        ->and($resultado['primeiro_processo']['partes']['polo_ativo'][0]['advogados'])->toBe('Exemplo de Nomes');
});

test('SEEU mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new CnjSeeuProcessosFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/seeu-611.pdf'],
    ], 'indeterminado')['cnj_seeu_processos'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/seeu-612.pdf'],
    ], 'nao_encontrado')['cnj_seeu_processos'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/seeu-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/seeu-612.pdf',
        ]);
});
