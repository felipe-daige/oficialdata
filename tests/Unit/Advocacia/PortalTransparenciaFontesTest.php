<?php

use App\Services\Consultas\Fontes\Advocacia\CeafFonte;
use App\Services\Consultas\Fontes\Advocacia\CepimFonte;
use App\Services\Consultas\Fontes\Advocacia\LenienciaFonte;

/**
 * 🔴 Este arquivo descreve o ramo **revenda InfoSimples** das fontes de sanção da CGU — o shape
 * aninhado (`data[0].impedimentos[]`) que `RelacaoSancaoCgu`/`SancaoPortalTransparencia` normalizam.
 *
 * O flip `CONSULTAS_{CEPIM,LENIENCIA,…}_PROVIDER=portal_transparencia` do `.env` de PRODUÇÃO chega
 * ao contêiner de teste (o `.env` é montado para boot, e a env real vence o Dotenv). Sem fixar o
 * provider aqui, `relacaoNoTopo()` passa a valer, a mesma fixture de 2 impedimentos vira 1 registro
 * e o arquivo inteiro fica vermelho por causa de um toggle operacional — não de regressão. Medido
 * em 2026-09-04: `total_registros` 2 no ramo revenda, 1 no nativo.
 *
 * O ramo nativo tem casa própria: `tests/Feature/Consultas/PortalTransparenciaProviderTest.php` e
 * `tests/Unit/Consultas/PortalTransparenciaTradutorTest.php`.
 */
beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.fontes_pf_liberadas', []);

    // `ceaf` entrou nesta lista em 2026-09-05 — mesma razão das outras 4 (ver docblock acima).
    foreach (['ceis', 'cnep', 'cepim', 'leniencia', 'ceaf'] as $fonte) {
        config()->set("consultas.{$fonte}_provider", 'infosimples');
    }
});

dataset('fontes_portal_transparencia', [
    'CEPIM' => [CepimFonte::class, 'cepim', 'portal-transparencia/cepim'],
    'Leniência' => [LenienciaFonte::class, 'leniencia', 'portal-transparencia/leniencia'],
    'CEAF' => [CeafFonte::class, 'ceaf', 'portal-transparencia/ceaf'],
]);

test('fonte nova do Portal da Transparência nasce em manutenção', function (string $classe, string $chave, string $slug) {
    $fonte = new $classe;

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->chave())->toBe($chave)
        ->and($fonte->slug())->toBe($slug);
})->with('fontes_portal_transparencia');

test('gate liberado destrava a fonte', function (string $classe, string $chave) {
    config()->set('advocacia.fontes_publicas_liberadas', [$chave]);

    expect((new $classe)->pronta())->toBeTrue();
})->with('fontes_portal_transparencia');

test('CEPIM e leniência são PJ, CEAF é PF — fixo, independente do gate de PF', function () {
    // `fontes_pf_liberadas` cheio NÃO deve mexer em nada: o tipo aqui é da base, não do gate.
    config()->set('advocacia.fontes_pf_liberadas', ['cepim', 'leniencia', 'ceaf']);

    expect((new CepimFonte)->aceitaPessoa())->toBe(['PJ'])
        ->and((new LenienciaFonte)->aceitaPessoa())->toBe(['PJ'])
        ->and((new CeafFonte)->aceitaPessoa())->toBe(['PF']);
});

