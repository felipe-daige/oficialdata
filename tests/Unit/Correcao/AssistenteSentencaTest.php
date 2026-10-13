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

it('descrições opcionais acompanham o lançamento exportado e são ignoradas fora de outro', function () {
    $r = respostasSentenca(['caso' => 'outro', 'caso_outro' => ' Aluguéis em atraso ', 'juros_desde' => 'outra', 'juros_outra' => ' Vencimento ']);
    expect(AssistenteSentenca::payload($r)['lancamentos'][0]['descricao'])
        ->toBe('Condenação — Aluguéis em atraso · Juros desde: Vencimento');
    $r['respostas']['caso'] = 'dano_moral';
    $r['respostas']['juros_desde'] = 'citacao';
    expect(AssistenteSentenca::payload($r)['lancamentos'][0]['descricao'])->toBe('Condenação — dano moral');
    $r['respostas']['caso'] = 'outro';
    $r['respostas']['caso_outro'] = '   ';
    expect(AssistenteSentenca::payload($r)['lancamentos'][0]['descricao'])->toBe('Condenação — valor da condenação');
});

it('limita as descrições opcionais para caberem no lançamento', function () {
    foreach (['caso_outro', 'juros_outra'] as $campo) {
        $validar = fn ($texto) => Validator::make(['respostas_assistente' => respostasSentenca([$campo => $texto])], AssistenteSentenca::regras());
        expect($validar(null)->passes())->toBeTrue()
            ->and($validar(str_repeat('á', 100))->passes())->toBeTrue()
            ->and($validar(str_repeat('á', 101))->fails())->toBeTrue();
    }
});

it('custas reembolsáveis viram lançamentos custas, sem juros, e entram na base do 523', function () {
    $p = AssistenteSentenca::payload(respostasSentenca([
        'tem_custas' => true,
        'custas' => [
            ['tipo' => 'iniciais', 'descricao' => null, 'valor_cents' => 35000, 'data' => '2023-05-02'],
            ['tipo' => 'outra', 'descricao' => ' Certidão de matrícula ', 'valor_cents' => 9000, 'data' => '2024-01-15'],
        ],
    ]));

    expect(array_slice($p['lancamentos'], 1))->toBe([
        ['tipo' => 'custas', 'descricao' => 'Custas iniciais', 'valor_cents' => 35000, 'data' => '2023-05-02', 'data_inicio_juros' => null],
        ['tipo' => 'custas', 'descricao' => 'Certidão de matrícula', 'valor_cents' => 9000, 'data' => '2024-01-15', 'data_inicio_juros' => null],
    ])->and($p['custas_na_base_523'])->toBeTrue();
});

it('sem custas (ou tem_custas falso) só a condenação vira lançamento', function () {
    $nao = AssistenteSentenca::payload(respostasSentenca(['tem_custas' => false, 'custas' => [
        ['tipo' => 'iniciais', 'valor_cents' => 35000, 'data' => '2023-05-02'],
    ]]));

    expect($nao['lancamentos'])->toHaveCount(1)
        ->and(AssistenteSentenca::payload(respostasSentenca())['lancamentos'])->toHaveCount(1);
});

it('regras das custas: tipo da lista, valor positivo, data obrigatória', function () {
    $validar = fn (array $item) => Validator::make(
        ['respostas_assistente' => respostasSentenca(['tem_custas' => true, 'custas' => [$item]])],
        AssistenteSentenca::regras(),
    );

    expect($validar(['tipo' => 'pericia', 'valor_cents' => 100, 'data' => '2024-01-01'])->passes())->toBeTrue()
        ->and($validar(['tipo' => 'x', 'valor_cents' => 100, 'data' => '2024-01-01'])->fails())->toBeTrue()
        ->and($validar(['tipo' => 'pericia', 'valor_cents' => 0, 'data' => '2024-01-01'])->fails())->toBeTrue()
        ->and($validar(['tipo' => 'pericia', 'valor_cents' => 100])->fails())->toBeTrue()
        ->and($validar(['tipo' => 'outra', 'descricao' => str_repeat('a', 101), 'valor_cents' => 100, 'data' => '2024-01-01'])->fails())->toBeTrue();
});

