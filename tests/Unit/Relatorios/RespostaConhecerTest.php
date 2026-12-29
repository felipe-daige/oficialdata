<?php

use App\Services\Relatorios\Conhecer\RespostaConhecer;
use App\Services\Relatorios\LeitorResultados as L;

/* A resposta do Conhecer sai de regra: Restrição Encontrada, Pontos de Atenção, Falta Resposta ou Nada Contra. */

if (! function_exists('rcItem')) {
    function rcItem(string $chave, string $grupo, string $situacao = L::NEGATIVA, bool $confirmado = false): array
    {
        return ['chave' => $chave, 'rotulo' => "Fonte {$chave}", 'grupo' => $grupo, 'situacao' => $situacao, 'confirmado' => $confirmado];
    }

    function rcAvaliar(array $itens, array $contexto = []): array
    {
        return (new RespostaConhecer)->avaliar($itens, $contexto + [
            'cadastro' => 'regular', 'falecido' => false, 'razao' => 'Padaria Sol Ltda', 'cadeia_completa' => null,
            'achados_socios' => 0, 'socios_sem_busca' => false, 'processo_falencia' => false,
        ]);
    }

    function rcTextos(array $r): string
    {
        return implode(' | ', array_column($r['motivos'], 'texto'));
    }

    function rcLimpo(): array
    {
        return [rcItem('cadastro', 'identificacao'), rcItem('ceis', 'sancao'), rcItem('pgfn_devedores', 'divida')];
    }
}

it('todas responderam sem achado dá Nada Contra, sem motivos', function () {
    expect(rcAvaliar(rcLimpo()))->toBe(['codigo' => 'nada', 'rotulo' => 'Nada Contra', 'motivos' => [], 'semaforo' => 'verde']);
});

it('para com fato confirmado no próprio documento ou no cadastro', function (array $itens, array $contexto) {
    $r = rcAvaliar($itens, $contexto);

    expect([$r['codigo'], $r['rotulo'], $r['semaforo']])->toBe(['parar', 'Restrição Encontrada', 'vermelho'])
        ->and($r['motivos'][0]['tom'])->toBe('restricao');
})->with([
    'sanção confirmada' => [[rcItem('ceis', 'sancao', L::POSITIVA, true)], []],
    'trabalho escravo' => [[rcItem('sit_trabalho_escravo', 'sancao', L::POSITIVA, true)], []],
    'cadastro irregular' => [rcLimpo(), ['cadastro' => 'irregular']],
    'falecido' => [rcLimpo(), ['falecido' => true]],
    'falida' => [rcLimpo(), ['razao' => 'Padaria Sol Ltda Falida']],
    'massa falida com acento e minúscula' => [rcLimpo(), ['razao' => 'massa falída de Padaria Sol']],
]);

it('acima de dois tribunais, junta num motivo só; até dois, cada um é um motivo', function (int $n, array $chaves) {
    $itens = array_map(fn (string $tj) => rcItem("{$tj}_x_primeiro_grau", 'processos', L::NAO_RESPONDEU), array_slice(['tjsp', 'tjmg', 'tjal'], 0, $n));

    expect(array_column(rcAvaliar([...rcLimpo(), ...$itens])['motivos'], 'chave'))->toBe($chaves);
})->with([[2, ['tjsp_x_primeiro_grau', 'tjmg_x_primeiro_grau']], [3, ['tribunais']]]);

it('não lê falida dentro de outra palavra', function () {
    expect(rcAvaliar(rcLimpo(), ['razao' => 'Falidaz Comercio Ltda'])['codigo'])->toBe('nada');
});

