<?php

use App\Services\Consultas\Fontes\Advocacia\PgeSpDividaAtivaFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('Dívida Ativa PGE-SP permanece em manutenção até liberação pública', function () {
    expect((new PgeSpDividaAtivaFonte)->pronta())->toBeFalse();
});

test('Dívida Ativa PGE-SP usa CPF ou CNPJ sem acionar modos próprios', function () {
    $fonte = new PgeSpDividaAtivaFonte;

    expect($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '11.111.111/1111-11']))
        ->toBe(['cnpj' => '11111111111111'])
        ->and($fonte->params(['tipo_pessoa' => 'PF', 'documento' => '529.982.247-25']))
        ->toBe(['cpf' => '52998224725']);
});

test('Dívida Ativa PGE-SP normaliza lista, detalhe da CDA e totais do 200', function () {
    $resultado = (new PgeSpDividaAtivaFonte)->normalizar([
        'data' => [[
            'cda' => [
                'tipo' => 'IPVA',
                'origem' => 'SECRETARIA DA FAZENDA',
                'consulta_datahora' => '20/04/2020 09:09',
                'cnpj' => '11.111.111/1111-11',
                'cpf' => '',
                'devedor' => 'Nome de Exemplo',
                'cda' => '1111111111',
                'situacao' => 'Suspenso (sem decisão judicial)',
                'saldo' => '6.728,46',
                'receitas_debito' => [[
                    'tipo_receita' => 'Principal',
                    'valor' => '1.672,25',
                    'normalizado_valor' => 1672.25,
                ]],
                'natureza_divida' => 'IPVA',
                'natureza_divida_referencias' => [[
                    'placa' => 'AAA1111',
                    'renavam' => '11111111111',
                ]],
                'normalizado_saldo' => 6728.46,
            ],
            'cdas_lista' => [[
                'tipo' => 'IPVA',
                'origem' => 'SECRETARIA DA FAZENDA',
                'cnpj' => '11.111.111/1111-11',
                'cpf' => '',
                'cda' => '1111111111',
                'valor_atualizado' => '6.728,46',
                'normalizad_valor_atualizado' => 6728.46,
                'observacao' => 'Exemplo de texto',
            ]],
            'cdas_quantidade' => 1,
            'cdas_valor_total' => 6728.46,
            'site_resumo_url' => 'https://example.test/resumo',
            'site_receipt' => null,
        ]],
        'site_receipts' => [],
    ], 'sucesso')['pge_sp_divida_ativa'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 1,
        'valor_total' => 6728.46,
        'resumo_url' => 'https://example.test/resumo',
    ])->and($resultado['registros'])->toHaveCount(1)
        ->and($resultado['registros'][0]['cda'])->toBe('1111111111')
        ->and($resultado['cda_detalhe']['natureza_divida'])->toBe('IPVA')
        ->and($resultado['cda_detalhe']['receitas_debito'][0]['normalizado_valor'])->toBe(1672.25)
        ->and($resultado['comprovante'])->toBeNull();
});

/**
 * Fixture do PRIMEIRO 200 real desta fonte (smoke autorizado 2026-07-27, CNPJ 07298800000180,
 * `header.price: "0.24"` billable). Valores e grafias preservados como vieram da origem — inclusive
 * o typo `normalizad_valor_atualizado`, que é do provedor.
 */
