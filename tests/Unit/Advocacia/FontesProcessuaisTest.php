<?php

use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\Trf2ProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\Trf5ProcessosFonte;
use App\Services\Consultas\Fontes\Advocacia\TseProcessosFonte;

beforeEach(function () {
    config()->set('consultas.infosimples_ativo', true);
    config()->set('consultas.providers.infosimples.token', 'test-token');
    config()->set('advocacia.fontes_pf_liberadas', []);
    config()->set('advocacia.fontes_publicas_liberadas', []);
});

test('consultas processuais ficam registradas mas gated ate a validacao publica', function () {
    $registry = app(FonteRegistry::class);
    $chaves = ['trf2_processos', 'tse_processos', 'trf5_processos'];

    foreach ($chaves as $chave) {
        expect($registry->get($chave))->not->toBeNull()
            ->and($registry->get($chave)->pronta())->toBeFalse()
            // Vitrine anuncia PF/PJ, execução fica PJ-only ate o smoke PF liberar.
            ->and($registry->get($chave)->aceitaPessoa())->toBe(['PJ']);
    }

    config()->set('advocacia.fontes_publicas_liberadas', $chaves);

    foreach ($chaves as $chave) {
        expect($registry->get($chave)->pronta())->toBeTrue();
    }
});

test('TRF2 processos (eproc) normaliza lista de processos por parte e ausencia', function () {
    $fonte = new Trf2ProcessosFonte;

    // Base params: so o cnpj (chave natural de busca).
    expect($fonte->params([
        'tipo_pessoa' => 'PJ',
        'documento' => '19.131.243/0001-97',
    ]))->toBe(['cnpj' => '19131243000197']);

    // Shape do painel (2026-07-25): processos_lista[] com numero_processo/autor/reu/assunto/
    // ultimo_evento; assunto/ultimo_evento vem vazios na lista (so preenchem no drill 'processo').
    $positiva = $fonte->normalizar(['data' => [[
        'processos_lista' => [
            ['numero_processo' => '0001', 'autor' => 'A', 'reu' => 'B', 'assunto' => '', 'ultimo_evento' => '', 'segredo' => 'nao persistir'],
            ['numero_processo' => '0002', 'autor' => 'C', 'reu' => 'D', 'assunto' => '', 'ultimo_evento' => ''],
        ],
        'processo' => ['situacao' => 'BAIXADO', 'relator' => 'drill do 1º, nao usado'],
    ]]], 'sucesso');

    expect($positiva['trf2_processos']['status'])->toBe('Positiva')
        ->and($positiva['trf2_processos']['total_registros'])->toBe(2)
        ->and($positiva['trf2_processos']['registros'][0])->not->toHaveKey('segredo')
        ->and($positiva['trf2_processos']['registros'][0])->toHaveKey('numero_processo')
        ->and($positiva['trf2_processos']['registros'][0])->toHaveKey('ultimo_evento');

    // 612 / sem processos = nada consta = Negativa.
    $negativa = $fonte->normalizar([], 'nao_encontrado');
    expect($negativa['trf2_processos']['status'])->toBe('Negativa')
        ->and($negativa['trf2_processos']['nada_consta'])->toBeTrue()
        ->and($negativa['trf2_processos']['total_registros'])->toBe(0);
});

