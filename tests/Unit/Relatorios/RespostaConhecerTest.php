<?php

use App\Services\Relatorios\Conhecer\RespostaConhecer;
use App\Services\Relatorios\LeitorResultados as L;

/* A resposta do Conhecer sai de regra: Melhor Parar, Confira Antes, Falta Resposta ou Nada Contra. */

if (! function_exists('rcItem')) {
    function rcItem(string $chave, string $grupo, string $situacao = L::NEGATIVA, bool $confirmado = false): array
    {
        return ['chave' => $chave, 'rotulo' => "Fonte {$chave}", 'grupo' => $grupo, 'situacao' => $situacao, 'confirmado' => $confirmado];
    }

    function rcAvaliar(array $itens, array $contexto = []): array
    {
        return (new RespostaConhecer)->avaliar($itens, $contexto + [
            'situacao_irregular' => false, 'falecido' => false, 'razao' => 'Padaria Sol Ltda', 'cadeia_completa' => null,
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

    expect([$r['codigo'], $r['rotulo'], $r['semaforo']])->toBe(['parar', 'Melhor Parar', 'vermelho'])
        ->and($r['motivos'][0]['tom'])->toBe('restricao');
})->with([
    'sanção confirmada' => [[rcItem('ceis', 'sancao', L::POSITIVA, true)], []],
    'trabalho escravo' => [[rcItem('sit_trabalho_escravo', 'sancao', L::POSITIVA, true)], []],
    'cadastro irregular' => [rcLimpo(), ['situacao_irregular' => true]],
    'falecido' => [rcLimpo(), ['falecido' => true]],
    'falida' => [rcLimpo(), ['razao' => 'Padaria Sol Ltda Falida']],
    'massa falida com acento e minúscula' => [rcLimpo(), ['razao' => 'massa falída de Padaria Sol']],
]);

it('não lê falida dentro de outra palavra', function () {
    expect(rcAvaliar(rcLimpo(), ['razao' => 'Falidaz Comercio Ltda'])['codigo'])->toBe('nada');
});

it('manda conferir qualquer outro achado', function (array $itens, array $contexto) {
    $r = rcAvaliar($itens, $contexto);

    expect([$r['codigo'], $r['rotulo'], $r['semaforo']])->toBe(['conferir', 'Confira Antes', 'amarelo'])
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
        ->and(mb_strtolower(rcTextos($r)))->toContain('cargo público')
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
