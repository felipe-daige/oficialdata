<?php

use App\Services\Consultas\Fontes\Advocacia\JucespCompletaFonte;

/**
 * JUCESP ficha COMPLETA (`junta-comercial/sp/completa`). Contrato do painel colado em 2026-07-30,
 * sem chamada externa.
 *
 * O que esta fonte tem e a ficha simples não: `arquivamentos[]` (histórico de atos) e
 * `procuradores[]`. E é justamente aí que mora o risco de LGPD: o `cutis` aparece DENTRO dos eventos
 * de arquivamento, não só no quadro societário — três lugares, um filtro.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_completa']);
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

/** `data[0]` do exemplo do painel, reduzido ao que este teste exercita. */
function fichaCompletaJucesp(array $extra = []): array
{
    return ['data' => [array_merge([
        'nome' => 'ACME PARTICIPACOES LTDA',
        'nire' => '35111111111',
        'objeto_social' => 'DESENVOLVIMENTO DE PROGRAMAS DE COMPUTADOR',
        'capital' => ['moeda' => 'R$', 'valor' => '1.000,00', 'normalizado_valor' => 1000.0],
        'empresa' => [
            'tipo' => 'SOCIEDADE LIMITADA',
            'nire' => '11111111111',
            'data_constituicao' => '11/11/2011',
            'data_emissao' => '30/07/2026 05:58:16',
            'cnpj' => '12.345.678/9012-34',
        ],
        'ficha_emitida' => true,
        'participantes' => [[
            'texto' => 'JOSE DA SILVA, brasileiro, branco, RG 111111111…',
            'campos_extraidos' => [
                'nome' => 'JOSE DA SILVA',
                'cpf' => '111.111.111-11',
                'cutis' => 'BRANCA',
                'situacao' => 'SÓCIO E ADMINISTRADOR',
                'assina' => true,
                'participacao' => ['moeda' => '$', 'valor' => '500,00', 'normalizado_valor' => 500],
            ],
        ]],
        'procuradores' => [[
            'texto' => 'MARIA DE SOUZA, procuradora…',
            'campos_extraidos' => [
                'nome' => 'MARIA DE SOUZA',
                'cpf' => '222.222.222-22',
                'cutis' => 'PARDA',
                'situacao' => 'PROCURADOR',
            ],
        ]],
        'arquivamentos' => [
            // FORA de ordem cronológica de propósito: o "último ato" não pode sair do último item.
            [
                'numdoc' => '111.111/11-1',
                'sessao' => '16/04/2015',
                'texto' => 'cláusula bruta com branca, RG e endereço residencial',
                'eventos' => [[
                    'tipo' => 'retirada',
                    'campos_extraidos' => [
                        'nome' => 'PEDRO ANTIGO',
                        'cpf' => '333.333.333-33',
                        'cutis' => 'NÃO INF.',
                        'situacao' => 'SÓCIO',
                        'participacao' => ['moeda' => '$', 'valor' => '100,00', 'normalizado_valor' => 100],
                    ],
                ]],
            ],
            [
                'numdoc' => '222.222/22-2',
                'sessao' => '07/03/2019',
                'eventos' => [
                    ['tipo' => 'alteracao-dados-cadastrais', 'campos_extraidos' => ['nome' => 'ACME PARTICIPACOES LTDA']],
                    ['tipo' => 'redistribuicao-capital', 'campos_extraidos' => ['nome' => 'JOSE DA SILVA', 'cpf' => '111.111.111-11']],
                ],
            ],
            [
                'numdoc' => '333.333/33-3',
                'sessao' => '28/05/2013',
                'eventos' => [['tipo' => 'admissao', 'campos_extraidos' => ['nome' => 'PEDRO ANTIGO']]],
            ],
        ],
    ], $extra)]];
}

test('chave e slug são os do endpoint da ficha completa', function () {
    expect((new JucespCompletaFonte)->chave())->toBe('jucesp_completa')
        ->and((new JucespCompletaFonte)->slug())->toBe('junta-comercial/sp/completa');
});

