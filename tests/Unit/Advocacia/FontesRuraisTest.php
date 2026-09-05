<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\CafirImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\CarImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\NirfImovelFonte;
use App\Services\Consultas\Fontes\Advocacia\SncrCcirFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.fontes_pf_liberadas', []);
});

test('as quatro fontes rurais estao registradas e nascem gated', function () {
    $registry = app(FonteRegistry::class);

    $esperado = [
        'sncr_ccir' => ['sncr/ccir', SncrCcirFonte::class],
        'cafir_imovel' => ['receita-federal/cafir', CafirImovelFonte::class],
        'nirf_imovel' => ['receita-federal/nirf', NirfImovelFonte::class],
        'car_imovel' => ['car/imovel', CarImovelFonte::class],
    ];

    foreach ($esperado as $chave => [$slug, $classe]) {
        $fonte = $registry->get($chave);
        expect($fonte)->toBeInstanceOf($classe)
            ->and($fonte->slug())->toBe($slug)
            ->and($fonte->pronta())->toBeFalse();
    }
});

test('CCIR exige o trio do imovel, nao so o titular', function () {
    $fonte = new SncrCcirFonte;

    // Regressão do 606 FATURADO (R$ 0,26) de 2026-07-28: a doc pública diz que todo param é
    // opcional, mas a origem exige codigo_imovel + uf_sede + municipio_sede. Sem o guard local,
    // cada consulta incompleta viraria uma cobrança sem resultado.
    expect($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('código do imóvel');

    // E o TITULAR também é obrigatório na origem — smoke de 2026-07-30 mandou o trio completo sem
    // documento e levou `606: "Um dos parâmetros deve ser informado: 'cpf_titular' ou
    // 'cnpj_titular'"` (R$ 0,26). Em produção o alvo sempre tem documento; o guard é defesa e
    // mensagem honesta.
    expect($fonte->aplicavelPara([
        'documento' => '',
        'codigo_imovel' => '4330202739290',
        'uf_sede' => 'MG',
        'municipio_sede' => 'Caparaó',
    ]))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('titular');

    $alvo = [
        'documento' => '11222333000181',
        'codigo_imovel' => '123.456.789012-3',
        'uf_sede' => 'mt',
        'municipio_sede' => 'Sorriso',
        // Rótulo da RFB, como o cadastro gratuito o entrega ao alvo (o job injeta a chave depois
        // da fonte `cadastro`). O prefixo numérico aparece em parte das origens e é aparado.
        'natureza_juridica' => '2054 - Sociedade Anônima Fechada',
    ];

    expect($fonte->aplicavelPara($alvo))->toBeTrue()
        ->and($fonte->params($alvo))->toBe([
            'codigo_imovel' => '123.456.789012-3',
            'uf_sede' => 'MT',
            'municipio_sede' => 'Sorriso',
            'cnpj_titular' => '11222333000181',
            // 🔴 Não é "PF ou PJ": é a natureza jurídica da Receita, escrita como o SNCR a publica.
            // Medido em 2026-08-31 — `Pessoa Jurídica` levou `612` FATURADO ("não está disponível
            // no site") e `Sociedade Anônima Fechada` levou `200`.
            'natureza_juridica' => 'Sociedade Anônima Fechada',
        ]);

    // PJ sem a natureza no alvo é `606` FATURADO na origem: a fonte recusa antes de chamar.
    $semNatureza = $alvo;
    unset($semNatureza['natureza_juridica']);
    expect($fonte->aplicavelPara($semNatureza))->toBeFalse()
        ->and($fonte->motivoIndisponivel($semNatureza))->toContain('natureza jurídica');

    // PF não depende do cadastro: a origem tem UMA opção para pessoa física, e é esta.
    $pf = ['documento' => '529.982.247-25'] + $semNatureza;
    expect($fonte->params($pf)['cpf_titular'])->toBe('52998224725')
        ->and($fonte->params($pf)['natureza_juridica'])->toBe('Produtor Rural (Pessoa Física)')
        ->and($fonte->aplicavelPara($pf))->toBeTrue();

    expect(config('advocacia.requisitos_alvo.sncr_ccir'))
        ->toBe(['codigo_imovel', 'uf_sede', 'municipio_sede']);
});

test('CCIR nao traduz situacao do certificado em veredito de regularidade', function () {
    $bloco = (new SncrCcirFonte)->normalizar([
        'data' => [[
            'dados_imovel_rural' => ['codigo_imovel' => '123.456.789012-3', 'area_total' => '40,0'],
            'dados_titulares' => [['nome' => 'FULANO', 'cpf_cnpj' => '529.982.247-25']],
            'situacao_ccir' => 'EMITIDO',
            'siuacao_pagamento' => 'PAGO',
            'boleto_pdf' => 'https://exemplo/boleto.pdf',
            'numero_autenticidade' => '14350.11990.14319.02324',
        ]],
        'header' => ['requested_at' => '2026-07-28T10:00:00Z'],
    ])['sncr_ccir'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['numero_autenticidade'])->toBe('14350.11990.14319.02324')
        ->and($bloco['dados']['situacao_ccir'])->toBe('EMITIDO')
        // A doc pública grafa `siuacao_pagamento` (typo da origem); aceitamos as duas formas.
        ->and($bloco['dados']['situacao_pagamento'])->toBe('PAGO')
        // Achatado: é assim que o `ResultadoDetalhePresenter` lê fonte de dado. Aninhar de novo
        // devolveria o card de duas linhas do lote 459.
        ->and($bloco['dados']['area_total_ha'])->toBe('40,0')
        ->and($bloco['documentos']['boleto_pdf'])->toBe('https://exemplo/boleto.pdf')
        ->and($bloco)->not->toHaveKey('status');
});

test('CCIR desmancha o paredao de matriculas e recorta o que o PDF derramou', function () {
    // Shape REAL medido em 2026-08-31 (Fazenda Sonora Estancia, R$ 0,26): o extrator entrega as
    // colunas do certificado como strings paralelas, e derrama a página inteira em `nacionalidade`
    // e `numero_autenticidade`.
    $bloco = (new SncrCcirFonte)->normalizar([
        'data' => [[
            'dados_imovel_rural' => [
                'codigo_imovel' => '908.070.000.175-6',
                'denominacao_imovel' => 'Fazenda Sonora Estancia',
                'matricula_transcricao' => '4971 4847 515',
                'uf_municipio_cartorio' => 'MS/SONORA MS/SONORA MS/SONORA',
                'cns_oficio' => '61606 61606 61606',
                'data_registro' => '17/11/2022 22/03/2022 24/07/2012',
                'registro' => '- - R-0',
                'livro_ficha' => '2 2 2',
                'area' => '6,5355 201,1542 1.195,3791',
            ],
            'dados_declarante' => [
                'nome' => 'RIO CORRENTE AGRICOLA S/A',
                'cpf_cnpj' => '14.972.350/0001-24',
                'nacionalidade' => 'BRASILEIRA DATA DE LANÇAMENTO NÚMERO DO CCIR 78114270267 …',
                'total_pessoas_relacionadas_imovel' => '1 VALOR TOTAL *** QUITADO ***',
            ],
            'numero_autenticidade' => '14350.11990.14319.02324 COMPLEMENTAR - PÁG.: 2 / 2 ÁREA',
        ]],
        'header' => ['requested_at' => '2026-08-31T08:52:00Z'],
    ])['sncr_ccir'];

    expect($bloco['dados']['registros'])->toHaveCount(3)
        ->and($bloco['dados']['registros'][2])->toBe([
            'matricula' => '515',
            'cartorio_uf_municipio' => 'MS/SONORA',
            'cns_oficio' => '61606',
            'data_registro' => '24/07/2012',
            'registro' => 'R-0',
            'livro_ficha' => '2',
            'area' => '1.195,3791',
        ])
        // 🔴 O rodapé do INCRA não entra no card do cliente, e campo NOMEADO não afirma o que não é.
        ->and($bloco['dados']['declarante_nome'])->toBe('RIO CORRENTE AGRICOLA S/A')
        ->and($bloco['dados']['total_pessoas_relacionadas'])->toBe('1')
        ->and($bloco['identificadores']['numero_autenticidade'])->toBe('14350.11990.14319.02324');
});

test('CCIR nao alinha colunas de tamanhos diferentes — inventar registro e pior que o paredao', function () {
    $bloco = (new SncrCcirFonte)->normalizar([
        'data' => [[
            'dados_imovel_rural' => [
                'codigo_imovel' => '908.070.000.175-6',
                // Duas matrículas, três áreas: casar assim ligaria a matrícula de um registro à
                // área de outro. A fonte desiste e devolve as colunas como vieram.
                'matricula_transcricao' => '4971 4847',
                'area' => '6,5355 201,1542 1.195,3791',
            ],
        ]],
        'header' => ['requested_at' => '2026-08-31T08:52:00Z'],
    ])['sncr_ccir'];

    expect($bloco['dados'])->not->toHaveKey('registros');
});

test('CAFIR exige CIB e nao chama sem ele', function () {
    $fonte = new CafirImovelFonte;

    expect($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('CIB')
        ->and($fonte->params(['cib' => '1.234.567-8'])['cib'])->toBe('12345678')
        ->and(config('advocacia.requisitos_alvo.cafir_imovel'))->toBe(['cib']);
});

test('CAR preserva a grafia do numero e exige o CAR', function () {
    $fonte = new CarImovelFonte;

    expect($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        // Hífens fazem parte do número do CAR — não podem ser removidos como no SQL.
        ->and($fonte->params(['car' => 'SP-3550308-ABCD1234'])['car'])->toBe('SP-3550308-ABCD1234')
        ->and(config('advocacia.requisitos_alvo.car_imovel'))->toBe(['car']);
});

test('NIRF prefere o NIRF ao CIB e traduz negativa em veredito', function () {
    $fonte = new NirfImovelFonte;

    expect($fonte->params(['nirf' => '1234567-8', 'cib' => '999']))->toBe(['nirf' => '12345678']);
    expect($fonte->params(['cib' => '999']))->toBe(['cib' => '999']);

    $bloco = $fonte->normalizar([
        'data' => [[
            'negativa' => true,
            'nirf' => '1234567-8',
            'normalizado_nirf' => '12345678',
            'nome_imovel' => 'FAZENDA TESTE',
            'nome' => 'FULANO',
            'normalizado_cpf' => '52998224725',
            'validade_data' => '30/01/2027',
            'normalizado_validade_data' => '2027-01-30',
            'consulta_comprovante' => 'https://exemplo/certidao.pdf',
        ]],
    ])['nirf_imovel'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['valida_ate'])->toBe('2027-01-30')
        ->and($bloco['comprovante'])->toBe('https://exemplo/certidao.pdf');
});

test('NIRF sem o campo negativa fica indeterminado, nunca positiva', function () {
    $bloco = (new NirfImovelFonte)->normalizar([
        'data' => [['nirf' => '12345678', 'nome_imovel' => 'FAZENDA TESTE']],
    ])['nirf_imovel'];

    expect($bloco['status'])->toBe('INDETERMINADO');
});

/**
 * O `620` do NIRF não é o `620` do GOV.BR: esta fonte não tem credencial de solicitante. É a Receita
 * recusando emitir — smoke de 2026-07-30: *"As informações disponíveis na Receita Federal sobre o
 * contribuinte 2.516.372-8 são insuficientes para emitir a certidão pela Internet"*, R$ 0,26
 * BILLABLE. Antes do override o card caía no diagnóstico GLOBAL do 620 ("falta autorização prévia no
 * portal do órgão") — orientação que ninguém consegue seguir aqui, porque esta fonte não tem portal
 * de autorização. O card aparecia; o texto é que mentia.
 */
test('NIRF: recusa da Receita vira INDETERMINADO com a mensagem original, nunca bloco vazio', function () {
    $bloco = (new NirfImovelFonte)->normalizar([
        'code' => 620,
        'code_message' => 'O site ou aplicativo de origem emitiu um erro que provavelmente não mudará em breve para esta consulta.',
        'errors' => ['As informações disponíveis na Receita Federal sobre o contribuinte 2.516.372-8 são insuficientes para emitir a certidão pela Internet.'],
        'data' => [],
    ], 'erro_participante');

    expect($bloco)->toHaveKey('nirf_imovel')
        ->and($bloco['nirf_imovel']['status'])->toBe('INDETERMINADO')
        ->and($bloco['nirf_imovel']['mensagem'])->toContain('insuficientes para emitir a certidão')
        // Recusa da origem NUNCA é veredito de irregularidade.
        ->and($bloco['nirf_imovel']['status'])->not->toBe('Positiva');
});
