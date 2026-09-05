<?php

use App\Services\Consultas\Fontes\Advocacia\JucespFichaFonte;

/**
 * JUCESP ficha cadastral. Contrato do painel colado em 2026-07-29, sem chamada externa.
 *
 * O teste que mais importa é o do `cutis`: o payload da origem traz COR DA PELE do sócio, que é
 * origem racial (LGPD art. 5º II) e não serve a nada na diligência societária. Dado sensível que
 * não é gravado não precisa de base legal, DPIA nem retenção — então a allowlist tem de segurar.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['jucesp_ficha']);
    config()->set('consultas.govbr.login_cpf', '08403652178');
    config()->set('consultas.govbr.login_senha', 'segredo');
});

/** `data[0]` do exemplo do painel, com um sócio. */
function fichaJucesp(array $extra = [], array $socio = []): array
{
    return ['data' => [array_merge([
        'nome' => 'ACME PARTICIPACOES LTDA',
        'nire' => '35111111111',
        'objeto_social' => 'PORTAIS E PROVEDORES DE CONTEÚDO NA INTERNET',
        'capital' => ['texto' => 'Exemplo', 'moeda' => 'R$', 'valor' => '1.000,00', 'normalizado_valor' => 1000.0],
        'empresa' => [
            'tipo' => 'SOCIEDADE LIMITADA (E.P.P.)',
            'nire' => '11111111111',
            'data_constituicao' => '11/11/2011',
            'inicio_atividades' => '20/03/2011',
            'cnpj' => '12.345.678/9012-34',
            'inscricao_estadual' => '',
        ],
        'endereco' => ['logradouro' => 'Avenida Paulista', 'numero' => '807', 'uf' => 'SP', 'cep' => '01311-915'],
        'ficha_emitida' => true,
        'autenticidade' => '11111111111111111111111111111111',
        'autenticidade_datahora' => '6 de janeiro de 2023 às 11:11:15',
        'normalizado_autenticidade_datahora' => '06/01/2023 11:11:15',
        'participantes' => [[
            'texto' => 'JOSE DA SILVA, brasileiro, branco, RG 111111111, CPF 123.456.789-01…',
            'campos_extraidos' => array_merge([
                'nome' => 'JOSE DA SILVA',
                'endereco' => 'Avenida Paulista, 807. São Paulo. SP. Brasil.',
                'nacionalidade' => 'BRASILEIRA',
                'cpf' => '123.456.789-01',
                'rg_rne' => '111111111',
                'documento' => '111111111',
                'cutis' => 'BRANCA',
                'situacao' => 'SÓCIO E ADMINISTRADOR',
                'assina' => true,
                'participacao' => ['texto' => 'Exemplo', 'moeda' => 'R$', 'valor' => '403,00.', 'normalizado_valor' => 403.0],
            ], $socio),
        ]],
    ], $extra)]];
}

test('é fonte de DADO: usa status_consulta e nunca inventa veredito', function () {
    $bloco = (new JucespFichaFonte)->normalizar(fichaJucesp(), 'sucesso')['jucesp_ficha'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco)->not->toHaveKey('status')
        ->and($bloco)->not->toHaveKey('nada_consta');
});

test('🔴 cutis (origem racial) e o texto bruto NÃO são persistidos', function () {
    // `cutis` é dado sensível do art. 5º II e não serve à diligência societária. `texto` é a
    // cláusula em prosa e reintroduziria o mesmo dado por outro caminho.
    $bloco = (new JucespFichaFonte)->normalizar(fichaJucesp(), 'sucesso')['jucesp_ficha'];
    $serializado = json_encode($bloco, JSON_UNESCAPED_UNICODE);

    expect($bloco['participantes'][0])->not->toHaveKey('cutis')
        ->and($bloco['participantes'][0])->not->toHaveKey('texto')
        // Nem por baixo de outra chave: o bloco inteiro não pode conter a palavra.
        ->and($serializado)->not->toContain('cutis')
        ->and($serializado)->not->toContain('BRANCA')
        ->and($serializado)->not->toContain('brasileiro, branco');
});

