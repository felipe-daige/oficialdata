<?php

use App\Services\Consultas\Dto\RespostaProvider;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Pdpj\PdpjTransporte;
use App\Services\Consultas\Providers\PdpjProvider;

function trf1PdpjItem(int $i, array $graus = [1]): array
{
    return [
        'numeroProcesso' => sprintf('5%06d-11.2026.4.01.3400', $i), 'siglaTribunal' => 'TRF1',
        'tramitacoes' => array_map(fn ($grau) => [
            'ativo' => true, 'tribunal' => ['sigla' => 'TRF1'], 'grau' => ['numero' => $grau],
            'orgaoJulgador' => ['nome' => "Órgão de {$grau}º grau"],
        ], $graus),
    ];
}

function trf1PdpjPagina(array $itens, int $total, ?array $cursor = null): array
{
    return ['http' => 200, 'corpo' => ['content' => $itens, 'total' => $total, 'searchAfter' => $cursor]];
}

function trf1PdpjConsulta(array $respostas, int $maxima = 20): RespostaProvider
{
    config(['consultas.providers.pdpj.habilitado' => true, 'consultas.providers.pdpj.pagina_maxima' => $maxima]);
    $transporte = Mockery::mock(PdpjTransporte::class);
    $transporte->allows('sessaoValida')->andReturnTrue();
    $transporte->shouldReceive('buscar')->with('11111111111111', '401', Mockery::any())
        ->times(count($respostas))->andReturn(...$respostas);

    return (new PdpjProvider($transporte))->consultar('pdpj/processos/trf1/g2', ['documento' => '11111111111111']);
}

function trf1PdpjBloco(RespostaProvider $resposta): array
{
    $fonte = app(FonteRegistry::class)->get('pdpj_processos_trf1_g2');

    return $fonte->normalizar($resposta->raw, $resposta->status)[$fonte->chave()] ?? [];
}

it('só conclui negativo no TRF1 de segundo grau com a relação completa ou o vazio oficial', function (array $pagina) {
    $r = trf1PdpjConsulta([$pagina]);
    expect($r->status)->toBe('nao_encontrado')
        ->and(trf1PdpjBloco($r))->toMatchArray(['nada_consta' => true, 'sistema_origem' => 'PDPJ'])
        ->and(trf1PdpjBloco($r)['mensagem'])->toContain('TRF1', '2º grau', 'PDPJ');
})->with([
    '404 de ausência' => [['http' => 404, 'corpo' => ['message' => 'Não foram encontrados registros']]],
    'vazio explícito' => [trf1PdpjPagina([], 0)],
    'só primeiro grau' => [trf1PdpjPagina([trf1PdpjItem(1)], 1)],
]);

it('não afirma ausência nem cobra na reserva do TRF1 sem conclusão', function (array $paginas) {
    $r = trf1PdpjConsulta($paginas, count($paginas));
    expect($r->status)->toBe('retry')->and($r->billable)->toBeFalse()->and($r->price)->toBe(0.0)
        ->and(trf1PdpjBloco($r))->toBe([]);
})->with([
    'paginação ausente' => [[trf1PdpjPagina([trf1PdpjItem(1)], 2)]],
    'total contraditório' => [[trf1PdpjPagina([trf1PdpjItem(1)], 0)]],
    'sem tramitação' => [[trf1PdpjPagina([trf1PdpjItem(1, [])], 1)]],
    'sem grau' => [[trf1PdpjPagina([trf1PdpjItem(1, [null])], 1)]],
    'grau não numérico' => [[trf1PdpjPagina([trf1PdpjItem(1, ['2X'])], 1)]],
    'só tramitação em outro tribunal' => [[trf1PdpjPagina([array_replace_recursive(trf1PdpjItem(1, [2]), ['tramitacoes' => [['tribunal' => ['sigla' => 'TRF2']]]])], 1)]],
    'teto sem ocorrência' => [[trf1PdpjPagina(array_map('trf1PdpjItem', range(1, 100)), 101, [100])]],
    '404 após página incompleta' => [[trf1PdpjPagina(array_map('trf1PdpjItem', range(1, 100)), 101, [100]), ['http' => 404, 'corpo' => ['message' => 'Não foram encontrados registros']]]],
    'falha do CNJ' => [[['http' => 503]]],
    'sessão sem resposta' => [[null]],
]);

it('seleciona somente a tramitação do TRF1 em segundo grau depois de uma página de primeiro grau', function () {
    $item = trf1PdpjItem(101, [1, '2']);
    array_unshift($item['tramitacoes'], ['tribunal' => ['sigla' => 'STJ'], 'grau' => ['numero' => 2]]);
    $r = trf1PdpjConsulta([
        trf1PdpjPagina(array_map('trf1PdpjItem', range(1, 100)), 101, [100, 'cursor']),
        trf1PdpjPagina([$item], 101),
    ]);

    $bloco = trf1PdpjBloco($r);
    expect($r->status)->toBe('sucesso')->and($bloco)->toMatchArray([
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
        'relacao_parcial' => false, 'relacao_limitada' => false, 'sistema_origem' => 'PDPJ',
    ])->and($bloco['registros'][0])->toMatchArray(['processo' => $item['numeroProcesso'], 'vara' => 'Órgão de 2º grau'])
        ->and($r->raw['data'][0]['processos'][0])->toMatchArray(['graus' => [2], 'sistema_origem' => 'PDPJ']);
});