it('manda conferir qualquer outro achado', function (array $itens, array $contexto) {
    $r = rcAvaliar($itens, $contexto);

    expect([$r['codigo'], $r['rotulo'], $r['semaforo']])->toBe(['conferir', 'Pontos de Atenção', 'amarelo'])
        ->and(array_unique(array_column($r['motivos'], 'tom')))->toBe(['alerta']);
})->with([
    'processo' => [[rcItem('processos_tjmg', 'processos', L::POSITIVA)], []],
    'dívida' => [[rcItem('pgfn_devedores', 'divida', L::POSITIVA, true)], []],
    'trabalhista' => [[rcItem('cndt', 'trabalhista', L::POSITIVA)], []],
    'processo no TCU' => [[rcItem('tcu_cnp', 'outros', L::POSITIVA, true)], []],
    'contas irregulares' => [[rcItem('tcu_contas_irregulares', 'sancao', L::POSITIVA, true)], []],
    'CEIS para revisão' => [[rcItem('ceis', 'sancao', L::POSITIVA)], []],
    'fonte desconhecida' => [[rcItem('nova', 'outros', L::POSITIVA)], []],
    'cadastro positivo sem o contexto' => [[rcItem('cadastro_pf', 'identificacao', L::POSITIVA)], []],
    'achado em sócio' => [rcLimpo(), ['achados_socios' => 2]],
    'cadeia incompleta' => [rcLimpo(), ['cadeia_completa' => false]],
    'processo de falência' => [rcLimpo(), ['processo_falencia' => true]],
    'recuperação judicial no nome' => [rcLimpo(), ['razao' => 'Padaria Sol Ltda Em Recuperação Judicial']],
]);

it('lista por nome pede conferência e não afirma que é a pessoa', function (string $chave) {
    $r = rcAvaliar([rcItem($chave, 'sancao', L::POSITIVA, true)]);

    expect($r['codigo'])->toBe('conferir')->and(rcTextos($r))->toStartWith('Nome parecido em ');
})->with(['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks', 'ue_sancoes', 'uk_sancoes']);

it('cargo público pede conferência com texto neutro', function () {
    $r = rcAvaliar([rcItem('pep_cgu', 'politico', L::POSITIVA, true)]);

    expect($r['codigo'])->toBe('conferir')
        ->and(rcTextos($r))->toContain('Consta na lista de cargos públicos, falta confirmar')
        ->and(mb_strtolower(rcTextos($r)))->not->toContain('exerce')
        ->not->toContain('restrição')->not->toContain('irregular')->not->toContain('sanção');
});

it('falta resposta quando nada foi achado e uma fonte não fechou', function (string $situacao) {
    $r = rcAvaliar([...rcLimpo(), rcItem('cndt', 'trabalhista', $situacao)]);

    expect([$r['codigo'], $r['rotulo'], $r['semaforo']])->toBe(['falta', 'Falta Resposta', 'amarelo'])
        ->and($r['motivos'])->toHaveCount(1)
        ->and($r['motivos'][0])->toMatchArray(['chave' => 'cndt', 'tom' => 'neutro'])
        ->and($r['motivos'][0]['texto'])->toContain('Fonte cndt');
})->with([L::NAO_RESPONDEU, L::NAO_CONSULTADA, L::INDETERMINADA, 'situacao_nova', '']);

it('nunca dá Nada Contra sem ter visto', function (array $itens, array $contexto) {
    $r = rcAvaliar($itens, $contexto);

    expect($r['codigo'])->toBe('falta')->and($r['motivos'])->not->toBeEmpty();
})->with([
    'sem fontes' => [[], []],
    'cadastro da pessoa fora do ar' => [[rcItem('cadastro_pf', 'identificacao', L::NAO_RESPONDEU)], []],
    'sócios sem busca' => [rcLimpo(), ['socios_sem_busca' => true]],
    'crédito sem resposta' => [[...rcLimpo(), rcItem('credito_score_pj', 'outros', L::NAO_RESPONDEU)], []],
]);

it('crédito, renda e vínculos com resultado não mudam a resposta', function () {
    $itens = [...rcLimpo(), rcItem('credito_score_pf', 'outros', L::POSITIVA), rcItem('credito_score_pj', 'privada', L::POSITIVA),
        rcItem('renda_presumida', 'outros', L::POSITIVA), rcItem('cadastro_quod', 'outros', L::POSITIVA),
        rcItem('participacao_societaria', 'identificacao', L::POSITIVA)];

    expect(rcAvaliar($itens)['codigo'])->toBe('nada');
});