test('campo novo que a origem inventar fica de fora (allowlist, não blocklist)', function () {
    $bloco = (new JucespFichaFonte)->normalizar(
        fichaJucesp([], ['religiao' => 'CATOLICA', 'nome_mae' => 'MARIA']),
        'sucesso',
    )['jucesp_ficha'];

    expect($bloco['participantes'][0])->not->toHaveKey('religiao')
        ->and($bloco['participantes'][0])->not->toHaveKey('nome_mae');
});

test('o quadro societário útil é preservado', function () {
    $socio = (new JucespFichaFonte)->normalizar(fichaJucesp(), 'sucesso')['jucesp_ficha']['participantes'][0];

    expect($socio)->toMatchArray([
        'nome' => 'JOSE DA SILVA',
        'cpf' => '123.456.789-01',
        'situacao' => 'SÓCIO E ADMINISTRADOR',
        'assina' => true,
        'nacionalidade' => 'BRASILEIRA',
    ])
        // Participação vem do normalizado: a string da origem chega suja ("403,00.").
        ->and($socio['participacao'])->toBe(['valor' => 403.0, 'moeda' => 'R$']);
});

test('identificadores e dados societários saem separados', function () {
    $bloco = (new JucespFichaFonte)->normalizar(fichaJucesp(), 'sucesso')['jucesp_ficha'];

    expect($bloco['identificadores'])->toMatchArray([
        // NIRE da RAIZ, não o de `empresa` — no exemplo do painel os dois divergem.
        'nire' => '35111111111',
        'nire_empresa' => '11111111111',
        'cnpj' => '12.345.678/9012-34',
    ])
        // `inscricao_estadual` vem string vazia e não deve virar campo.
        ->and($bloco['identificadores'])->not->toHaveKey('inscricao_estadual')
        ->and($bloco['dados']['tipo_societario'])->toBe('SOCIEDADE LIMITADA (E.P.P.)')
        ->and($bloco['dados']['capital'])->toBe(['valor' => 1000.0, 'moeda' => 'R$'])
        ->and($bloco['dados']['total_participantes'])->toBe(1)
        ->and($bloco['documentos']['autenticidade_datahora'])->toBe('06/01/2023 11:11:15');
});

test('exige credencial do solicitante: sem login não roda', function () {
    config()->set('consultas.govbr.login_senha', '');

    expect((new JucespFichaFonte)->pronta())->toBeFalse();

    config()->set('consultas.govbr.login_senha', 'segredo');

    expect((new JucespFichaFonte)->pronta())->toBeTrue()
        ->and((new JucespFichaFonte)->aceitaPessoa())->toBe(['PJ'])
        ->and((new JucespFichaFonte)->slug())->toBe('junta-comercial/sp/ficha');
});

test('gate público continua valendo além da credencial', function () {
    config()->set('advocacia.fontes_publicas_liberadas', []);

    expect((new JucespFichaFonte)->pronta())->toBeFalse();
});

test('params levam o CNPJ do alvo e a credencial do solicitante', function () {
    $params = (new JucespFichaFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '12.345.678/9012-34']);

    expect($params)->toBe([
        'cnpj' => '12345678901234',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ]);
});

test('NIRE tem precedência sobre o CNPJ e vai sozinho', function () {
    // Provado no smoke de 2026-07-29: por CNPJ a origem faz BUSCA (2 entradas, sem ficha); pelo
    // NIRE devolve a ficha completa (1 entrada, 16 participantes, comprovante em PDF).
    $params = (new JucespFichaFonte)->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '02558157000162',
        'nire' => '35.300.158.814',
    ]);

    expect($params)->toBe([
        'nire' => '35300158814',
        'login_cpf' => '08403652178',
        'login_senha' => 'segredo',
    ])
        // Mandar os dois deixaria a origem escolher qual atender.
        ->and($params)->not->toHaveKey('cnpj');
});

test('620 de primeira autorização é estado acionável, não erro', function () {
    $bloco = (new JucespFichaFonte)->normalizar([
        'code_message' => 'É necessário autorizar o acesso no gov.br (https://sso.acesso.gov.br/autorizar)',
    ], 'erro_participante')['jucesp_ficha'];

    expect($bloco['status_consulta'])->toBe('AUTORIZACAO_PENDENTE')
        ->and($bloco['url_autorizacao'])->toBe('https://sso.acesso.gov.br/autorizar');
});

