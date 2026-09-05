<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjspPrimeiroGrauFonte;
use App\Services\Consultas\Fontes\Advocacia\TjspSegundoGrauFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('as duas consultas do TJSP ficam registradas mas gated ate a validacao publica', function () {
    $registry = app(FonteRegistry::class);
    $chaves = ['tjsp_primeiro_grau', 'tjsp_segundo_grau'];

    foreach ($chaves as $chave) {
        expect($registry->get($chave))->not->toBeNull()
            ->and($registry->get($chave)->pronta())->toBeFalse()
            // Vitrine anuncia PF/PJ; execução fica PJ-only até o smoke PF liberar.
            ->and($registry->get($chave)->aceitaPessoa())->toBe(['PJ']);
    }

    config()->set('advocacia.fontes_publicas_liberadas', $chaves);

    foreach ($chaves as $chave) {
        expect($registry->get($chave)->pronta())->toBeTrue();
    }
});

test('TJSP envia documento + pagina 1 (nunca pagina as demais sozinho)', function () {
    $alvo = ['tipo_pessoa' => 'PJ', 'documento' => '02.558.157/0001-62'];

    expect((new TjspPrimeiroGrauFonte)->params($alvo))->toBe(['cnpj' => '02558157000162', 'pagina' => 1])
        ->and((new TjspSegundoGrauFonte)->params($alvo))->toBe(['cnpj' => '02558157000162', 'pagina' => 1])
        ->and((new TjspPrimeiroGrauFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '111.444.777-35']))
        ->toBe(['cpf' => '11144477735', 'pagina' => 1]);
});

test('TJSP endereca UM processo quando o alvo traz o numero, com a grafia de cada grau', function () {
    // Smoke pago 2026-07-31: `processo` filtra de verdade (1 processo, `paginas: 1`, R$ 0,20) —
    // mas NÃO amplia a janela de 5 movimentações, que é do endpoint. Serve ao monitoramento
    // processo-a-processo (carteira grande, sem paginação e portanto sem omissão), não a uma
    // "consulta profunda", que não existe. Ver docs/produtos/monitoramento-processos/README.md.
    $alvo = [
        'tipo_pessoa' => 'PJ',
        'documento' => '02.558.157/0001-62',
        'processo' => '0041913-62.2006.8.26.0224',
    ];

    expect((new TjspPrimeiroGrauFonte)->params($alvo))
        ->toBe(['cnpj' => '02558157000162', 'pagina' => 1, 'processo' => '00419136220068260224'])
        // 2º grau renomeia o param, mesma divergência de `parte`/`nome_parte`.
        ->and((new TjspSegundoGrauFonte)->params($alvo))
        ->toBe(['cnpj' => '02558157000162', 'pagina' => 1, 'numero_processo' => '00419136220068260224']);

    // Alvo sem o número segue exatamente como antes — o lote normal nunca manda o param.
    expect((new TjspPrimeiroGrauFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '02558157000162']))
        ->not->toHaveKey('processo');
});

test('TJSP implementa o contrato FonteProcessual que o monitoramento consome', function () {
    $primeiro = new TjspPrimeiroGrauFonte;
    $segundo = new TjspSegundoGrauFonte;

    expect($primeiro)->toBeInstanceOf(\App\Services\Consultas\Contracts\FonteProcessual::class)
        // 8 = Justiça Estadual, 26 = São Paulo. É por este segmento que o TribunalRouter
        // resolve o número CNJ até a fonte, sem mapa hardcoded.
        ->and($primeiro->tribunaisAtendidos())->toBe(['8.26'])
        ->and($primeiro->grausAtendidos())->toBe([1])
        ->and($segundo->grausAtendidos())->toBe([2])
        // Provado por smoke pago 2026-07-31 — não é presunção.
        ->and($primeiro->aceitaNumeroProcesso())->toBeTrue();
});

test('movimentacoesDe converte o corpo REAL do e-SAJ para o contrato do monitoramento', function () {
    // Fixture do smoke pago de 2026-07-31 (alvo 02558157000162). Corpo real, não sintético:
    // é a única forma de garantir que a conversão sobrevive ao que a origem manda de verdade.
    $bruto = json_decode(file_get_contents(base_path('tests/Fixtures/Consultas/tjsp_primeiro_grau_p1.json')), true);
    $registro = collect($bruto['data'][0]['processos'])
        ->firstWhere('processo', '0041913-62.2006.8.26.0224');

    $movs = (new TjspPrimeiroGrauFonte)->movimentacoesDe($registro);

    // Teto fixo de 5 medido em 147 processos — nenhum veio com mais nem com menos.
    expect($movs)->toHaveCount(5)
        // dd/mm/aaaa vira ISO. `Carbon::parse` leria 31/07 como inválido e 03/08 como 8 de março;
        // por isso a conversão passa por DataBr::parse.
        ->and($movs[0]['data'])->toBe('2026-07-31')
        ->and($movs[4]['data'])->toBe('2026-07-29')
        // Ordem preservada: da mais nova para a mais antiga, como a origem entrega.
        ->and($movs[0]['texto'])->toStartWith('Certidão de Publicação Expedida')
        ->and($movs[4]['texto'])->toBe('Conclusos para Decisão');
});

