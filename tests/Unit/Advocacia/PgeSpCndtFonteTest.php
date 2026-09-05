<?php

use App\Services\Consultas\Fontes\Advocacia\PgeSpCndtFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['pge_sp_cndt']);
});

test('CND PGE-SP exige credencial GOV.BR mesmo quando liberada no gate', function () {
    config()->set('consultas.govbr', ['login_cpf' => null, 'login_senha' => null]);
    expect((new PgeSpCndtFonte)->pronta())->toBeFalse();

    config()->set('consultas.govbr', ['login_cpf' => '084.036.521-78', 'login_senha' => 'segredo']);
    expect((new PgeSpCndtFonte)->pronta())->toBeTrue();
});

test('CND PGE-SP envia documento do alvo e login GOV.BR do solicitante', function () {
    config()->set('consultas.govbr', ['login_cpf' => '084.036.521-78', 'login_senha' => 'segredo']);
    $fonte = new PgeSpCndtFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']))->toBe([
        'cnpj' => '12345678901234',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ])->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))->toBe([
        'cpf' => '52998224725',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ]);
});

test('CND PGE-SP normaliza o 200 e preserva o comprovante', function () {
    $resultado = (new PgeSpCndtFonte)->normalizar([
        'data' => [[
            'certidao_codigo' => '111111',
            'conseguiu_emitir_certidao_negativa' => true,
            'emissao_data' => '20/12/2021',
            'mensagem' => 'Exemplo de mensagem',
            'validade_data' => '19/01/2022',
            'site_receipt' => 'https://example.test/pge-cnd.pdf',
        ]],
    ], 'sucesso')['pge_sp_cndt'];

    expect($resultado)->toMatchArray([
        'status' => 'Negativa',
        'certidao_codigo' => '111111',
        'emissao_data' => '20/12/2021',
        'data_validade' => '19/01/2022',
        'conseguiu_emitir' => true,
        'mensagem' => 'Exemplo de mensagem',
        'comprovante' => 'https://example.test/pge-cnd.pdf',
    ]);
});

test('CND PGE-SP: falha de emissao vira indeterminado, nunca positiva', function () {
    // Regressão do smoke real de 2026-07-28 (CNPJ 02558157000162): `200` com a flag `false` e
    // mensagem de impossibilidade de emissão. Antes da correção o veredito saía "Positiva" —
    // acusava débito que a origem nunca afirmou.
    $bloco = (new PgeSpCndtFonte)->normalizar(['data' => [[
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'As informações do contribuinte que constam da base de dados não permitem a '
            .'emissão da certidão de regularidade fiscal na Dívida Ativa. Favor observar o disposto '
            .'na Portaria SubG/CTF n. 20/2021.',
        'site_receipt' => 'https://example.test/pge-cnd-200.html',
    ]]])['pge_sp_cndt'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco['conseguiu_emitir'])->toBeFalse()
        ->and($bloco['comprovante'])->toBe('https://example.test/pge-cnd-200.html');
});

test('CND PGE-SP: debito afirmado pela origem continua positiva', function () {
    // `tipo` explícito vence na base — aqui a origem realmente afirma o débito.
    $bloco = (new PgeSpCndtFonte)->normalizar(['data' => [[
        'tipo' => 'Positiva',
        'conseguiu_emitir_certidao_negativa' => false,
        'mensagem' => 'Constam débitos inscritos em dívida ativa.',
    ]]])['pge_sp_cndt'];

    expect($bloco['status'])->toBe('Positiva');
});

test('CND PGE-SP mantém 611 indeterminado e 612 não encontrada', function () {
    $fonte = new PgeSpCndtFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/pge-cnd-611.pdf'],
    ], 'indeterminado')['pge_sp_cndt'];
    $ausente = $fonte->normalizar([
        'code_message' => 'A consulta não retornou dados no site de origem.',
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/pge-cnd-612.pdf'],
    ], 'nao_encontrado')['pge_sp_cndt'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/pge-cnd-611.pdf')
        ->and($ausente['status'])->toBe('NAO_ENCONTRADA')
        ->and($ausente['mensagem'])->toContain('Nenhum registro foi localizado')
        ->and($ausente['comprovante'])->toBe('https://example.test/pge-cnd-612.pdf');
});
