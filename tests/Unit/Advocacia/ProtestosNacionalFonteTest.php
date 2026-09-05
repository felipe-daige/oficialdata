<?php

use App\Services\Consultas\Fontes\Advocacia\ProtestosFonte;

/**
 * Protestos IEPTB nacional pela Direct Data (`GET /api/ProtestosOnline`).
 *
 * ✅ **Payloads CONFERIDOS contra a resposta real** (smoke pago 2026-08-27, 2 chamadas: 1 alvo com
 * 4 títulos em 3 municípios e 1 alvo limpo). Nomes de campo, formato de data (`dd/mm/aaaa`) e valor
 * já formatado em `R$` são os que a origem devolve. Ledger: docs/provedores/directdata/smokes.md.
 */
beforeEach(function () {
    config()->set('consultas.directdata_ativo', true);
    config()->set('consultas.providers.directdata.token', 'tok-test');
    config()->set('advocacia.fontes_publicas_liberadas', ['protestos']);
});

function retornoProtestos(array $override = []): array
{
    return ['retorno' => array_merge([
        'documentoConsultado' => '19131243000197',
        'constamProtestos' => true,
        'numeroTotalProtestos' => 3,
        'valorTotalProtestos' => 'R$ 15.400,00',
        'observacoes' => null,
        'protestos' => [[
            'estado' => 'SP',
            'numeroTotalProtestosUF' => 2,
            'valorTotalProtestosEstado' => 'R$ 10.400,00',
            'cartorios' => [[
                'codigoCidade' => '7107',
                'cidade' => 'SAO PAULO',
                'numeroProtestos' => 2,
                'valorTotalProtestosCartorio' => 'R$ 10.400,00',
                // Formato REAL medido no smoke: data `dd/mm/aaaa` e valor já formatado em `R$`.
                // `documento` é o documento do ALVO repetido, não o número do título — por isso a
                // fonte o descarta em vez de repetir o mesmo CNPJ em toda linha do card.
                'titulos' => [
                    ['dataProtesto' => '12/03/2025', 'valorProtestado' => 'R$ 8.000,00', 'documento' => '19.131.243/0001-97'],
                    ['dataProtesto' => '01/07/2025', 'valorProtestado' => 'R$ 2.400,00', 'documento' => '19.131.243/0001-97'],
                ],
            ]],
        ], [
            'estado' => 'MG',
            'numeroTotalProtestosUF' => 1,
            'valorTotalProtestosEstado' => 'R$ 5.000,00',
            'cartorios' => [[
                'codigoCidade' => '4123',
                'cidade' => 'BELO HORIZONTE',
                'numeroProtestos' => 1,
                'valorTotalProtestosCartorio' => 'R$ 5.000,00',
                'titulos' => [
                    ['dataProtesto' => '20/11/2024', 'valorProtestado' => 'R$ 5.000,00', 'documento' => '19.131.243/0001-97'],
                ],
            ]],
        ]],
    ], $override)];
}

test('protestos: o slug é o da Direct Data e o documento vai sem máscara no param MAIÚSCULO', function () {
    $fonte = new ProtestosFonte;

    expect($fonte->slug())->toBe('ProtestosOnline')
        ->and($fonte->provider())->toBe('directdata')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '19.131.243/0001-97']))
        ->toBe(['CNPJ' => '19131243000197'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['CPF' => '52998224725']);
});

test('protestos: os três níveis (UF → cartório → título) viram uma linha por TÍTULO', function () {
    $bloco = (new ProtestosFonte)->normalizar(retornoProtestos())['protestos'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['nada_consta'])->toBeFalse()
        ->and($bloco['total_titulos'])->toBe(3)
        ->and($bloco['valor_total'])->toBe('R$ 15.400,00')
        ->and($bloco['registros'])->toHaveCount(3);

    // O título sobe carregando de ONDE veio: sem isso o cliente vê data e valor sem saber em que
    // cartório protestar a penhora ou pedir a certidão.
    // `codigo_ibge` fica no jsonb mas NÃO tem rótulo no presenter: casa município sem depender de
    // grafia, e na linha do card seria número mudo. `documento` do título não entra — repetiria o
    // CNPJ do próprio alvo em toda linha.
    expect($bloco['registros'][0])->toBe([
        'uf' => 'SP',
        'cidade' => 'SAO PAULO',
        'codigo_ibge' => '7107',
        'data_protesto' => '12/03/2025',
        'valor_protestado' => 'R$ 8.000,00',
    ]);
    expect($bloco['registros'][2]['uf'])->toBe('MG');

    expect($bloco['resumo_por_uf'])->toBe([
        ['uf' => 'SP', 'quantidade' => 2, 'valor' => 'R$ 10.400,00'],
        ['uf' => 'MG', 'quantidade' => 1, 'valor' => 'R$ 5.000,00'],
    ]);
});

