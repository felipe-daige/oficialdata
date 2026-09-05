<?php

use App\Services\Rpa\Dto\PesquisaPreviaResultado;
use App\Services\Rpa\EstadoLeitura;
use App\Services\Rpa\RpaClient;
use App\Services\Rpa\RpaPesquisaPreviaAdapter;

/**
 * O mapper PNB->DTO da F2, provado contra o JSON REAL do smoke pago de 2026-08-19
 * (docs/plataforma/rpa/onr-ridigital.md §2.5). Nenhuma chamada, nenhum custo.
 */
function adapter(): RpaPesquisaPreviaAdapter
{
    return new RpaPesquisaPreviaAdapter(app(RpaClient::class));
}

/** O payload exato que o PNB devolveu no smoke (JOAO SALOMAO, SP, matrícula 173267). */
function resultadoRealDoSmoke(): array
{
    return ['result' => [
        'pesquisa_slug' => 'a885bf92-fc19-41d9-91f7-8f33f0826d6d',
        'protocolo' => 'PB260800060888',
        'cpf_cnpj_pesquisado' => '44227304873',
        'nome_solicitante' => 'GUILHERME RIGONATI ROCHA',
        'nome_pesquisado' => 'JOAO PEDRO SCOZZAFAVE SALOMAO',
        'data_pesquisa' => '2026-08-19 04:20:31',
        'status_pesquisa' => 'Respondido',
        'gerou_ocorrencia' => true,
        'itens' => [[
            'uf' => 'SP',
            'cartorio' => '4º OFICIAL DE REGISTRO DE IMÓVEIS DA COMARCA DE SÃO PAULO - SP',
            'matricula' => '173267',
            'gerou_ocorrencias' => true,
            'acervo_incompleto' => false,
            'cns' => '113498',
            'indisponivel' => false,
        ]],
        'total_itens' => 1,
    ]];
}

it('🔴 traduz o smoke real em SUCESSO com a matrícula 173267', function () {
    $r = adapter()->mapearResultado(resultadoRealDoSmoke());

    expect($r)->toBeInstanceOf(PesquisaPreviaResultado::class)
        ->and($r->estado)->toBe(EstadoLeitura::SUCESSO)
        ->and($r->protocolo)->toBe('PB260800060888')
        ->and($r->idPesquisa)->toBe('a885bf92-fc19-41d9-91f7-8f33f0826d6d')
        ->and($r->ocorrencias)->toHaveCount(1);

    $o = $r->ocorrencias[0];
    expect($o->matricula)->toBe('173267')
        ->and($o->idCartorio)->toBe(113498)  // CNS vira idCartorio
        ->and($o->nomeCartorio)->toContain('4º OFICIAL')
        ->and($o->estado())->toBe(EstadoLeitura::SUCESSO);
});

it('🔴 nenhum monetário é inventado no resultado — todos null, nunca zero', function () {
    $r = adapter()->mapearResultado(resultadoRealDoSmoke());

    expect($r->vlPesquisa)->toBeNull()
        ->and($r->vlTaxaAdmin)->toBeNull()
        ->and($r->vlTaxaIss)->toBeNull()
        ->and($r->vlTotal)->toBeNull()
        ->and($r->totalConferido())->toBeNull();
});

it('a matrícula do smoke pode alimentar bens_encontrados', function () {
    $r = adapter()->mapearResultado(resultadoRealDoSmoke());

    expect($r->ocorrenciasComMatricula())->toHaveCount(1)
        ->and($r->ocorrenciasComMatricula()[0]->matricula)->toBe('173267');
});

describe('três estados, nunca dois', function () {
    it('Respondido + sem ocorrência = VAZIO (o "nada consta" legítimo)', function () {
        $p = resultadoRealDoSmoke();
        $p['result']['gerou_ocorrencia'] = false;
        $p['result']['itens'] = [];

        expect(adapter()->mapearResultado($p)->estado)->toBe(EstadoLeitura::VAZIO);
    });

    it('🔴 ainda Processando = FALHA, jamais VAZIO', function () {
        $p = resultadoRealDoSmoke();
        $p['result']['status_pesquisa'] = 'Processando';

        expect(adapter()->mapearResultado($p)->estado)->toBe(EstadoLeitura::FALHA);
    });

    it('🔴 cartório indisponível que devolve zero é FALHA daquele cartório, não VAZIO', function () {
        $p = resultadoRealDoSmoke();
        $p['result']['gerou_ocorrencia'] = false;
        $p['result']['itens'] = [[
            'uf' => 'SP', 'cartorio' => 'RI fora do ar', 'matricula' => null,
            'gerou_ocorrencias' => false, 'acervo_incompleto' => false,
            'cns' => '999', 'indisponivel' => true,
        ]];

        $r = adapter()->mapearResultado($p);
        // A pesquisa como um todo "não gerou ocorrência" = VAZIO, mas o ITEM indisponível é FALHA:
        // seu zero não é confiável.
        expect($r->ocorrencias[0]->qtdeOcorrencias)->toBeNull()
            ->and($r->ocorrencias[0]->estado())->toBe(EstadoLeitura::FALHA);
    });

    it('status desconhecido cai em FALHA', function () {
        $p = resultadoRealDoSmoke();
        $p['result']['status_pesquisa'] = 'Cancelado';

        expect(adapter()->mapearResultado($p)->estado)->toBe(EstadoLeitura::FALHA);
    });
});

it('falha declarada pelo container não é traduzida como resultado', function () {
    $r = adapter()->mapearResultado(['estado' => 'FALHA', 'codigo' => 'SESSAO_EXPIRADA', 'mensagem' => 'caiu']);

    expect($r->estado)->toBe(EstadoLeitura::FALHA)
        ->and($r->codigoErro)->toBe('SESSAO_EXPIRADA')
        ->and($r->ocorrencias)->toBe([]);
});

it('acervo_incompleto marca a cobertura do cartório', function () {
    $p = resultadoRealDoSmoke();
    $p['result']['itens'][0]['acervo_incompleto'] = true;

    expect(adapter()->mapearResultado($p)->ocorrencias[0]->ultimaAtualizacao)->toBe('acervo_incompleto');
});
