<?php

use App\Models\ConsultaResultado;
use App\Services\Consultas\Fontes\Advocacia\PrefSpCcmFonte;
use App\Services\Consultas\ResultadoDetalhePresenter;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
    config()->set('advocacia.fontes_pf_liberadas', []);
});

test('CCM SP nasce em manutenção e libera PF somente após smoke próprio', function () {
    $fonte = new PrefSpCcmFonte;

    expect($fonte->chave())->toBe('pref_sp_ccm')
        ->and($fonte->slug())->toBe('pref/sp/sao-paulo/ccm')
        ->and($fonte->pronta())->toBeFalse()
        ->and($fonte->aceitaPessoa())->toBe(['PJ'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111']);

    config()->set('advocacia.fontes_pf_liberadas', ['pref_sp_ccm']);

    expect((new PrefSpCcmFonte)->aceitaPessoa())->toBe(['PF', 'PJ'])
        ->and((new PrefSpCcmFonte)->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('CCM SP normaliza ficha completa sem inventar veredito de certidão', function () {
    $resultado = (new PrefSpCcmFonte)->normalizar([
        'header' => ['requested_at' => '2026-07-27T16:00:00.000-03:00'],
        'data' => [[
            'atualizacao_data' => '28/04/2015',
            'cancelada' => false,
            'cancelamento_data' => '',
            'ccm' => '1.111.111-1',
            'ccm_centralizador' => 'Não consta',
            'cnaes' => [[
                'codigo' => '1111-1/11',
                'descricao' => 'Consultoria em gestão empresarial',
                'tipo' => 'Principal',
                'data_inicio' => '11/11/2011',
            ]],
            'cnpj' => '11.111.111/1111-11',
            'cpf' => '',
            'endereco_bairro' => 'Jardins',
            'endereco_cep' => '01311-300',
            'endereco_localizacao' => 'Avenida Paulista',
            'endereco_tipo' => 'Avenida',
            'inicio_data' => '30/03/2011',
            'inscricao_data' => '11/11/2011',
            'iptu_numero' => '111.111.1111-1',
            'nome' => 'Nome de Exemplo',
            'normalizado_atualizacao_data' => '28/04/2015',
            'normalizado_ccm' => '11111111',
            'normalizado_cnpj' => '11111111111111',
            'normalizado_cpf' => '',
            'normalizado_endereco_cep' => '01311-300',
            'normalizado_inicio_data' => '30/03/2011',
            'normalizado_inscricao_data' => '11/11/2011',
            'pessoa_juridica' => 'Simples',
            'telefone' => 'Não Consta',
            'tipo_unidade' => 'Produtiva',
            'tributos' => [[
                'codigo' => '1111',
                'data_inicio' => '13/02/2018',
                'tributo' => 'ISS',
                'aliquota' => '2,9 %',
                'quantidade' => '',
            ]],
            'site_receipt' => 'https://example.test/ccm.pdf',
        ]],
    ], 'sucesso')['pref_sp_ccm'];

    expect($resultado)->not->toHaveKey('status')
        ->and($resultado['status_consulta'])->toBe('SUCESSO')
        ->and($resultado['identificadores'])->toMatchArray([
            'ccm' => '1.111.111-1',
            'ccm_normalizado' => '11111111',
            'cnpj_normalizado' => '11111111111111',
            'iptu_numero' => '111.111.1111-1',
        ])
        ->and($resultado['dados']['situacao'])->toBe('Ativa')
        ->and($resultado['dados']['cancelada'])->toBeFalse()
        ->and($resultado['dados']['endereco']['bairro'])->toBe('Jardins')
        ->and($resultado['dados']['cnaes'])->toHaveCount(1)
        ->and($resultado['dados']['tributos'][0]['tributo'])->toBe('ISS')
        ->and($resultado['consultado_em'])->toBe('2026-07-27T16:00:00.000-03:00')
        ->and($resultado['comprovante'])->toBe('https://example.test/ccm.pdf');
});

test('CCM SP distingue 611 indeterminado de 612 cadastro não encontrado', function () {
    $fonte = new PrefSpCcmFonte;
    $indeterminado = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/ccm-611.pdf'],
    ], 'indeterminado')['pref_sp_ccm'];
    $naoEncontrado = $fonte->normalizar([
        'code_message' => 'A consulta não retornou dados no site de origem.',
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/ccm-612.pdf'],
    ], 'nao_encontrado')['pref_sp_ccm'];

    expect($indeterminado['status_consulta'])->toBe('INDETERMINADO')
        ->and($indeterminado['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($indeterminado['comprovante'])->toBe('https://example.test/ccm-611.pdf')
        ->and($naoEncontrado['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($naoEncontrado)->not->toHaveKey('status')
        ->and($naoEncontrado['comprovante'])->toBe('https://example.test/ccm-612.pdf');
});

test('presenter exibe ficha, CNAEs e tributos do CCM sem badge de regularidade', function () {
    $resultado = new ConsultaResultado;
    $resultado->resultado_dados = [
        'pref_sp_ccm' => [
            'status_consulta' => 'SUCESSO',
            'identificadores' => ['ccm' => '1.111.111-1', 'cnpj' => '11.111.111/1111-11'],
            'dados' => [
                'nome' => 'Nome de Exemplo',
                'situacao' => 'Ativa',
                'cancelada' => false,
                'endereco' => ['localizacao' => 'Avenida Paulista', 'bairro' => 'Jardins'],
                'cnaes' => [['codigo' => '1111-1/11', 'descricao' => 'Consultoria', 'tipo' => 'Principal']],
                'tributos' => [['codigo' => '1111', 'tributo' => 'ISS', 'aliquota' => '2,9 %']],
            ],
            'mensagem' => 'Cadastro CCM localizado na Prefeitura de São Paulo.',
        ],
    ];

    $bloco = collect((new ResultadoDetalhePresenter)->blocos($resultado))->firstWhere('chave', 'pref_sp_ccm');

    expect($bloco)->not->toBeNull()
        ->and($bloco['badge'])->toBeNull()
        ->and(collect($bloco['itens'])->keyBy('label')['CCM']['valor'])->toBe('1.111.111-1')
        ->and(array_column($bloco['listas'], 'titulo'))->toContain('Atividades econômicas', 'Tributos municipais');
});
