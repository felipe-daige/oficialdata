<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Fontes\Advocacia\PrefSpDividaAtivaFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', ['pref_sp_divida_ativa']);
});

test('Dívida Ativa SP permanece bloqueada no fluxo por pessoa', function () {
    $fonte = new PrefSpDividaAtivaFonte;
    $catalogo = app(CatalogoFontesAvulsas::class);
    $item = collect($catalogo->grupos())->flatMap(fn (array $grupo) => $grupo['fontes'])
        ->firstWhere('chave', 'pref_sp_divida_ativa');

    expect($fonte->pronta())->toBeFalse()
        ->and($fonte->aceitaPessoa())->toBe([])
        ->and($item['em_manutencao'])->toBeTrue()
        ->and($item['selecionavel'])->toBeFalse()
        ->and($item['documentos_aceitos_label'])->toBe('Identificador')
        ->and($item['motivo_manutencao'])->toContain('placa ou SQL');
});

test('Dívida Ativa SP aceita exatamente placa ou SQL', function () {
    $fonte = new PrefSpDividaAtivaFonte;

    expect($fonte->params(['placa' => 'AAA1111']))->toBe(['placa' => 'AAA1111'])
        ->and($fonte->aplicavelPara(['placa' => 'AAA1111']))->toBeTrue()
        ->and($fonte->params(['sql' => '001.002.0003-4']))->toBe(['sql' => '001.002.0003-4'])
        ->and($fonte->aplicavelPara(['sql' => '001.002.0003-4']))->toBeTrue()
        ->and($fonte->aplicavelPara([]))->toBeFalse()
        ->and($fonte->aplicavelPara(['placa' => 'AAA1111', 'sql' => '001']))->toBeFalse();
});

test('Dívida Ativa SP normaliza débitos, totais e comprovante do 200', function () {
    $resultado = (new PrefSpDividaAtivaFonte)->normalizar([
        'data' => [[
            'dividas' => [
                [
                    'notificacao' => 'A111111111',
                    'situacao' => 'Não Ajuizado',
                    'exercicio' => '2020',
                    'tipo_debito' => '',
                    'valor_multa' => 224.51,
                    'encargos' => 0.0,
                    'posicao' => '',
                    'data_infracao' => '11/11/2020',
                    'nr_divida' => '',
                ],
                [
                    'notificacao' => 'A222222222',
                    'situacao' => 'Ajuizado',
                    'exercicio' => '2021',
                    'valor_multa' => 149.28,
                ],
            ],
            'nr_doc' => 'ABCD111111111111',
            'placa' => 'AAA1111',
            'valor_ajuizado' => 100.0,
            'valor_dividas' => 373.79,
            'valor_encargos' => 10.0,
            'valor_total' => 483.79,
            'site_receipt' => 'https://example.test/divida-ativa.pdf',
        ]],
    ], 'sucesso')['pref_sp_divida_ativa'];

    expect($resultado)->toMatchArray([
        'status' => 'Positiva',
        'nada_consta' => false,
        'total_registros' => 2,
        'numero_documento' => 'ABCD111111111111',
        'placa' => 'AAA1111',
        'valor_ajuizado' => 100.0,
        'valor_dividas' => 373.79,
        'valor_encargos' => 10.0,
        'valor_total' => 483.79,
        'comprovante' => 'https://example.test/divida-ativa.pdf',
    ])->and($resultado['registros'])->toHaveCount(2)
        ->and($resultado['registros'][0]['notificacao'])->toBe('A111111111')
        ->and($resultado['registros'][1]['situacao'])->toBe('Ajuizado');
});

test('Dívida Ativa SP mantém 611 indeterminado e converte 612 em nada consta', function () {
    $fonte = new PrefSpDividaAtivaFonte;
    $incompleto = $fonte->normalizar([
        'code_message' => 'Os dados estão incompletos no site de origem.',
        'errors' => ['Os dados não podem ser exibidos. Entre em contato.'],
        'site_receipts' => ['https://example.test/divida-611.pdf'],
    ], 'indeterminado')['pref_sp_divida_ativa'];
    $ausente = $fonte->normalizar([
        'errors' => ['Nenhum registro foi localizado com os parâmetros informados'],
        'site_receipts' => ['https://example.test/divida-612.pdf'],
    ], 'nao_encontrado')['pref_sp_divida_ativa'];

    expect($incompleto['status'])->toBe('INDETERMINADO')
        ->and($incompleto['mensagem'])->toContain('Os dados não podem ser exibidos')
        ->and($incompleto['comprovante'])->toBe('https://example.test/divida-611.pdf')
        ->and($ausente)->toMatchArray([
            'status' => 'Negativa',
            'nada_consta' => true,
            'total_registros' => 0,
            'registros' => [],
            'comprovante' => 'https://example.test/divida-612.pdf',
        ]);
});