it('juros das custas: escolha do usuário (não / desde cada pagamento / a partir de uma data, nunca antes do pagamento)', function () {
    $custas = [
        ['tipo' => 'iniciais', 'valor_cents' => 35000, 'data' => '2023-05-02'],
        ['tipo' => 'preparo', 'valor_cents' => 9000, 'data' => '2025-03-01'],
    ];
    $lanc = fn (array $extra) => array_slice(AssistenteSentenca::payload(respostasSentenca(['tem_custas' => true, 'custas' => $custas] + $extra))['lancamentos'], 1);

    $nao = $lanc([]);
    expect($nao[0])->not->toHaveKey('rende_juros')->and($nao[0]['data_inicio_juros'])->toBeNull();

    $pag = $lanc(['custas_juros' => 'pagamento']);
    expect($pag[0]['rende_juros'])->toBeTrue()
        ->and($pag[0]['data_inicio_juros'])->toBe('2023-05-02')
        ->and($pag[1]['data_inicio_juros'])->toBe('2025-03-01');

    $data = $lanc(['custas_juros' => 'data', 'custas_juros_data' => '2024-08-01']);
    expect($data[0]['data_inicio_juros'])->toBe('2024-08-01')
        ->and($data[1]['data_inicio_juros'])->toBe('2025-03-01'); // pago depois da data: juros do pagamento
});

it('custas fora da base do 523 quando o usuário escolhe', function () {
    $com = AssistenteSentenca::payload(respostasSentenca(['tem_custas' => true, 'custas' => [['tipo' => 'iniciais', 'valor_cents' => 1, 'data' => '2024-01-01']]]));
    $sem = AssistenteSentenca::payload(respostasSentenca(['tem_custas' => true, 'custas_base_523' => false, 'custas' => [['tipo' => 'iniciais', 'valor_cents' => 1, 'data' => '2024-01-01']]]));

    expect($com['custas_na_base_523'])->toBeTrue()->and($sem['custas_na_base_523'])->toBeFalse();
});

it('regras: juros das custas a partir de data exige a data', function () {
    $v = fn (array $extra) => Validator::make(['respostas_assistente' => respostasSentenca(['tem_custas' => true,
        'custas' => [['tipo' => 'iniciais', 'valor_cents' => 100, 'data' => '2024-01-01']]] + $extra)], AssistenteSentenca::regras());

    expect($v(['custas_juros' => 'data'])->fails())->toBeTrue()
        ->and($v(['custas_juros' => 'data', 'custas_juros_data' => '2024-05-01'])->passes())->toBeTrue()
        ->and($v(['custas_juros' => 'x'])->fails())->toBeTrue();
});

it('custas com descrição livre (nome técnico do usuário); tipo antigo ainda lido', function () {
    $p = AssistenteSentenca::payload(respostasSentenca(['tem_custas' => true, 'custas' => [
        ['descricao' => ' Honorários do assistente técnico ', 'valor_cents' => 120000, 'data' => '2024-06-01'],
        ['tipo' => 'preparo', 'valor_cents' => 9000, 'data' => '2024-07-01'],
    ]]));

    expect($p['lancamentos'][1]['descricao'])->toBe('Honorários do assistente técnico')
        ->and($p['lancamentos'][2]['descricao'])->toBe('Preparo de recurso');
});

it('regras: custa sem descrição e sem tipo é recusada', function () {
    $v = fn (array $item) => Validator::make(['respostas_assistente' => respostasSentenca(['tem_custas' => true, 'custas' => [$item]])], AssistenteSentenca::regras());

    expect($v(['descricao' => 'Diligência do oficial', 'valor_cents' => 100, 'data' => '2024-01-01'])->passes())->toBeTrue()
        ->and($v(['valor_cents' => 100, 'data' => '2024-01-01'])->fails())->toBeTrue()
        ->and($v(['descricao' => '   ', 'valor_cents' => 100, 'data' => '2024-01-01'])->fails())->toBeTrue();
});