test('protestos: cartório SEM titulos[] ainda vira linha — o achado é o cartório', function () {
    $bloco = (new ProtestosFonte)->normalizar(retornoProtestos([
        'numeroTotalProtestos' => 4,
        'protestos' => [[
            'estado' => 'RS',
            'numeroTotalProtestosUF' => 4,
            'valorTotalProtestosEstado' => 'R$ 900,00',
            'cartorios' => [[
                'codigoCidade' => '8801',
                'cidade' => 'PORTO ALEGRE',
                'numeroProtestos' => 4,
                'valorTotalProtestosCartorio' => 'R$ 900,00',
                'titulos' => [],
            ]],
        ]],
    ]))['protestos'];

    expect($bloco['status'])->toBe('Positiva')
        ->and($bloco['registros'])->toBe([[
            'uf' => 'RS',
            'cidade' => 'PORTO ALEGRE',
            'codigo_ibge' => '8801',
            'quantidade' => 4,
            'valor' => 'R$ 900,00',
        ]]);
});

test('protestos: constamProtestos=false é NADA CONSTA', function () {
    $bloco = (new ProtestosFonte)->normalizar(retornoProtestos([
        'constamProtestos' => false,
        'numeroTotalProtestos' => 0,
        'valorTotalProtestos' => 'R$ 0,00',
        'protestos' => [],
    ]))['protestos'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_titulos'])->toBe(0)
        ->and($bloco['registros'])->toBe([]);
});

test('protestos: o "false" em TEXTO é nada consta — `(bool)` acusaria quem a origem inocentou', function () {
    // 🔴 O envelope da Direct Data é frouxamente tipado: os campos numéricos vizinhos chegam como
    // string, e por isso a fonte inteira os lê com `is_numeric`. `(bool) "false" === true`, então
    // um alvo LIMPO saía `Positiva`, com badge vermelho e "Constam 0 título(s) protestado(s)" —
    // acusação de protesto contra quem a origem disse não ter. As irmãs do mesmo provedor
    // (`ObitoFonte`, `ObitoParentescosFonte`) já liam com `filter_var`.
    foreach (['false', false, 0, '0'] as $limpo) {
        $bloco = (new ProtestosFonte)->normalizar(retornoProtestos([
            'constamProtestos' => $limpo,
            'numeroTotalProtestos' => 0,
            'protestos' => [],
        ]))['protestos'];

        expect($bloco['status'])->toBe('Negativa')
            ->and($bloco['nada_consta'])->toBeTrue();
    }

    // E o caminho positivo continua positivo, venha como texto ou como booleano.
    foreach (['true', true, 1, '1'] as $sujo) {
        expect((new ProtestosFonte)->normalizar(retornoProtestos([
            'constamProtestos' => $sujo,
        ]))['protestos']['status'])->toBe('Positiva');
    }
});

test('protestos: relação AUSENTE no 200 não é relação vazia — vira INDETERMINADO', function () {
    // Sem `constamProtestos`, sem `numeroTotalProtestos` e sem `protestos`, a origem NÃO disse que
    // o alvo está limpo. Acusar "Negativa" aqui é vender nada consta sobre silêncio.
    $bloco = (new ProtestosFonte)->normalizar([
        'retorno' => ['documentoConsultado' => '19131243000197'],
    ])['protestos'];

    expect($bloco['status'])->toBe('INDETERMINADO')
        ->and($bloco)->not->toHaveKey('nada_consta');
});

test('protestos: nada consta chega como 200 com constamProtestos=false — foi o que a origem fez', function () {
    // 🔴 Medido em 2026-08-27 (CPF limpo): a origem NÃO usa `404` para nada consta, devolve `200`
    // com o veredito no corpo, `numeroTotalProtestos: 0` e `protestos: []`. O ramo `404` do
    // provider segue existindo para as outras APIs da Direct Data, não para esta.
    $bloco = (new ProtestosFonte)->normalizar([
        'metaDados' => ['mensagem' => 'Sucesso', 'urlComprovante' => null],
        'retorno' => [
            'documentoConsultado' => '084.036.521-78',
            'constamProtestos' => false,
            'numeroTotalProtestos' => 0,
            'valorTotalProtestos' => 'R$ 0,00',
            'observacoes' => 'Nao constam protestos',
            'protestos' => [],
        ],
    ])['protestos'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue()
        ->and($bloco['total_titulos'])->toBe(0)
        ->and($bloco['observacoes'])->toBe('Nao constam protestos');
});

test('protestos: 404 do provedor é nada consta, não falha', function () {
    $bloco = (new ProtestosFonte)->normalizar(
        ['metaDados' => ['mensagem' => 'Não encontrado']],
        'nao_encontrado',
    )['protestos'];

    expect($bloco['status'])->toBe('Negativa')
        ->and($bloco['nada_consta'])->toBeTrue();
});

test('protestos: 503 é manutenção da origem — INDISPONÍVEL, sem acusar ninguém', function () {
    $bloco = (new ProtestosFonte)->normalizar(
        ['metaDados' => ['mensagem' => 'Consulta em Manutenção']],
        'indeterminado',
    )['protestos'];

    expect($bloco['status'])->toBe('INDISPONIVEL');
});

test('protestos: a relação é limitada — devedor contumaz não vira megabyte de jsonb', function () {
    $titulos = array_fill(0, 250, [
        'dataProtesto' => '01/01/2025', 'valorProtestado' => 'R$ 10,00', 'documento' => 'X',
    ]);

    $bloco = (new ProtestosFonte)->normalizar(retornoProtestos([
        'numeroTotalProtestos' => 250,
        'protestos' => [[
            'estado' => 'SP',
            'cartorios' => [['cidade' => 'SAO PAULO', 'titulos' => $titulos]],
        ]],
    ]))['protestos'];

    // O total REAL não é truncado: quem vem da origem continua no veredito.
    expect($bloco['registros'])->toHaveCount(200)
        ->and($bloco['total_titulos'])->toBe(250);
});

test('protestos: sem gate ligado a fonte não está pronta', function () {
    config()->set('consultas.directdata_ativo', false);
    expect((new ProtestosFonte)->pronta())->toBeFalse();

    config()->set('consultas.directdata_ativo', true);
    config()->set('advocacia.fontes_publicas_liberadas', []);
    expect((new ProtestosFonte)->pronta())->toBeFalse();
});

/**
 * 🔴 REGRESSÃO do sinal invertido do lote 372, que reapareceu na estreia da Direct Data.
 *
 * O comprovante sintético do `ProcessarConsultaJob` só nasce para quem declara
 * `FonteSemComprovanteDaOrigem` **e** grava `status_consulta`. A `ProtestosFonte` foi ao ar sem os
 * dois: no lote 400 (2026-08-27), o alvo com 4 protestos e R$ 30.841,31 ficou **sem documento
 * nenhum**, enquanto o alvo limpo ganhou PDF pela evidência de "nada consta". Quanto mais a consulta
 * entregava, menos papel sobrava — exatamente o defeito que o contrato existe para impedir.
 */
test('protestos: declara que a origem não emite documento, e grava status_consulta nos dois desfechos', function () {
    $fonte = new ProtestosFonte;

    expect($fonte)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem::class)
        // Sem estas chaves em `registros[]` a tabela do comprovante sairia vazia.
        ->and(array_keys($fonte->colunasComprovante()))
        ->toContain('cidade', 'data_protesto', 'valor_protestado');

    // ACHOU: é o caso que ficava sem papel.
    expect($fonte->normalizar(retornoProtestos())['protestos']['status_consulta'])->toBe('SUCESSO');

    // Nada consta pelo corpo (o que a origem realmente faz) e pelo HTTP (ramo do provider).
    expect($fonte->normalizar(retornoProtestos([
        'constamProtestos' => false, 'numeroTotalProtestos' => 0, 'protestos' => [],
    ]))['protestos']['status_consulta'])->toBe('SUCESSO');
    expect($fonte->normalizar(['metaDados' => []], 'nao_encontrado')['protestos']['status_consulta'])
        ->toBe('NAO_ENCONTRADO');

    // Manutenção na origem não é desfecho de consulta — não gera comprovante de coisa nenhuma.
    expect($fonte->normalizar(['metaDados' => []], 'indeterminado')['protestos']['status_consulta'])
        ->toBe('INDISPONIVEL');
});