test('TSE PJe le a chave processos e TRF5 le lista_processos_encontrados', function () {
    $tse = new TseProcessosFonte;
    $trf5 = new Trf5ProcessosFonte;

    $tseRes = $tse->normalizar(['data' => [[
        'processos' => [
            ['numero_processo' => '9', 'classe_judicial' => 'RE', 'assunto_principal' => 'Eleitoral', 'uf' => 'DF', 'instancia' => '2', 'data_hora_ultimo_movimento' => '2026-01-01'],
        ],
    ]]], 'sucesso');
    // Shape do painel (2026-07-25): lista_processos_encontrados[] com processo/classe/partes/
    // ultimo_movimento/datahora_movimento + primeiro_processo_listado{} (drill fora do resumo).
    $trf5Res = $trf5->normalizar(['data' => [[
        'lista_processos_encontrados' => [
            ['processo' => '7', 'classe' => 'AC111-CE', 'partes' => [['parte_tipo' => 'APTE', 'parte_nome' => 'X']], 'ultimo_movimento' => 'Concluso', 'datahora_movimento' => '11/11/1111 11:11'],
        ],
        'primeiro_processo_listado' => ['tipo_processo' => 'drill nao usado'],
    ]]], 'sucesso');

    expect($tseRes['tse_processos']['status'])->toBe('Positiva')
        ->and($tseRes['tse_processos']['total_registros'])->toBe(1)
        ->and($tseRes['tse_processos']['registros'][0]['classe_judicial'])->toBe('RE')
        ->and($trf5Res['trf5_processos']['status'])->toBe('Positiva')
        ->and($trf5Res['trf5_processos']['total_registros'])->toBe(1)
        ->and($trf5Res['trf5_processos']['registros'][0]['processo'])->toBe('7');
});

test('lista processual nao trunca a relacao em 20 (parte com muitos processos)', function () {
    // Dor "1 CNPJ, muitos processos": a relação vem inteira numa chamada e o teto processual (200)
    // não pode cortar em 20 como as listas de sanção. total_registros sempre honesto.
    config()->set('consultas.lista_max_registros_processual', 200);

    $processos = [];
    for ($i = 1; $i <= 50; $i++) {
        $processos[] = ['numero_processo' => (string) $i, 'autor' => 'A', 'reu' => 'B', 'assunto' => '', 'ultimo_evento' => ''];
    }

    $res = (new Trf2ProcessosFonte)->normalizar(['data' => [['processos_lista' => $processos]]], 'sucesso');

    expect($res['trf2_processos']['total_registros'])->toBe(50)
        ->and($res['trf2_processos']['registros'])->toHaveCount(50)
        ->and($res['trf2_processos']['registros'][49]['numero_processo'])->toBe('50');

    // O teto ainda existe: acima dele a relação é capada, mas a CONTAGEM continua completa.
    config()->set('consultas.lista_max_registros_processual', 10);
    $res2 = (new Trf2ProcessosFonte)->normalizar(['data' => [['processos_lista' => $processos]]], 'sucesso');
    expect($res2['trf2_processos']['total_registros'])->toBe(50)
        ->and($res2['trf2_processos']['registros'])->toHaveCount(10);
});

test('o teto processual maior vale para Trf5 e Tse (mesmo trait), nao so Trf2', function () {
    // Trf5/Tse compartilham o trait RelacaoProcessualCompleta — o teto de 200 tem que valer nas 3,
    // senão a relação volta a truncar em 20 (default do FonteListaInfoSimples) sem ninguém notar.
    config()->set('consultas.lista_max_registros_processual', 200);

    $trf5Lista = [];
    $tseLista = [];
    for ($i = 1; $i <= 40; $i++) {
        $trf5Lista[] = ['processo' => (string) $i, 'classe' => 'AC', 'partes' => [], 'ultimo_movimento' => '', 'datahora_movimento' => ''];
        $tseLista[] = ['numero_processo' => (string) $i, 'classe_judicial' => 'RE', 'assunto_principal' => '', 'uf' => 'DF', 'instancia' => '2', 'data_hora_ultimo_movimento' => ''];
    }

    $trf5 = (new Trf5ProcessosFonte)->normalizar(['data' => [['lista_processos_encontrados' => $trf5Lista]]], 'sucesso');
    $tse = (new TseProcessosFonte)->normalizar(['data' => [['processos' => $tseLista]]], 'sucesso');

    expect($trf5['trf5_processos']['registros'])->toHaveCount(40)
        ->and($trf5['trf5_processos']['total_registros'])->toBe(40)
        ->and($tse['tse_processos']['registros'])->toHaveCount(40)
        ->and($tse['tse_processos']['total_registros'])->toBe(40);
});