test('params levam somente o documento, na chave do tipo de pessoa', function () {
    expect((new CepimFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and((new LenienciaFonte)->params(['tipo_pessoa' => 'PJ', 'documento' => '11111111111111']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and((new CeafFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('lista com apontamentos vira Positiva com os registros preservados', function () {
    $resultado = (new CepimFonte)->normalizar([
        'data' => [[
            'impedimentos' => [
                ['orgao' => 'Ministério da Saúde', 'motivo' => 'Prestação de contas', 'data' => '10/02/2024'],
                ['orgao' => 'FNDE', 'motivo' => 'Convênio irregular', 'data' => '03/08/2023'],
            ],
        ]],
        'site_receipts' => ['https://example.test/cepim.html'],
    ], 'sucesso')['cepim'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['nada_consta'])->toBeFalse()
        ->and($resultado['total_registros'])->toBe(2)
        // camposResumo() vazio de propósito: sem contrato do painel, filtrar por grafia
        // adivinhada zeraria cada registro. O registro chega inteiro.
        ->and($resultado['registros'][0]['orgao'])->toBe('Ministério da Saúde')
        ->and($resultado['registros'][1]['motivo'])->toBe('Convênio irregular')
        ->and($resultado['comprovante'])->toBe('https://example.test/cepim.html');
});

/**
 * Payload REAL do smoke pago de 2026-07-29 (`portal-transparencia/leniencia`, Novonor/ex-Odebrecht,
 * `200` R$ 0,24 billable). O `data[0]` É o registro da sanção: quem sancionou, por quê e o convênio
 * ficam no nível de cima e `sancoes` é só a etiqueta do tipo. Sem o merge de
 * `Concerns\SancaoPortalTransparencia`, o cliente paga R$ 1,00 e vê apenas a etiqueta.
 */
test('o contexto da sanção do data[0] entra em cada registro', function () {
    $resultado = (new LenienciaFonte)->normalizar([
        'data' => [[
            'cnpj' => '05.144.757/0001-72',
            'nome' => 'NOVONOR S.A - EM RECUPERACAO JUDICIAL',
            'orgao_sancionador' => 'Controladoria-Geral da União',
            'motivo' => 'Lei 12.846/2013',
            'convenio' => '-',
            'uf' => 'BA',
            'sancoes' => ['3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013'],
        ]],
    ], 'sucesso')['leniencia'];

    expect($resultado['status'])->toBe('Positiva')
        ->and($resultado['total_registros'])->toBe(1)
        ->and($resultado['nome'])->toBe('NOVONOR S.A - EM RECUPERACAO JUDICIAL')
        ->and($resultado['registros'][0])->toMatchArray([
            'descricao' => '3 - ACORDO DE LENIÊNCIA – LEI 12.846/2013',
            'orgao_sancionador' => 'Controladoria-Geral da União',
            'motivo' => 'Lei 12.846/2013',
            'convenio' => '-',
            'uf' => 'BA',
        ]);
});

test('o campo do próprio registro vence o contexto do data[0]', function () {
    // Se a origem passar a detalhar por registro, o valor específico é o que vale.
    $resultado = (new CepimFonte)->normalizar([
        'data' => [[
            'orgao_sancionador' => 'CGU',
            'sancoes' => [['descricao' => 'Impedimento', 'orgao_sancionador' => 'FNDE']],
        ]],
    ], 'sucesso')['cepim'];

    expect($resultado['registros'][0]['orgao_sancionador'])->toBe('FNDE');
});

test('o contexto da sanção não é carimbado em Negativa nem em INDETERMINADO', function () {
    // Negativa não tem registro onde carimbar; no INDETERMINADO a origem não respondeu a relação,
    // e acrescentar contexto ali sugeriria conteúdo inexistente.
    $negativa = (new LenienciaFonte)->normalizar([
        'data' => [['orgao_sancionador' => 'CGU', 'sancoes' => []]],
    ], 'sucesso')['leniencia'];

    $indeterminado = (new LenienciaFonte)->normalizar([
        'data' => [['orgao_sancionador' => 'CGU']],
    ], 'sucesso')['leniencia'];

    expect($negativa['status'])->toBe('Negativa')
        ->and($negativa['registros'])->toBe([])
        ->and($indeterminado['status'])->toBe('INDETERMINADO')
        ->and($indeterminado)->not->toHaveKey('registros');
});

test('a chave da lista é hedge — qualquer candidata do endpoint resolve', function () {
    $acordos = (new LenienciaFonte)->normalizar([
        'data' => [['acordos' => [['empresa' => 'ACME', 'situacao' => 'Em vigor']]]],
    ], 'sucesso')['leniencia'];

    $registros = (new LenienciaFonte)->normalizar([
        'data' => [['registros' => [['empresa' => 'ACME', 'situacao' => 'Em vigor']]]],
    ], 'sucesso')['leniencia'];

    expect($acordos['total_registros'])->toBe(1)
        ->and($registros['total_registros'])->toBe(1)
        ->and($acordos['registros'])->toBe($registros['registros']);
});

test('lista vazia no 200 vira Negativa', function () {
    $resultado = (new CeafFonte)->normalizar([
        'data' => [['expulsoes' => []]],
    ], 'sucesso')['ceaf'];

    expect($resultado)->toMatchArray([
        'status' => 'Negativa',
        'nada_consta' => true,
        'total_registros' => 0,
        'registros' => [],
    ]);
});

test('611 fica INDETERMINADO e preserva a mensagem da origem', function (string $classe, string $chave) {
    $resultado = (new $classe)->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['A consulta não pôde ser concluída na origem.'],
        'site_receipts' => ['https://example.test/611.html'],
    ], 'indeterminado')[$chave];

    expect($resultado['status'])->toBe('INDETERMINADO')
        ->and($resultado['mensagem'])->toContain('não pôde ser concluída')
        ->and($resultado['comprovante'])->toBe('https://example.test/611.html');
})->with('fontes_portal_transparencia');

test('612 em fonte de lista é nada consta, e guarda o print como evidência', function (string $classe, string $chave) {
    $resultado = (new $classe)->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/612.html'],
    ], 'nao_encontrado')[$chave];

    expect($resultado)->toMatchArray([
        'status' => 'Negativa',
        'nada_consta' => true,
        'total_registros' => 0,
        'registros' => [],
        'comprovante' => 'https://example.test/612.html',
    ]);
})->with('fontes_portal_transparencia');
