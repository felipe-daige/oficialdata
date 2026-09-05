<?php

use App\Services\Consultas\Contracts\FonteProcessual;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\TjrjProcessosFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('TJRJ fica registrada mas gated ate a validacao publica', function () {
    $registry = app(FonteRegistry::class);

    expect($registry->get('tjrj_processos'))->not->toBeNull()
        ->and($registry->get('tjrj_processos')->pronta())->toBeFalse()
        ->and($registry->get('tjrj_processos')->aceitaPessoa())->toBe(['PJ']);

    config()->set('advocacia.fontes_publicas_liberadas', ['tjrj_processos']);

    expect($registry->get('tjrj_processos')->pronta())->toBeTrue();
});

test('TJRJ envia comarca e competencia junto do documento', function () {
    $fonte = new TjrjProcessosFonte;

    // Medido em 2026-07-31: sem `comarca_regional` e `competencia` a origem devolve 607 BILLABLE.
    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '60.444.437/0001-46',
        'comarca_regional' => 'CAPITAL',
        'competencia' => 'CIVEL',
    ]))->toBe([
        'cnpj' => '60444437000146',
        'comarca_regional' => 'CAPITAL',
        'competencia' => 'CIVEL',
    ]);

    // `origem`/`ano_*` só vão quando o alvo traz — a origem tem default próprio (1 / 2025 / 2026)
    // e chutar valor restringe a busca sem ninguém saber a quê.
    expect($fonte->params([
        'tipo_pessoa' => 'PF',
        'documento' => '111.444.777-35',
        'comarca_regional' => 'NITEROI',
        'competencia' => 'CIVEL',
    ]))->toBe(['cpf' => '11144477735', 'comarca_regional' => 'NITEROI', 'competencia' => 'CIVEL'])
        ->and($fonte->params(['tipo_pessoa' => 'PJ', 'documento' => '60444437000146']))
        ->not->toHaveKey('origem');
});

test('TJRJ nao roda sem comarca e competencia, em vez de queimar um 607 pago', function () {
    $fonte = new TjrjProcessosFonte;

    // Nenhum dos dois se deriva do CNPJ: a comarca do processo não é a do domicílio da parte.
    expect($fonte->aplicavelPara(['tipo_pessoa' => 'PJ', 'documento' => '60444437000146']))->toBeFalse()
        ->and($fonte->aplicavelPara([
            'documento' => '60444437000146',
            'comarca_regional' => 'CAPITAL',
        ]))->toBeFalse()
        ->and($fonte->aplicavelPara([
            'documento' => '60444437000146',
            'comarca_regional' => 'CAPITAL',
            'competencia' => 'CIVEL',
        ]))->toBeTrue();
});

test('TJRJ endereca UM processo quando o alvo traz o numero', function () {
    $fonte = new TjrjProcessosFonte;

    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '60444437000146',
        'processo' => '0001234-56.2024.8.19.0001',
    ]))->toBe(['cnpj' => '60444437000146', 'numero_processo' => '00012345620248190001']);
});

test('TJRJ implementa FonteProcessual e nao promete o que nao foi medido', function () {
    $fonte = new TjrjProcessosFonte;

    expect($fonte)->toBeInstanceOf(FonteProcessual::class)
        // 8 = Justiça Estadual, 19 = Rio de Janeiro. É por este segmento que o TribunalRouter
        // resolve o número CNJ até a fonte, sem mapa hardcoded.
        ->and($fonte->tribunaisAtendidos())->toBe(['8.19'])
        ->and($fonte->grausAtendidos())->toBe([1])
        // Lição do trf2_processos: param publicado não é prova de índice. Vira true no commit
        // que registrar o smoke `200`.
        ->and($fonte->aceitaNumeroProcesso())->toBeFalse();
});

test('TJRJ le a relacao por chaves candidatas e nunca inventa nada consta', function () {
    $fonte = new TjrjProcessosFonte;

    // A chave da relação não está documentada; qualquer uma das candidatas serve.
    $comLista = $fonte->normalizar([
        'code' => 200,
        'data' => [[
            'processos_lista' => [
                ['numero_processo' => '0001234-56.2024.8.19.0001', 'classe' => 'Procedimento Comum'],
            ],
        ]],
    ]);

    expect($comLista['tjrj_processos']['status'])->toBe('Positiva')
        ->and($comLista['tjrj_processos']['total_registros'])->toBe(1)
        // camposResumo() vazio preserva o registro inteiro — recortar antes de conhecer o shape
        // é como o 2º grau do TJSP zerou 24 registros.
        ->and($comLista['tjrj_processos']['registros'][0])
        ->toBe(['numero_processo' => '0001234-56.2024.8.19.0001', 'classe' => 'Procedimento Comum']);

    // `200` sem relação e sem sinal = INDETERMINADO, nunca "nada consta". Numa fonte paga, o
    // falso negativo entrega certidão verde a quem tem processo.
    $semRelacao = $fonte->normalizar(['code' => 200, 'data' => [['site_receipt' => 'x.html']]]);

    expect($semRelacao['tjrj_processos']['status'])->toBe('INDETERMINADO');
});

test('TJRJ le movimentacao em qualquer grafia e converte a data em pt-BR', function () {
    $fonte = new TjrjProcessosFonte;

    // dd/mm/aaaa COM hora: `Carbon::parse` leria 03/08 como 8 de março e a movimentação viraria
    // "nova" no diff do monitoramento.
    expect($fonte->movimentacoesDe([
        'movimentacoes' => [
            ['data' => '03/08/2026 14:32', 'descricao' => 'Conclusos para despacho'],
        ],
    ]))->toBe([['data' => '2026-08-03', 'texto' => 'Conclusos para despacho']]);

    expect($fonte->movimentacoesDe([
        'andamentos' => [['data_movimento' => '15/01/2026', 'movimento' => 'Juntada de petição']],
    ]))->toBe([['data' => '2026-01-15', 'texto' => 'Juntada de petição']]);

    // Shape desconhecido devolve [] — falha SEGURA: "nada a comparar" não gera alerta, enquanto
    // inventar movimentação alertaria a carteira inteira na primeira varredura.
    expect($fonte->movimentacoesDe(['numero_processo' => '0001234-56.2024.8.19.0001']))->toBe([])
        ->and($fonte->movimentacoesDe(['movimentacoes' => [['data' => '15/01/2026']]]))->toBe([]);
});
