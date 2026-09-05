<?php

use App\Services\Consultas\Fontes\Advocacia\PrefSpValorReferenciaFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('nasce gated e so fica pronta apos liberacao explicita', function () {
    $fonte = new PrefSpValorReferenciaFonte;

    expect($fonte->pronta())->toBeFalse();

    config()->set('advocacia.fontes_publicas_liberadas', ['pref_sp_valor_referencia']);

    expect($fonte->pronta())->toBeTrue()
        ->and($fonte->slug())->toBe('pref/sp/sao-paulo/valor-ref')
        ->and($fonte->aceitaPessoa())->toBe(['PF', 'PJ']);
});

test('sem SQL do imovel a fonte fica indisponivel e nao monta chamada', function () {
    $fonte = new PrefSpValorReferenciaFonte;

    expect($fonte->aplicavelPara(['documento' => '11222333000181']))->toBeFalse()
        ->and($fonte->aplicavelPara(['documento' => '11222333000181', 'sql' => '123']))->toBeFalse()
        ->and($fonte->motivoIndisponivel([]))->toContain('SQL do imóvel');
});

test('SQL entra normalizado em digitos e vale para CPF e CNPJ', function () {
    $fonte = new PrefSpValorReferenciaFonte;

    foreach (['11222333000181', '52998224725'] as $documento) {
        $alvo = ['documento' => $documento, 'sql' => '018.100.0052-1'];

        expect($fonte->aplicavelPara($alvo))->toBeTrue();
        expect($fonte->params($alvo)['sql'])->toBe('01810000521');
    }
});

test('data_consulta usa ISO por padrao e respeita o formato configurado', function () {
    $fonte = new PrefSpValorReferenciaFonte;
    $alvo = ['sql' => '01810000521', 'data_consulta' => '2026-03-09'];

    expect($fonte->params($alvo)['data_consulta'])->toBe('2026-03-09');

    config()->set('consultas.pref_sp_valor_ref_data_formato', 'd/m/y');

    expect($fonte->params($alvo)['data_consulta'])->toBe('09/03/26');
});

test('data_consulta ausente cai para hoje no calendario de Sao Paulo', function () {
    // Regressão do 607 FATURADO do smoke de 2026-07-27: às 22h de SP o `now()` em UTC já é o dia
    // seguinte, e a origem rejeita data futura. O dia tem de ser o de São Paulo, não o de UTC.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-28 02:30:00', 'UTC'));

    expect((new PrefSpValorReferenciaFonte)->params(['sql' => '01810000521'])['data_consulta'])
        ->toBe('2026-07-27');
});

test('data_consulta informada no futuro e limitada a hoje', function () {
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-07-27 15:00:00', 'America/Sao_Paulo'));

    $params = (new PrefSpValorReferenciaFonte)->params([
        'sql' => '01810000521',
        'data_consulta' => '2030-01-01',
    ]);

    expect($params['data_consulta'])->toBe('2026-07-27');
});

test('sucesso mapeia valor sem inventar veredito de regularidade', function () {
    $fonte = new PrefSpValorReferenciaFonte;

    $saida = $fonte->normalizar([
        'data' => [[
            'endereco' => 'RUA TESTE, 100 - SAO PAULO/SP',
            // A origem devolve o SQL formatado e o `normalizado_sql` em dígitos — invertido em
            // relação a outros endpoints da Prefeitura, por isso normalizamos nós mesmos.
            'sql' => '018.100.0052-1',
            'normalizado_sql' => '01810000521',
            'valor' => 'R$ 250.000,00',
            'normalizado_valor' => 250000.0,
            'site_receipt' => 'https://exemplo/comprovante.pdf',
        ]],
        'header' => ['requested_at' => '2026-07-27T10:00:00Z'],
    ]);

    expect($saida['consultas_realizadas'])->toBe(['pref_sp_valor_referencia']);
    $bloco = $saida['pref_sp_valor_referencia'];

    expect($bloco['status_consulta'])->toBe('SUCESSO')
        ->and($bloco['identificadores']['sql'])->toBe('01810000521')
        ->and($bloco['dados']['valor_referencia'])->toBe('R$ 250.000,00')
        ->and($bloco['dados']['valor_referencia_numerico'])->toBe(250000.0)
        ->and($bloco['dados']['endereco'])->toBe('RUA TESTE, 100 - SAO PAULO/SP')
        ->and($bloco)->not->toHaveKey('status')
        ->and($bloco)->not->toHaveKey('nada_consta');
});

test('imovel nao localizado nao vira irregularidade', function () {
    $bloco = (new PrefSpValorReferenciaFonte)->normalizar([
        'code' => 612,
        'code_message' => 'A consulta não retornou dados.',
        'header' => ['requested_at' => '2026-07-27T10:00:00Z'],
    ], 'nao_encontrado')['pref_sp_valor_referencia'];

    expect($bloco['status_consulta'])->toBe('NAO_ENCONTRADO')
        ->and($bloco)->not->toHaveKey('status');
});