test('movimentacoesDe nunca devolve null nem estoura com corpo malformado', function () {
    $fonte = new TjspPrimeiroGrauFonte;

    // A origem já entregou lista de escalares onde se esperava objeto (bug do 2º grau) e campos
    // nulos em massa. Movimentação sem data ou sem texto é descartada, não vira item vazio.
    expect($fonte->movimentacoesDe([]))->toBe([])
        ->and($fonte->movimentacoesDe(['ultimas_movimentacoes' => 'nao e lista']))->toBe([])
        ->and($fonte->movimentacoesDe(['ultimas_movimentacoes' => [
            'string solta',
            ['data' => '31/07/2026'],                    // sem texto
            ['movimento' => 'sem data'],                 // sem data
            ['data' => 'quinta-feira', 'movimento' => 'data ilegivel'],
            ['data' => '30/07/2026', 'movimento' => '  Conclusos para Decisão  '],
        ]]))->toBe([['data' => '2026-07-30', 'texto' => 'Conclusos para Decisão']]);
});

test('TJSP 1º grau normaliza a relacao de processos da pagina 1', function () {
    $res = (new TjspPrimeiroGrauFonte)->normalizar(['data' => [[
        'processos' => [
            [
                'processo' => '1000000-11.2024.8.26.0100',
                'classe' => 'Procedimento Comum Cível',
                'assunto' => 'Rescisão do contrato',
                'area' => 'Cível',
                'foro' => 'Foro Central Cível',
                'vara' => '10ª Vara Cível',
                'juiz' => 'Fulano de Tal',
                'distribuicao' => '12/03/2024 - Sorteio',
                'valor_acao' => 'R$ 50.000,00',
                'reqte' => 'Alguém',
                'reqdo' => 'Empresa X',
                'autor' => null,
                'exectdo' => null,
                'ultimas_movimentacoes' => [['data' => '01/02/2025', 'movimento' => 'Conclusos']],
            ],
        ],
        'pagina_atual' => 1,
        'paginas' => 1,
    ]]], 'sucesso');

    $d = $res['tjsp_primeiro_grau'];

    expect($d['status'])->toBe('Positiva')
        ->and($d['nada_consta'])->toBeFalse()
        ->and($d['total_registros'])->toBe(1)
        ->and($d['tem_mais_paginas'])->toBeFalse()
        ->and($d['registros'][0])->toHaveKey('foro')
        ->and($d['registros'][0]['reqdo'])->toBe('Empresa X')
        // `ultimas_movimentacoes` PASSOU a integrar o resumo em 2026-07-31 (monitoramento de
        // movimentações): são 5 objetos por processo, baratos, e é o que o usuário quer ver no
        // card. As coleções GRANDES seguem fora — `peticoes_diversas` tem ~53 itens por processo
        // e vai para `processos.extras` via PersistenciaProcessos, sem inchar o jsonb da consulta.
        ->and($d['registros'][0])->toHaveKey('ultimas_movimentacoes')
        ->and($d['registros'][0])->not->toHaveKey('peticoes_diversas')
        // O e-SAJ devolve nulo o polo que não se aplica à classe processual; persistir seis nulos
        // por registro (× 25) é ruído puro.
        ->and($d['registros'][0])->not->toHaveKey('autor')
        ->and($d['registros'][0])->not->toHaveKey('exectdo')
        ->and($d['mensagem'])->toBe('Constam 1 processo para este documento.');
});

test('com mais paginas o TJSP diz "pelo menos N" e nao inventa o total do acervo', function () {
    // O e-SAJ devolve 25 por página. Afirmar "25 processos" para quem tem 300 seria pior que
    // não afirmar nada — o card avisa que há continuação e o total fica sendo o desta página.
    $processos = [];
    for ($i = 1; $i <= 25; $i++) {
        $processos[] = ['processo' => "10000{$i}-11.2024.8.26.0100", 'classe' => 'Execução'];
    }

    $d = (new TjspPrimeiroGrauFonte)->normalizar(['data' => [[
        'processos' => $processos,
        'pagina_atual' => 1,
        'paginas' => 12,
    ]]], 'sucesso')['tjsp_primeiro_grau'];

    expect($d['total_registros'])->toBe(25)
        ->and($d['registros'])->toHaveCount(25)
        ->and($d['pagina_atual'])->toBe(1)
        ->and($d['total_paginas'])->toBe(12)
        ->and($d['tem_mais_paginas'])->toBeTrue()
        ->and($d['mensagem'])->toContain('pelo menos 25')
        ->and($d['mensagem'])->toContain('página 1 de 12');
});