it('ordena do mais ao menos grave, e parar vence conferir, que vence falta', function () {
    $itens = [rcItem('cnep', 'sancao', L::NAO_RESPONDEU), rcItem('pep_cgu', 'politico', L::POSITIVA),
        rcItem('pgfn_devedores', 'divida', L::POSITIVA), rcItem('cadin_nacional', 'divida', L::POSITIVA),
        rcItem('ceis', 'sancao', L::POSITIVA, true)];

    $parar = rcAvaliar($itens);
    $conferir = rcAvaliar(array_slice($itens, 0, 4));

    expect($parar['codigo'])->toBe('parar')
        ->and(array_column($parar['motivos'], 'chave'))->toBe(['ceis', 'pgfn_devedores', 'cadin_nacional', 'pep_cgu', 'cnep'])
        ->and(array_column($parar['motivos'], 'tom'))->toBe(['restricao', 'alerta', 'alerta', 'alerta', 'neutro'])
        ->and($conferir['codigo'])->toBe('conferir');
});

it('nenhum texto leva travessão nem ponto no meio, mesmo vindo do rótulo', function () {
    $r = rcAvaliar([['rotulo' => 'TJMG — 1º grau · cível'] + rcItem('processos_tjmg', 'processos', L::POSITIVA)]);

    expect(rcTextos($r))->toBe('Há processo em TJMG, 1º grau, cível');
});

it('o cadastro do contexto decide a resposta', function (string $cadastro, string $codigo, ?string $tom, ?string $texto) {
    $r = rcAvaliar(rcLimpo(), ['cadastro' => $cadastro]);

    expect($r['codigo'])->toBe($codigo)
        ->and($r['motivos'])->toBe($texto === null ? [] : [['chave' => 'cadastro', 'tom' => $tom, 'texto' => $texto]]);
})->with([
    ['regular', 'nada', null, null],
    ['irregular', 'parar', 'restricao', 'O cadastro na Receita não está regular'],
    ['pendente', 'conferir', 'alerta', 'O CPF está pendente de regularização na Receita'],
    ['nao_encontrado', 'conferir', 'alerta', 'A Receita não encontrou este cadastro'],
    ['sem_resposta', 'falta', 'neutro', 'A Receita não informou a situação do cadastro'],
    ['', 'falta', 'neutro', 'A Receita não informou a situação do cadastro'],
    ['outro', 'falta', 'neutro', 'A Receita não informou a situação do cadastro'],
]);

it('o item do cadastro não repete o fato que o contexto já traz', function (string $chave, string $situacao, array $contexto) {
    $r = rcAvaliar([...rcLimpo(), rcItem($chave, 'identificacao', $situacao)], $contexto);

    expect(array_column($r['motivos'], 'chave'))->toBe(['cadastro']);
})->with(['cadastro', 'cadastro_pf'])->with([L::POSITIVA, L::NAO_RESPONDEU, L::INDETERMINADA])->with([
    'irregular' => [['cadastro' => 'irregular']],
    'pendente' => [['cadastro' => 'pendente']],
    'não encontrado' => [['cadastro' => 'nao_encontrado']],
    'sem resposta' => [['cadastro' => 'sem_resposta']],
    'óbito' => [['falecido' => true]],
]);

it('contexto regular não apaga o cadastro que não respondeu', function (string $chave) {
    $r = rcAvaliar([rcItem($chave, 'identificacao', L::NAO_RESPONDEU)]);

    expect($r['codigo'])->toBe('falta')->and(array_column($r['motivos'], 'chave'))->toBe([$chave]);
})->with(['cadastro', 'cadastro_pf']);

it('óbito com cadastro irregular dá só o motivo do óbito', function () {
    $r = rcAvaliar(rcLimpo(), ['falecido' => true, 'cadastro' => 'irregular']);

    expect(array_column($r['motivos'], 'texto'))->toBe(['A Receita registra o óbito']);
});

it('recuperação no nome com processo de falência dá um motivo só', function () {
    $r = rcAvaliar(rcLimpo(), ['razao' => 'Padaria Sol Em Recuperação Judicial', 'processo_falencia' => true]);

    expect(array_column($r['motivos'], 'texto'))->toBe(['Há processo de falência ou recuperação judicial']);
});

