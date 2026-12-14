<?php

use App\Services\Advocacia\CatalogoPerguntas;
use App\Services\Advocacia\ResumoPergunta;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\Pergunta;
use App\Support\Planos\EscadaPlanos;

beforeEach(function () {
    // Skynet, robôs e revendas prontos como em produção: o phpunit os trava desligados (05/12/2026).
    ligarSkynetTeste();
    ligarRpaTeste();
    ligarRevendasTeste();
});

// Fontes de cota escolhidas fora do grupo CEIS/CNEP/CEPIM/Leniencia/Improbidade, que o phpunit.xml
// força para o provedor pago e deixariam de ser ordinárias sob teste.
it('conta 1 ordinaria e lista as extras com preco', function () {
    $p = app(CatalogoPerguntas::class)->de('sancoes_impedimentos');
    $r = ResumoPergunta::de(
        $p,
        marcadas: ['certidao_tcu', 'tcu_cnp', 'ceaf', 'cgu_cnc'],
        alvo: ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'],
        userId: null,
    );

    // O CEAF só atende CPF: com alvo CNPJ ele vai para `fora`, nunca para as extras. Em produção o
    // CEAF sai pelo portal próprio (ordinário) e escondia isto; no phpunit ele é revenda.
    $marcadas = ['certidao_tcu', 'tcu_cnp', 'cgu_cnc'];
    $pagas = array_values(array_filter($marcadas, fn ($c) => ! EscadaPlanos::ordinaria($c)));
    $custo = round(array_sum(array_map(fn ($c) => (float) CustoFonte::de($c), $pagas)), 2);

    expect($r['ordinarias'])->toBe(count($pagas) < count($marcadas) ? 1 : 0)
        ->and(array_column($r['extras'], 'fonte'))->toBe($pagas)
        ->and($pagas)->toContain('cgu_cnc')
        ->and($r['custo'])->toBe($custo)
        ->and(array_column($r['fora'], 'fonte'))->toBe(['ceaf']);
});

it('declara fonte que nao serve ao alvo em vez de cobrar por ela', function () {
    $r = ResumoPergunta::de(
        app(CatalogoPerguntas::class)->de('processos_tjba'),
        marcadas: ['tjba_carteira_cnpj'],
        alvo: ['tipo_pessoa' => 'PF', 'documento' => '11144477735'],
        userId: null,
    );

    expect($r['aplicaveis'])->toBe([])
        ->and($r['ordinarias'])->toBe(0)
        ->and($r['preco_extras'])->toBe(0.0)
        ->and($r['fora'][0]['motivo'])->toContain('CPF');
});

it('tira fonte em manutencao da selecao, do preco e do custo', function () {
    config()->set('consultas.fontes_pausadas', ['tjba_projudi_primeiro_grau']);

    $r = ResumoPergunta::de(
        app(CatalogoPerguntas::class)->de('processos_tjba'),
        marcadas: ['tjba_saj_primeiro_grau', 'tjba_projudi_primeiro_grau'],
        alvo: ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'],
        userId: null,
    );

    expect($r['aplicaveis'])->toBe(['tjba_saj_primeiro_grau'])
        ->and($r['custo'])->toBe(0.0)
        ->and($r['fora'][0]['fonte'])->toBe('tjba_projudi_primeiro_grau');
});

it('exige o requisito de alvo e diz qual falta', function () {
    // Pergunta montada à mão: nenhuma pergunta do catálogo hoje contém fonte com requisito de alvo.
    $p = new Pergunta('teste', 'Teste', 'Teste', ['ibama_autuacoes'], [], null);

    $r = ResumoPergunta::de($p, ['ibama_autuacoes'], ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'], null);
    expect($r['aplicaveis'])->toBe([])->and($r['fora'][0]['motivo'])->toContain('Ano');

    $r = ResumoPergunta::de($p, ['ibama_autuacoes'], ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107', 'ano' => 2024], null);
    expect($r['aplicaveis'])->toBe(['ibama_autuacoes']);
});

it('tipo de alvo desconhecido poe tudo em fora, e deriva do documento quando da', function () {
    $p = app(CatalogoPerguntas::class)->de('processos_tjba');

    $r = ResumoPergunta::de($p, ['tjba_saj_primeiro_grau'], ['documento' => ''], null);
    expect($r['aplicaveis'])->toBe([])->and($r['fora'][0]['motivo'])->toContain('desconhecido');

    $r = ResumoPergunta::de($p, ['tjba_carteira_cnpj'], ['documento' => '63112970000107'], null);
    expect($r['aplicaveis'])->toBe(['tjba_carteira_cnpj']);
});

it('fonte marcada que nao pertence a pergunta deixa rastro em fora', function () {
    $p = app(CatalogoPerguntas::class)->de('processos_tjba');
    $r = ResumoPergunta::de($p, ['cgu_cnc'], ['tipo_pessoa' => 'PJ', 'documento' => '63112970000107'], null);

    expect($r['aplicaveis'])->toBe([])
        ->and($r['fora'])->toBe([['fonte' => 'cgu_cnc', 'motivo' => 'Não pertence a esta pergunta.']]);
});