test('TJSP 2º grau le lista_processos como NUMEROS soltos, nao objetos', function () {
    // Shape real (smoke 2026-07-28): `lista_processos` é lista de STRINGS e o drill do primeiro
    // processo vem espalhado no mesmo nível do data[0]. O normalizador genérico transformava cada
    // string em registro VAZIO — este teste é o guard dessa regressão.
    $d = (new TjspSegundoGrauFonte)->normalizar(['data' => [[
        'lista_processos' => ['2000000-22.2025.8.26.0000', '2000001-33.2025.8.26.0000'],
        'numero_processo' => '2000000-22.2025.8.26.0000',
        'classe' => 'Apelação Cível',
        'assunto' => 'Contratos bancários',
        'area' => 'Cível',
        'relator' => 'Des. Beltrano',
        'orgao_julgador' => '12ª Câmara de Direito Privado',
        'secao' => 'Direito Privado',
        'origem' => 'Foro Central Cível',
        'valor_acao' => 'R$ 50.000,00',
        'partes' => [['tipo_participacao' => 'Apelante', 'nome_parte' => 'Banco X', 'advogados' => ['Fulano']]],
        'movimentacoes' => [
            ['data' => '01/02/2026', 'descricao' => 'Julgado  '.str_repeat('boilerplate do DJE ', 40)],
            ['data' => '31/01/2026', 'descricao' => 'Conclusos'],
            ['data' => '30/01/2026', 'descricao' => 'Recebido'],
            ['data' => '29/01/2026', 'descricao' => 'Distribuído'],
        ],
        'peticoes' => 'não persistir',
        'pagina_atual' => 2,
        'numero_paginas' => 3,
    ]]], 'sucesso')['tjsp_segundo_grau'];

    expect($d['status'])->toBe('Positiva')
        ->and($d['total_registros'])->toBe(2)
        ->and($d['registros'][0])->toBe(['processo' => '2000000-22.2025.8.26.0000'])
        ->and($d['pagina_atual'])->toBe(2)
        ->and($d['total_paginas'])->toBe(3)
        ->and($d['tem_mais_paginas'])->toBeTrue()
        // Drill: único detalhe disponível sem pagar outra chamada. A chave NÃO promete que é o
        // primeiro da lista — no smoke o drill era um processo de origem, fora de lista_processos.
        ->and($d['processo_detalhado']['relator'])->toBe('Des. Beltrano')
        ->and($d['processo_detalhado']['partes'][0]['nome_parte'])->toBe('Banco X')
        ->and($d['processo_detalhado'])->not->toHaveKey('peticoes')
        // Movimentações: teto de 3 e descrição truncada — o e-SAJ manda ~2 KB de pauta virtual
        // numa única movimentação.
        ->and($d['processo_detalhado']['movimentacoes'])->toHaveCount(3)
        ->and(mb_strlen($d['processo_detalhado']['movimentacoes'][0]['descricao']))->toBe(301)
        ->and($d['processo_detalhado']['movimentacoes'][0]['descricao'])->toStartWith('Julgado boilerplate')
        ->and($d['processo_detalhado']['movimentacoes'][2]['descricao'])->toBe('Recebido');
});

test('sem paginacao na resposta o TJSP assume pagina unica', function () {
    // A doc publica o par pagina_atual/paginas, mas o corpo real pode omitir quando ha uma pagina
    // só. Ausencia não pode virar "há mais páginas" (aviso falso) nem página 0.
    $d = (new TjspPrimeiroGrauFonte)->normalizar(['data' => [[
        'processos' => [['processo' => '1', 'classe' => 'Monitória']],
    ]]], 'sucesso')['tjsp_primeiro_grau'];

    expect($d['pagina_atual'])->toBe(1)
        ->and($d['total_paginas'])->toBe(1)
        ->and($d['tem_mais_paginas'])->toBeFalse();
});

test('TJSP sem processos = nada consta = Negativa (612 e lista vazia)', function () {
    $vazia = (new TjspPrimeiroGrauFonte)->normalizar(['data' => [[
        'processos' => [],
        'paginas' => 0,
    ]]], 'sucesso')['tjsp_primeiro_grau'];

    // 612 em fonte de lista = nenhum registro na origem = Negativa (regra global da base).
    $naoEncontrado = (new TjspSegundoGrauFonte)->normalizar([], 'nao_encontrado')['tjsp_segundo_grau'];

    expect($vazia['status'])->toBe('Negativa')
        ->and($vazia['nada_consta'])->toBeTrue()
        ->and($vazia['total_registros'])->toBe(0)
        ->and($vazia['total_paginas'])->toBe(1)
        ->and($naoEncontrado['status'])->toBe('Negativa')
        ->and($naoEncontrado['nada_consta'])->toBeTrue()
        ->and($naoEncontrado['total_registros'])->toBe(0);
});

test('611 no TJSP e INDETERMINADO, nunca ausencia de processo', function () {
    $d = (new TjspPrimeiroGrauFonte)->normalizar([
        'code_message' => 'Dados insuficientes na origem',
        'errors' => ['O tribunal não retornou a relação'],
    ], 'indeterminado')['tjsp_primeiro_grau'];

    expect($d['status'])->toBe('INDETERMINADO')
        ->and($d)->not->toHaveKey('nada_consta')
        ->and($d['mensagem'])->toContain('não retornou a relação');
});