/**
 * Payload REAL do smoke de 2026-07-29 (Telefônica Brasil, `200`, R$ 0,26 — o `0.00001` do painel era
 * placaholder). A credencial de sistema foi ACEITA pela JUCESP (comprovante veio logado, sem `620`),
 * mas a resposta NÃO é a ficha: consultar por CNPJ é uma BUSCA, e a Junta recusa emitir a ficha de
 * empresa "com documentos em fase de cadastramento".
 */
test('resultado de busca sem ficha é INDETERMINADO, não SUCESSO', function () {
    // Cobrar R$ 1,00 e devolver SUCESSO com NIRE + nome seria dizer que entregamos o quadro
    // societário. Não entregamos.
    $bloco = (new JucespFichaFonte)->normalizar([
        'data' => [
            ['nire' => '35300158814', 'nome' => 'TELEFONICA BRASIL S.A.', 'site_receipt' => 'https://x.test/j.html'],
            ['nire' => '35500030081', 'nome' => '0800-BBD', 'site_receipt' => 'https://x.test/j.html'],
        ],
        'site_receipts' => ['https://x.test/j.html'],
    ], 'sucesso')['jucesp_ficha'];

    expect($bloco['status_consulta'])->toBe('INDETERMINADO')
        ->and($bloco['identificadores'])->toBe(['nome' => 'TELEFONICA BRASIL S.A.', 'nire' => '35300158814'])
        ->and($bloco['mensagem'])->toContain('não emitiu a ficha')
        // Nada de quadro societário nem `ficha_emitida: false` inventado.
        ->and($bloco)->not->toHaveKey('participantes')
        ->and($bloco)->not->toHaveKey('documentos')
        // O comprovante é o que mostra a razão da recusa — nunca perder.
        ->and($bloco['comprovante'])->toBe('https://x.test/j.html');
});

test('as demais empresas do resultado da busca não são descartadas', function () {
    // Único caso do vertical em que `data` traz N entradas: ler só a [0] esconderia as outras.
    $bloco = (new JucespFichaFonte)->normalizar([
        'data' => [
            ['nire' => '35300158814', 'nome' => 'TELEFONICA BRASIL S.A.'],
            ['nire' => '35500030081', 'nome' => '0800-BBD'],
        ],
    ], 'sucesso')['jucesp_ficha'];

    expect($bloco['total_encontradas'])->toBe(2)
        ->and($bloco['outras_empresas'])->toBe([['nire' => '35500030081', 'nome' => '0800-BBD']]);
});

test('busca com uma única empresa não inventa lista de outras', function () {
    $bloco = (new JucespFichaFonte)->normalizar([
        'data' => [['nire' => '35300158814', 'nome' => 'ACME LTDA']],
    ], 'sucesso')['jucesp_ficha'];

    expect($bloco)->not->toHaveKey('outras_empresas')
        ->and($bloco)->not->toHaveKey('total_encontradas');
});

test('ficha_emitida só é reportada quando a origem manda a flag', function () {
    // Ausência do campo não é a JUCESP dizendo "não emiti" — o `?? false` original transformava
    // omissão em declaração.
    $comFlag = (new JucespFichaFonte)->normalizar(fichaJucesp(['ficha_emitida' => false]), 'sucesso')['jucesp_ficha'];

    $bruto = fichaJucesp();
    unset($bruto['data'][0]['ficha_emitida']);
    $semFlag = (new JucespFichaFonte)->normalizar($bruto, 'sucesso')['jucesp_ficha'];

    expect($comFlag['documentos']['ficha_emitida'])->toBeFalse()
        ->and($semFlag['documentos'] ?? [])->not->toHaveKey('ficha_emitida')
        // Sem a flag, o resto da ficha continua entregue — a flag não é o que define a entrega.
        ->and($semFlag['status_consulta'])->toBe('SUCESSO')
        ->and($semFlag['participantes'])->toHaveCount(1);
});

test('612 é cadastro não encontrado — nunca regularidade', function () {
    $bloco = (new JucespFichaFonte)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
    ], 'nao_encontrado')['jucesp_ficha'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco)->not->toHaveKey('nada_consta');
});
