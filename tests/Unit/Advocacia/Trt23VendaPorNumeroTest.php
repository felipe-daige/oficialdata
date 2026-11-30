<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\TribunalRouter;

/**
 * TRT23 (Mato Grosso): venda POR NÚMERO, aberta em 2026-10-16 com OK do dono.
 *
 * Ficou fora de venda de 2026-09-14 a 2026-10-16: a origem pôs o Anubis (desafio de prova de
 * trabalho) na frente da `pje-consulta-api` e 8 de 8 consultas reais falharam, sem o breaker pegar
 * porque a família não tinha tráfego. Voltou com o passaporte renovado pelo `pje:anubis-renovar`,
 * ficha real provada nos dois graus (docs/provedores/trt23/README.md). Este arquivo era o
 * `Trt23ForaDeVendaTest`, que travava a decisão anterior.
 */
beforeEach(function () {
    // A família PJe KZ exige a saída residencial, que é do `.env` de produção. Nada sai daqui: os
    // testes só perguntam ao catálogo e ao roteador.
    config()->set('rpa.proxy_residencial', ['ativo' => true, 'host' => 'proxy-sintetico.example', 'porta' => 8080, 'usuario' => '', 'senha' => '']);
});

it('as duas fontes do TRT23 voltaram à venda e seguem registradas', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    foreach (['trt23_pje_consulta_api_primeiro_grau', 'trt23_pje_consulta_api_segundo_grau'] as $chave) {
        expect(CatalogoFontesAvulsas::emManutencao($chave))->toBeFalse("{$chave} reabriu em 16/10/2026")
            ->and($registry->get($chave))->not->toBeNull();
    }
});

it('o TRT23 é coberto por número nos dois graus, e nunca por documento', function () {
    $router = app(TribunalRouter::class);

    foreach ([1, 2] as $grau) {
        expect($router->cobreDestino('5.23', $grau))->toBeTrue("TRT23 grau {$grau} vende por número")
            // Busca por CPF/CNPJ não existe sem login de advogado: descoberta segue por DJEN e CEAT.
            ->and($router->cobreDestinoPorDocumento('5.23', $grau))->toBeFalse();
    }
});

it('em manutenção, o monitoramento para de oferecer o TRT23 sem derrubar os outros TRTs', function () {
    // O freio que serviu em setembro continua valendo: um tribunal sai sozinho, não a família.
    config()->set('advocacia.fontes_em_manutencao', [
        ...(array) config('advocacia.fontes_em_manutencao', []),
        'trt23_pje_consulta_api_primeiro_grau', 'trt23_pje_consulta_api_segundo_grau',
    ]);
    $router = app(TribunalRouter::class);

    expect($router->cobreDestino('5.23', 1))->toBeFalse()
        ->and($router->cobreDestino('5.23', 2))->toBeFalse();

    foreach ([1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 24] as $n) {
        expect($router->cobreDestino('5.'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 1))
            ->toBeTrue("TRT{$n} não devia ter saído junto");
    }
});

it('o card do TRT23 diz ao cliente o motivo quando está fora, sem culpar a consulta', function () {
    foreach (['trt23_pje_consulta_api_primeiro_grau', 'trt23_pje_consulta_api_segundo_grau'] as $chave) {
        expect((string) config("advocacia.catalogo_fontes.{$chave}.motivo_manutencao"))->toContain('23ª Região');
    }
});
