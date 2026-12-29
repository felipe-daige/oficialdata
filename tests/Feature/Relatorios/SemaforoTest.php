<?php

use App\Models\RelatorioPedido;
use App\Services\Relatorios\LeitorResultados;
use App\Services\Relatorios\Semaforo;
use App\Support\Pdf\Ficha;

/**
 * §6 da spec: a cor sai de regra, e a base privada nunca pinta ninguém.
 */
function relSemItem(string $grupo, string $situacao, string $chave = 'x'): array
{
    return ['chave' => $chave, 'rotulo' => $chave, 'grupo' => $grupo, 'situacao' => $situacao];
}

it('tudo negativo e respondido é verde', function () {
    $r = (new Semaforo)->avaliar([relSemItem('sancao', 'negativa'), relSemItem('fiscal', 'negativa'), relSemItem('tj_civel', 'negativa')]);

    expect($r['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE)->and($r['gatilhos'])->toBe([]);
});

it('cada gatilho vermelho acende vermelho', function (string $grupo) {
    $r = (new Semaforo)->avaliar([relSemItem('fiscal', 'negativa'), relSemItem($grupo, 'positiva', 'fonte_x')]);

    expect($r['cor'])->toBe(RelatorioPedido::SEMAFORO_VERMELHO)
        ->and($r['gatilhos'][0]['chave'])->toBe('fonte_x');
})->with(['sancao', 'tj_falencia', 'tj_criminal', 'cadastral']);

it('cada gatilho amarelo acende amarelo', function (string $grupo) {
    $r = (new Semaforo)->avaliar([relSemItem($grupo, 'positiva')]);

    expect($r['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
})->with(['processos', 'protesto', 'divida', 'fiscal', 'tj_civel', 'trabalhista', 'judicial_federal']);

it('criminal federal positiva acende vermelho; cível federal positiva só amarelo', function () {
    $criminal = (new Semaforo)->avaliar([relSemItem('judicial_federal', 'positiva', 'certidao_trf_criminal')]);
    $civel = (new Semaforo)->avaliar([relSemItem('judicial_federal', 'positiva', 'certidao_trf')]);

    expect(app(LeitorResultados::class)->grupoDe('certidao_trf_criminal'))->toBe('judicial_federal')
        ->and($criminal['cor'])->toBe(RelatorioPedido::SEMAFORO_VERMELHO)
        ->and($criminal['gatilhos'][0]['texto'])->toBe('Certidão criminal positiva: certidao_trf_criminal')
        ->and($civel['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
});

it('CND indeterminada acende amarelo', function () {
    expect((new Semaforo)->avaliar([relSemItem('fiscal', 'indeterminada')])['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO);
});

it('fonte que não respondeu acende amarelo; não consultada não acende', function () {
    expect((new Semaforo)->avaliar([relSemItem('sancao', 'nao_respondeu')])['cor'])->toBe(RelatorioPedido::SEMAFORO_AMARELO)
        ->and((new Semaforo)->avaliar([relSemItem('sancao', 'nao_consultada')])['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE);
});

it('base privada nunca acende, nem positiva nem sem resposta', function () {
    $r = (new Semaforo)->avaliar([relSemItem('privada', 'positiva'), relSemItem('privada', 'nao_respondeu')]);

    expect($r['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE);
});

it('vermelho vem antes do amarelo nos gatilhos', function () {
    $r = (new Semaforo)->avaliar([relSemItem('protesto', 'positiva', 'a'), relSemItem('sancao', 'positiva', 'b')]);

    expect(array_column($r['gatilhos'], 'chave'))->toBe(['b', 'a']);
});

it('o leitor acha o bloco pela chave direta e classifica', function () {
    $l = new LeitorResultados;
    $dados = [
        'certidao_trf_direta' => ['status' => 'Negativa'],
        'cndt' => ['status' => 'Positiva', 'mensagem' => 'Certidão Positiva de Débitos Trabalhistas.'],
        'cnd_federal' => ['status' => 'INDETERMINADO'],
        'ceis' => ['status' => 'Negativa', 'nada_consta' => true],
        'tjsp_esaj_primeiro_grau' => ['status' => 'Positiva', 'registros' => [['processo' => '1']], 'total_registros' => 1],
        'pgfn_devedores' => ['status' => 'Positiva com efeitos de negativa'],
        '_fontes_erro' => ['cnep' => ['status' => 'fatal']],
        '_fontes_excluidas' => ['certidao_tjrs_civel' => ['motivo' => 'falta_dado']],
        'situacao_cadastral' => 'BAIXADA',
    ];

    expect($l->situacao($dados, 'certidao_trf'))->toBe('negativa')
        ->and($l->situacao($dados, 'cndt'))->toBe('positiva')
        ->and($l->situacao($dados, 'cnd_federal'))->toBe('indeterminada')
        ->and($l->situacao($dados, 'ceis'))->toBe('negativa')
        ->and($l->situacao($dados, 'tjsp_esaj_primeiro_grau'))->toBe('positiva')
        ->and($l->situacao($dados, 'pgfn_devedores'))->toBe('negativa')
        ->and($l->situacao($dados, 'cnep'))->toBe('nao_respondeu')
        ->and($l->situacao($dados, 'certidao_tjrs_civel'))->toBe('nao_consultada')
        ->and($l->situacao($dados, 'cadastro'))->toBe('positiva')
        ->and($l->registros($dados, 'tjsp_esaj_primeiro_grau'))->toHaveCount(1)
        ->and($l->grupoDe('certidao_tjsp_falencias'))->toBe('tj_falencia')
        ->and($l->grupoDe('tjsp_esaj_segundo_grau'))->toBe('processos');
});

it('processual sem processos (nao_encontrado) é negativa', function () {
    $dados = ['tjsp_esaj_segundo_grau' => ['status' => 'Não encontrado'], '_fontes_meta' => ['tjsp_esaj_segundo_grau' => ['status' => 'nao_encontrado']]];

    expect((new LeitorResultados)->situacao($dados, 'tjsp_esaj_segundo_grau'))->toBe('negativa');
});

it('certidão restrita ao contribuinte é indeterminada no relatório, nunca negativa', function () {
    $dados = ['cnd_estadual_direta_mg' => ['status' => \App\Support\CertidaoBadge::STATUS_RESTRITA_CONTRIBUINTE]];

    expect((new LeitorResultados)->situacao($dados, 'cnd_estadual_direta_mg'))->toBe('indeterminada');
});

it('cargo público não acende o semáforo do R1', function () {
    $leitor = app(LeitorResultados::class);
    expect($leitor->grupoDe('pep_cgu'))->toBe('politico')
        ->and((new Semaforo)->avaliar([relSemItem('politico', 'positiva', 'pep_cgu')])['cor'])->toBe(RelatorioPedido::SEMAFORO_VERDE)
        ->and(Ficha::assuntoDa('pep_cgu', false))->toBe('politico')
        ->and(Ficha::assuntoDa('ue_sancoes', false))->toBe('sancoes')
        ->and(Ficha::assuntoDa('uk_sancoes', true))->toBe('sancoes');
});

it('listas de sanção e de controle são do grupo sanção', function (string $chave) {
    expect(app(LeitorResultados::class)->grupoDe($chave))->toBe('sancao');
})->with(['ue_sancoes', 'uk_sancoes', 'cepim', 'leniencia', 'ceaf', 'icij_offshore_leaks',
    'tcu_cni_inidoneo', 'tcu_cni_inabilitado', 'tcu_contas_irregulares']);

it('certidão de processos do TCU não é sanção', function () {
    expect(app(LeitorResultados::class)->grupoDe('tcu_cnp'))->toBe('outros');
});