test('params levam CNPJ e credencial, e o NIRE tem precedência', function () {
    $fonte = new JucespCompletaFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))
        ->toMatchArray(['cnpj' => '12345678901234', 'login_cpf' => '08403652178']);

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '12345678901234', 'nire' => '35.111.111.111']))
        ->toMatchArray(['nire' => '35111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '12345678901234', 'nire' => '35111111111']))
        ->not->toHaveKey('cnpj');
});

test('histórico de atos é achatado com data, documento e tipos', function () {
    $bloco = (new JucespCompletaFonte)->normalizar(fichaCompletaJucesp(), 'sucesso')['jucesp_completa'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados']['total_arquivamentos'])->toBe(3)
        // Maior DATA, não último item do array — a origem não garante ordem.
        ->and($bloco['dados']['ultimo_arquivamento'])->toBe('07/03/2019')
        ->and($bloco['arquivamentos'][1]['tipos'])->toBe('alteracao-dados-cadastrais, redistribuicao-capital')
        ->and($bloco['arquivamentos'][0]['numdoc'])->toBe('111.111/11-1')
        ->and($bloco['arquivamentos'][0]['eventos'][0]['tipo'])->toBe('retirada')
        // A pessoa do evento é o que dá valor ao histórico: quem saiu e quanto tinha.
        ->and($bloco['arquivamentos'][0]['eventos'][0]['nome'])->toBe('PEDRO ANTIGO')
        ->and($bloco['arquivamentos'][0]['eventos'][0]['participacao']['valor'])->toBe(100.0);
});

test('procuradores e data de emissão só existem na completa', function () {
    $bloco = (new JucespCompletaFonte)->normalizar(fichaCompletaJucesp(), 'sucesso')['jucesp_completa'];

    expect($bloco['dados']['total_procuradores'])->toBe(1)
        ->and($bloco['procuradores'][0]['nome'])->toBe('MARIA DE SOUZA')
        ->and($bloco['documentos']['data_emissao'])->toBe('30/07/2026 05:58:16');
});

test('cutis e texto bruto não sobrevivem em NENHUM dos três lugares', function () {
    $bloco = (new JucespCompletaFonte)->normalizar(fichaCompletaJucesp(), 'sucesso')['jucesp_completa'];

    // Varre o bloco serializado inteiro: sócio, procurador E evento de arquivamento.
    $serializado = json_encode($bloco, JSON_UNESCAPED_UNICODE);

    expect($serializado)->not->toContain('cutis')
        ->not->toContain('BRANCA')
        ->not->toContain('PARDA')
        ->not->toContain('NÃO INF.')
        ->not->toContain('cláusula bruta')
        // O que DEVE estar lá continua lá.
        ->toContain('JOSE DA SILVA')
        ->toContain('PEDRO ANTIGO');
});

test('ficha que veio só com histórico ainda é entrega', function () {
    // Sem `empresa`/`participantes`/`objeto_social`: na ficha simples isso seria "sem ficha".
    $bloco = (new JucespCompletaFonte)->normalizar([
        'data' => [[
            'nire' => '35111111111',
            'nome' => 'ACME PARTICIPACOES LTDA',
            'arquivamentos' => [[
                'numdoc' => '111.111/11-1',
                'sessao' => '16/04/2015',
                'eventos' => [['tipo' => 'retirada', 'campos_extraidos' => ['nome' => 'PEDRO ANTIGO']]],
            ]],
        ]],
    ], 'sucesso')['jucesp_completa'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['dados']['total_arquivamentos'])->toBe(1);
});

test('busca sem ficha nenhuma continua INDETERMINADO', function () {
    $bloco = (new JucespCompletaFonte)->normalizar([
        'data' => [['nire' => '35111111111', 'nome' => 'ACME PARTICIPACOES LTDA']],
        'header' => ['requested_at' => '2026-07-30T05:58:16Z'],
    ], 'sucesso')['jucesp_completa'];

    expect($bloco['status_consulta'])->toBe('INDETERMINADO')
        ->and($bloco['identificadores']['nire'])->toBe('35111111111');
});

test('612 é cadastro não encontrado, nunca regularidade', function () {
    $bloco = (new JucespCompletaFonte)->normalizar([
        'code' => 612,
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'data' => [],
    ], 'nao_encontrado')['jucesp_completa'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco)->not->toHaveKey('status');
});

test('sem credencial do solicitante não roda', function () {
    config()->set('consultas.govbr.login_cpf', null);
    config()->set('consultas.govbr.login_senha', null);

    expect((new JucespCompletaFonte)->pronta())->toBeFalse();
});

/**
 * Corrigido a partir do SMOKE de 2026-07-30 (ACP AGROPECUARIA, NIRE 35219661994): o campo `nome` de
 * `campos_extraidos` NÃO guarda sempre uma pessoa. Em `alteracao-endereco-sede` ele traz o ENDEREÇO
 * e em `alteracao-nome-empresarial` traz a razão social nova. Sem separar, a linha do histórico
 * dizia que um sócio chamado "RODOVIA SP 613, KM 25…" entrou na empresa.
 */
test('evento de empresa não vira pessoa: endereço e razão social ganham chave própria', function () {
    $bloco = (new JucespCompletaFonte)->normalizar([
        'data' => [[
            'nire' => '35219661994',
            'arquivamentos' => [[
                'numdoc' => '092.926/06-0',
                'sessao' => '04/04/2006',
                'eventos' => [
                    ['tipo' => 'alteracao-endereco-sede', 'campos_extraidos' => [
                        'nome' => 'RODOVIA SP 613, KM 25 FAZENDA SANTA RITA, S/N, TEODORO SAMPAIO - SP, CEP 19280-000.',
                    ]],
                    ['tipo' => 'alteracao-nome-empresarial', 'campos_extraidos' => [
                        'nome' => 'ACP FABRICACAO E COMERCIALIZACAO DE ACUCAR E ALCOOL LTDA.',
                    ]],
                    ['tipo' => 'retirada', 'campos_extraidos' => [
                        'nome' => 'PEDRO ANTIGO', 'cpf' => '333.333.333-33',
                    ]],
                ],
            ]],
        ]],
    ], 'sucesso')['jucesp_completa'];

    $eventos = $bloco['arquivamentos'][0]['eventos'];

    expect($eventos[0])->toHaveKey('endereco_informado')
        ->and($eventos[0])->not->toHaveKey('nome')
        ->and($eventos[1]['nome_empresarial'])->toBe('ACP FABRICACAO E COMERCIALIZACAO DE ACUCAR E ALCOOL LTDA.')
        ->and($eventos[1])->not->toHaveKey('nome')
        // O evento de PESSOA continua sendo pessoa.
        ->and($eventos[2]['nome'])->toBe('PEDRO ANTIGO')
        ->and($eventos[2]['cpf'])->toBe('333.333.333-33');
});

/**
 * Também do smoke: `empresa.tipo` veio `"TIPO"` — o cabeçalho da coluna do HTML da Junta vazando no
 * lugar do valor (a ficha SIMPLES do mesmo alvo trouxe "SOCIEDADE LIMITADA").
 */
test('rótulo vazando no lugar do valor não vira tipo societário', function () {
    $bloco = (new JucespCompletaFonte)->normalizar(
        fichaCompletaJucesp(['empresa' => ['tipo' => 'TIPO', 'nire' => '35219661994']]),
        'sucesso'
    )['jucesp_completa'];

    expect($bloco['dados'])->not->toHaveKey('tipo_societario');

    // Valor de verdade continua passando.
    $ok = (new JucespCompletaFonte)->normalizar(
        fichaCompletaJucesp(['empresa' => ['tipo' => 'SOCIEDADE LIMITADA', 'nire' => '35219661994']]),
        'sucesso'
    )['jucesp_completa'];

    expect($ok['dados']['tipo_societario'])->toBe('SOCIEDADE LIMITADA');
});