function respostasVerbas(array $verbas, array $extra = []): array
{
    $base = respostasSentenca($extra);
    foreach (['valor_cents', 'caso', 'data_base', 'juros_desde', 'data_juros'] as $velho) {
        unset($base['respostas'][$velho]);
    }
    $base['respostas']['verbas'] = $verbas;

    return $base;
}

it('verbas livres: principal devido, custas e pagamento a abater viram débito, custas e crédito', function () {
    $p = AssistenteSentenca::payload(respostasVerbas([
        ['descricao' => ' Indenização por danos morais ', 'natureza' => 'principal', 'situacao' => 'devido', 'valor_cents' => 5000000, 'data_correcao' => '2024-03-10', 'data_juros' => '2023-10-17'],
        ['descricao' => 'Lucros cessantes', 'natureza' => 'principal', 'situacao' => 'devido', 'valor_cents' => 100000, 'data_correcao' => '2024-01-01', 'data_juros' => null],
        ['descricao' => 'Honorários periciais', 'natureza' => 'custas', 'situacao' => 'devido', 'valor_cents' => 300000, 'data_correcao' => '2024-11-20', 'data_juros' => '2024-01-01'],
        ['descricao' => 'Depósito judicial', 'natureza' => 'principal', 'situacao' => 'pago', 'valor_cents' => 1000000, 'data_correcao' => '2025-02-01', 'data_juros' => '2025-02-01'],
    ]));

    expect($p['lancamentos'])->toBe([
        ['tipo' => 'debito', 'descricao' => 'Indenização por danos morais', 'valor_cents' => 5000000, 'data' => '2024-03-10', 'data_inicio_juros' => '2023-10-17'],
        ['tipo' => 'debito', 'descricao' => 'Lucros cessantes', 'valor_cents' => 100000, 'data' => '2024-01-01', 'data_inicio_juros' => null, 'rende_juros' => false],
        // juros das custas nunca antes do desembolso
        ['tipo' => 'custas', 'descricao' => 'Honorários periciais', 'valor_cents' => 300000, 'data' => '2024-11-20', 'data_inicio_juros' => '2024-11-20', 'rende_juros' => true],
        ['tipo' => 'credito', 'descricao' => 'Depósito judicial', 'valor_cents' => 1000000, 'data' => '2025-02-01', 'data_inicio_juros' => '2025-02-01'],
    ]);
});

it('regras das verbas: descrição, valor, data de correção e natureza/situação válidas', function () {
    $v = fn (array $verba) => Validator::make(['respostas_assistente' => respostasVerbas([$verba + [
        'descricao' => 'X', 'natureza' => 'principal', 'situacao' => 'devido', 'valor_cents' => 100, 'data_correcao' => '2024-01-01',
    ]])], AssistenteSentenca::regras());

    expect($v([])->passes())->toBeTrue()
        ->and($v(['descricao' => ' '])->fails())->toBeTrue()
        ->and($v(['valor_cents' => 0])->fails())->toBeTrue()
        ->and($v(['natureza' => 'x'])->fails())->toBeTrue()
        ->and($v(['situacao' => 'x'])->fails())->toBeTrue()
        ->and($v(['data_correcao' => '2026-12-01'])->fails())->toBeTrue(); // depois da data do cálculo
});

it('regras: verbas sem nenhuma devida de natureza principal é recusada', function () {
    $v = Validator::make(['respostas_assistente' => respostasVerbas([
        ['descricao' => 'Custas', 'natureza' => 'custas', 'situacao' => 'devido', 'valor_cents' => 100, 'data_correcao' => '2024-01-01'],
    ])], AssistenteSentenca::regras());

    expect($v->fails())->toBeTrue();
});