function pgeSpDividaAtivaPayloadReal(): array
{
    return [
        'data' => [[
            'cda' => [
                'tipo' => 'ICMS Autuação',
                'origem' => 'SECRETARIA DA FAZENDA E PLANEJAMENTO',
                'devedor' => 'ATVOS BIOENERGIA CONQUISTA DO PONTAL S.A.',
                'cnpj' => '07.298.800/0001-80',
                'cpf' => '',
                'cda' => '1386863842',
                'consulta_datahora' => '27/07/2026 18:54',
                'numero_processo' => '15000752420248260357',
                'situacao' => 'Inscrito',
                'data_inscricao' => '19/03/2024',
                'saldo' => '32.813.442,74',
                'aiim' => '40276673',
                'receitas_debito' => [
                    ['tipo_receita' => 'Principal', 'valor' => '6.651.953,61', 'normalizado_valor' => 6651953.61],
                    ['tipo_receita' => 'Multa Punitiva', 'valor' => '6.222.109,64', 'normalizado_valor' => 6222109.64],
                ],
            ],
            'cdas_lista' => [
                ['tipo' => 'ICMS Autuação', 'cda' => '1386863842', 'valor_atualizado' => '32.813.442,74', 'normalizad_valor_atualizado' => 32813442.74, 'observacao' => ''],
                ['tipo' => 'ICMS Autuação', 'cda' => '1339292268', 'valor_atualizado' => '3.394.862,77', 'normalizad_valor_atualizado' => 3394862.77, 'observacao' => ''],
                ['tipo' => 'ICMS Autuação', 'cda' => '1264510166', 'valor_atualizado' => '4.360.722,74', 'normalizad_valor_atualizado' => 4360722.74, 'observacao' => ''],
                ['tipo' => 'ICMS Autuação', 'cda' => '1401652772', 'valor_atualizado' => '4.281.692,75', 'normalizad_valor_atualizado' => 4281692.75, 'observacao' => 'Dados do Cartório'],
            ],
            'cdas_quantidade' => 4,
            'cdas_valor_total' => 44850721.0,
            'site_resumo_url' => 'https://example.test/pge-resumo.html',
            'site_receipt' => 'https://example.test/pge-comprovante.html',
        ]],
        'site_receipts' => ['https://example.test/pge-comprovante.html'],
    ];
}

test('Dívida Ativa PGE-SP normaliza o 200 real com múltiplas CDAs de ICMS', function () {
    $resultado = (new PgeSpDividaAtivaFonte)
        ->normalizar(pgeSpDividaAtivaPayloadReal(), 'sucesso')['pge_sp_divida_ativa'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 4,
        'valor_total' => 44850721.0,
    ])->and($resultado['registros'])->toHaveCount(4)
        ->and($resultado['mensagem'])->toContain('4 inscrição(ões)')
        // Typo do provedor: some da saída se pararmos de escutar a grafia torta.
        ->and($resultado['registros'][0]['normalizad_valor_atualizado'])->toBe(32813442.74)
        ->and($resultado['registros'][3]['observacao'])->toBe('Dados do Cartório')
        // Detalhe é de UMA CDA (R$ 32,8 mi), nunca do total (R$ 44,8 mi) — ver docblock da fonte.
        ->and($resultado['cda_detalhe']['cda'])->toBe('1386863842')
        ->and($resultado['cda_detalhe']['saldo'])->toBe('32.813.442,74')
        ->and($resultado['comprovante'])->toBe('https://example.test/pge-comprovante.html');
});

test('Dívida Ativa PGE-SP devolve a relação inteira de CDAs, sem o teto 20 das listas de sanção', function () {
    $payload = pgeSpDividaAtivaPayloadReal();
    $modelo = $payload['data'][0]['cdas_lista'][0];
    $payload['data'][0]['cdas_lista'] = array_map(
        fn (int $i) => ['cda' => (string) (1400000000 + $i)] + $modelo,
        range(1, 45),
    );
    $payload['data'][0]['cdas_quantidade'] = 45;

    $resultado = (new PgeSpDividaAtivaFonte)->normalizar($payload, 'sucesso')['pge_sp_divida_ativa'];

    expect($resultado['registros'])->toHaveCount(45)
        ->and($resultado['total_registros'])->toBe(45);
});

test('Dívida Ativa PGE-SP converte total formatado em pt-BR para float', function () {
    $payload = pgeSpDividaAtivaPayloadReal();
    $payload['data'][0]['cdas_valor_total'] = '44.850.721,00';

    expect((new PgeSpDividaAtivaFonte)->normalizar($payload, 'sucesso')['pge_sp_divida_ativa']['valor_total'])
        ->toBe(44850721.0);
});

test('Dívida Ativa PGE-SP mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new PgeSpDividaAtivaFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/pge-611.pdf'],
    ], 'indeterminado')['pge_sp_divida_ativa'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/pge-612.pdf'],
    ], 'nao_encontrado')['pge_sp_divida_ativa'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/pge-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/pge-612.pdf',
        ]);
});