it('lê a situação do cadastro como a origem escreve', function (string $tipo, string $codigo, array $textos) {
    foreach ($textos as $texto) {
        expect(RespostaConhecer::cadastro($tipo, $texto))->toBe($codigo, "{$tipo} {$texto}");
    }
})->with([
    ['PJ', 'regular', ['ATIVA', 'Ativa', ' ativa ', '2', '02']],
    ['PJ', 'irregular', ['SUSPENSA', 'Inapta', 'BAIXADA', 'nula', '1', '01', '3', '4', '8', '08']],
    ['PJ', 'sem_resposta', ['', 'REGULAR', 'INDETERMINADO', 'EXTINTA', '9']],
    ['PF', 'regular', ['REGULAR', 'Regular', 'REGULAR.', 'R']],
    ['PF', 'pendente', ['PENDENTE DE REGULARIZAÇÃO', 'Pendente de regularização', 'pendente de  regularizacao', 'P']],
    ['PF', 'irregular', ['SUSPENSA', 'Suspenso', 'CANCELADA', 'Cancelado', 'CANCELADA POR ÓBITO SEM ESPÓLIO',
        'CANCELADA DE OFÍCIO', 'NULA', 'Nulo', 'Titular falecido', 'IRREGULAR', 'S', 'C', 'N', 'T']],
    ['PF', 'sem_resposta', ['', 'ATIVA', 'INDETERMINADO', 'INDISPONIVEL', 'X']],
    ['PF', 'nao_encontrado', ['NAO_ENCONTRADO']],
    ['??', 'sem_resposta', ['ATIVA', 'REGULAR']],
]);

it('cadastro não encontrado ou sem texto nunca é regular', function () {
    expect(RespostaConhecer::cadastro('PF', 'REGULAR', false))->toBe('nao_encontrado')
        ->and(RespostaConhecer::cadastro('PJ', null, false))->toBe('nao_encontrado')
        ->and(RespostaConhecer::cadastro('PF', null))->toBe('sem_resposta');
});

it('confirma só sanção consultada pelo documento e sem revisão pendente', function () {
    foreach (['ceis', 'cnep', 'cepim', 'leniencia', 'improbidade', 'ceaf', 'tcu_cni_inidoneo', 'tcu_cni_inabilitado', 'sit_trabalho_escravo'] as $chave) {
        expect(RespostaConhecer::confirmado($chave, []))->toBeTrue()
            ->and(RespostaConhecer::confirmado($chave, ['requer_revisao_manual' => false]))->toBeTrue()
            ->and(RespostaConhecer::confirmado($chave, ['requer_revisao_manual' => true]))->toBeFalse();
    }
    foreach (['ofac_sancoes', 'onu_sancoes', 'icij_offshore_leaks', 'ue_sancoes', 'uk_sancoes', 'pep_cgu', 'tcu_cnp', 'tcu_contas_irregulares', 'pgfn_devedores'] as $chave) {
        expect(RespostaConhecer::confirmado($chave, []))->toBeFalse();
    }
});

it('dívida listada no crédito pede conferência quando nada mais pede, e nunca manda parar', function () {
    $r = rcAvaliar(rcLimpo(), ['credito_com_registros' => true]);
    expect($r)->toMatchArray(['codigo' => 'conferir', 'semaforo' => 'amarelo'])
        ->and($r['motivos'])->toBe([['chave' => 'credito', 'tom' => 'alerta', 'texto' => 'O crédito traz registros de dívida']]);

    // O que não respondeu vem depois.
    $r = rcAvaliar([...rcLimpo(), rcItem('cndt', 'trabalhista', L::NAO_RESPONDEU)], ['credito_com_registros' => true]);
    expect($r['codigo'])->toBe('conferir')->and(array_column($r['motivos'], 'chave'))->toBe(['credito', 'cndt']);

    // Com motivo de conferir ou de parar a resposta é a mesma de sempre.
    foreach ([[...rcLimpo(), rcItem('cndt', 'trabalhista', L::POSITIVA)], [...rcLimpo(), rcItem('ceis', 'sancao', L::POSITIVA, true)]] as $itens) {
        expect(rcAvaliar($itens, ['credito_com_registros' => true]))->toBe(rcAvaliar($itens));
    }
});

it('CPF não confirmado com a data usada manda conferir, sem dizer que não existe', function () {
    $r = rcAvaliar(rcLimpo(), ['cadastro' => 'nao_confirmado']);
    expect($r['codigo'])->toBe('conferir')->and(rcTextos($r))->toBe('A Receita não confirmou este CPF com a data de nascimento informada');
});
