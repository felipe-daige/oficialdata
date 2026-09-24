<?php

use App\Services\Correcao\AssistenteSentenca;
use App\Services\Correcao\PresetSentenca;
use Illuminate\Support\Facades\Validator;

function respostasSentenca(array $extra = []): array
{
    return ['versao' => 1, 'fluxo' => 'sentenca', 'etapa' => 'resultado', 'respostas' => array_merge([
        'reu' => 'particular',
        'valor_cents' => 5000000, 'caso' => 'dano_moral', 'data_base' => '2024-03-10',
        'juros_desde' => 'citacao', 'data_juros' => '2023-10-17',
        'sentenca_fixou' => false, 'virada_legal' => true,
        'intimado_523' => false,
        'sucumbencia' => 'nao',
        'data_calculo' => '2026-09-24',
    ], $extra)];
}

it('particular + padrão legal: fases do preset, 1 débito com juros desde a citação, sem 523', function () {
    $p = AssistenteSentenca::payload(respostasSentenca());

    expect($p['regime'])->toBe('personalizado')
        ->and($p['fases'])->toBe(PresetSentenca::fases('particular'))
        ->and($p['data_correcao'])->toBe('2026-09-24')
        ->and($p['lancamentos'])->toBe([[
            'tipo' => 'debito', 'descricao' => 'Condenação — dano moral', 'valor_cents' => 5000000,
            'data' => '2024-03-10', 'data_inicio_juros' => '2023-10-17',
        ]])
        ->and($p['multa_pct'])->toBe(0.0)
        ->and($p['pct_cumprimento'])->toBe(0.0)
        ->and($p['honorarios_sobre_multa'])->toBeFalse()
        ->and($p['pct_contratados'])->toBe(0.0);
});

it('intimado e não pagou: multa 10% sobre o principal com juros + honorários do 523 10%', function () {
    $p = AssistenteSentenca::payload(respostasSentenca(['intimado_523' => true, 'data_intimacao' => '2025-02-01']));

    expect($p['multa_pct'])->toBe(10.0)
        ->and($p['multa_sobre_juros'])->toBeTrue()
        ->and($p['pct_cumprimento'])->toBe(10.0)
        ->and($p['honorarios_sobre_multa'])->toBeFalse();
});

it('sucumbência percentual e fixa', function () {
    $pct = AssistenteSentenca::payload(respostasSentenca(['sucumbencia' => 'percentual', 'sucumbencia_pct' => 15]));
    $fixo = AssistenteSentenca::payload(respostasSentenca(['sucumbencia' => 'fixo', 'sucumbencia_fixo_cents' => 300000]));
    $nao = AssistenteSentenca::payload(respostasSentenca());

    expect([$pct['tipo_sucumbenciais'], $pct['pct_sucumbenciais']])->toBe(['percentual', 15.0])
        ->and([$fixo['tipo_sucumbenciais'], $fixo['sucumbenciais_fixo_cents']])->toBe(['fixo', 300000])
        ->and([$nao['pct_sucumbenciais'], $nao['sucumbenciais_fixo_cents']])->toBe([0.0, 0]);
});

it('sentença fixou índice, com virada legal: fase da sentença + fase da Lei 14.905 (particular)', function () {
    $p = AssistenteSentenca::payload(respostasSentenca([
        'sentenca_fixou' => true, 'indice' => 'inpc', 'juros_taxa_mensal' => 0.5, 'virada_legal' => true,
    ]));

    expect($p['fases'])->toHaveCount(2)
        ->and($p['fases'][0]['indice'])->toBe('inpc')
        ->and($p['fases'][0]['juros_taxa_mensal'])->toBe(0.5)
        ->and($p['fases'][1]['data_inicio'])->toBe(PresetSentenca::LEI_14905)
        ->and($p['fases'][1]['juros_indice'])->toBe('taxa_legal');
});