it('preserva os confirmados do TRF1 sem contar em dobro e comunica a lacuna à busca nacional', function (array $paginas) {
    $r = trf1PdpjConsulta($paginas);
    $bloco = trf1PdpjBloco($r);

    expect($r->status)->toBe('sucesso')->and($bloco)->toMatchArray([
        'status' => 'Positiva', 'nada_consta' => false, 'total_registros' => 1,
        'relacao_parcial' => true, 'relacao_limitada' => true, 'sistema_origem' => 'PDPJ',
    ])->and($bloco['mensagem'])->toContain('parcial', 'TRF1', 'PDPJ')
        ->and($bloco['registros'])->toHaveCount(1);
})->with([
    'CNJ duplicado' => [[trf1PdpjPagina([trf1PdpjItem(1, [2]), trf1PdpjItem(1, [2])], 2)]],
    'outro processo sem grau' => [[trf1PdpjPagina([trf1PdpjItem(1, [2]), trf1PdpjItem(2, [])], 2)]],
    'corte sem cursor' => [[trf1PdpjPagina([trf1PdpjItem(1, [2])], 10)]],
    'falha na continuação' => [[trf1PdpjPagina([trf1PdpjItem(1, [2]), ...array_map('trf1PdpjItem', range(2, 100))], 101, [100]), ['http' => 503]]],
]);

it('não recompra uma página já lida e nunca transforma o teto em relação integral', function () {
    $r = trf1PdpjConsulta([
        trf1PdpjPagina([trf1PdpjItem(1, [2]), ...array_map('trf1PdpjItem', range(2, 100))], 300, [100]),
        trf1PdpjPagina(array_map('trf1PdpjItem', range(101, 200)), 300, [100]),
    ]);
    expect(trf1PdpjBloco($r))->toMatchArray(['relacao_parcial' => true, 'total_registros' => 1]);
});

it('não envia o documento se o código do tribunal divergir de 4.01', function () {
    config(['consultas.providers.pdpj.habilitado' => true, 'consultas.providers.pdpj.tribunais.trf1.jtr' => '402']);
    $transporte = Mockery::mock(PdpjTransporte::class);
    $transporte->shouldNotReceive('buscar');
    $r = (new PdpjProvider($transporte))->consultar('pdpj/processos/trf1/g2', ['documento' => '11111111111111']);

    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
});

it('só classifica uma tramitação como TRF1 quando o tribunal está explícito', function () {
    $item = trf1PdpjItem(1, [2]);
    unset($item['tramitacoes'][0]['tribunal']);
    $r = trf1PdpjConsulta([trf1PdpjPagina([$item], 1)]);
    expect($r->status)->toBe('retry')->and(trf1PdpjBloco($r))->toBe([]);
});

it('a validação de grau recusa páginas ou cursores inconsistentes sem publicar negativo', function (array $paginas) {
    $r = trf1PdpjConsulta($paginas);
    expect($r->status)->toBe('retry')->and($r->price)->toBe(0.0);
})->with([
    'cursor malformado' => [[trf1PdpjPagina([trf1PdpjItem(1)], 2, ['cursor com espaços'])]],
    'total divergente' => [[trf1PdpjPagina([trf1PdpjItem(1)], 2, [1]), trf1PdpjPagina([trf1PdpjItem(2)], 3)]],
    'total fracionado' => [[['http' => 200, 'corpo' => ['total' => 0.5, 'content' => []]]]],
    '404 contraditório' => [[['http' => 404, 'corpo' => ['total' => 1, 'message' => 'Não foram encontrados registros']]]],
    'CNJ ausente' => [[trf1PdpjPagina([['numeroProcesso' => []]], 1)]],
    'tramitação malformada' => [[trf1PdpjPagina([array_replace(trf1PdpjItem(1), ['siglaTribunal' => ['TRF1']])], 1)]],
]);

it('informa o corte ao alcançar o limite de páginas sem inventar página de compra', function () {
    $r = trf1PdpjConsulta([trf1PdpjPagina([trf1PdpjItem(1, [2])], 101, [1])], 1);
    expect(trf1PdpjBloco($r))->toMatchArray(['status' => 'Positiva', 'relacao_parcial' => true, 'tem_mais_paginas' => false]);
});

it('não reapresenta o antigo vazio parcial como negativo', function () {
    $chave = 'pdpj_processos_trf1_g2';
    $bloco = app(FonteRegistry::class)->get($chave)->normalizar(['data' => [['relacao_parcial' => true, 'processos' => []]]]);
    expect($bloco[$chave])->toMatchArray(['status' => 'INDETERMINADO', 'nada_consta' => false, 'relacao_limitada' => true]);
});