it('sentença fixou índice, sem virada legal: fase única até o fim', function () {
    $p = AssistenteSentenca::payload(respostasSentenca([
        'sentenca_fixou' => true, 'indice' => 'inpc', 'juros_taxa_mensal' => 1, 'virada_legal' => false,
    ]));

    expect($p['fases'])->toHaveCount(1)->and($p['fases'][0]['indice'])->toBe('inpc');
});

it('Fazenda + sentença fixou com virada: vira SELIC na EC 113', function () {
    $p = AssistenteSentenca::payload(respostasSentenca([
        'reu' => 'fazenda', 'sentenca_fixou' => true, 'indice' => 'ipcae', 'juros_taxa_mensal' => 0.5, 'virada_legal' => true,
    ]));

    expect($p['fases'][1]['data_inicio'])->toBe(PresetSentenca::EC_113)
        ->and($p['fases'][1]['indice'])->toBe('selic')
        ->and($p['fases'][1]['juros_taxa_mensal'])->toBe(0.0);
});

it('Fazenda + padrão legal usa o preset Fazenda', function () {
    expect(AssistenteSentenca::payload(respostasSentenca(['reu' => 'fazenda']))['fases'])
        ->toBe(PresetSentenca::fases('fazenda'));
});

it('fluxo atualizacao: fase única com o índice escolhido; juros só quando pedido', function () {
    $base = ['versao' => 1, 'fluxo' => 'atualizacao', 'etapa' => 'resultado', 'respostas' => [
        'valor_cents' => 100000, 'data_base' => '2024-01-10', 'data_calculo' => '2026-09-24',
        'indice' => 'ipca', 'juros' => 'nao',
    ]];
    $sem = AssistenteSentenca::payload($base);
    $base['respostas']['juros'] = 'mensal';
    $base['respostas']['juros_taxa_mensal'] = 1;
    $base['respostas']['data_juros'] = '2024-02-01';
    $com = AssistenteSentenca::payload($base);

    expect($sem['fases'])->toBe([['data_inicio' => null, 'indice' => 'ipca', 'juros_taxa_mensal' => 0.0,
        'juros_composto' => false, 'juros_indice' => null, 'rotulo' => null]])
        ->and($sem['lancamentos'][0]['data_inicio_juros'])->toBeNull()
        ->and($com['fases'][0]['juros_taxa_mensal'])->toBe(1.0)
        ->and($com['lancamentos'][0]['data_inicio_juros'])->toBe('2024-02-01');
});

it('regras: data do cálculo antes da data-base é recusada com mensagem curta', function () {
    $v = Validator::make(
        ['respostas_assistente' => respostasSentenca(['data_calculo' => '2024-01-01'])],
        AssistenteSentenca::regras(),
        AssistenteSentenca::mensagens(),
    );

    expect($v->fails())->toBeTrue()
        ->and($v->errors()->first('respostas_assistente.respostas.data_calculo'))
        ->toBe('A data do cálculo precisa ser depois da data do valor.');
});

it('regras: resposta válida passa; réu e caso fora da lista são recusados', function () {
    expect(Validator::make(['respostas_assistente' => respostasSentenca()], AssistenteSentenca::regras())->fails())->toBeFalse()
        ->and(Validator::make(['respostas_assistente' => respostasSentenca(['reu' => 'uniao'])], AssistenteSentenca::regras())->fails())->toBeTrue()
        ->and(Validator::make(['respostas_assistente' => respostasSentenca(['caso' => 'x'])], AssistenteSentenca::regras())->fails())->toBeTrue();
});

it('versaoValida: só versão 1 com fluxo conhecido', function () {
    expect(AssistenteSentenca::versaoValida(respostasSentenca()))->toBeTrue()
        ->and(AssistenteSentenca::versaoValida(['versao' => 2, 'fluxo' => 'sentenca', 'respostas' => []]))->toBeFalse()
        ->and(AssistenteSentenca::versaoValida(null))->toBeFalse()
        ->and(AssistenteSentenca::versaoValida('lixo'))->toBeFalse();
});
