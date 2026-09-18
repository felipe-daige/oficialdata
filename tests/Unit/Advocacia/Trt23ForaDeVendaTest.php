<?php

use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Monitoramento\TribunalRouter;

/**
 * TRT23 (Mato Grosso) fora de venda — 2026-09-14.
 *
 * A origem pôs um muro anti-robô NOVO na frente da API: o
 * `pje-consulta-api/api/processos/dadosbasicos/{numero}` passou a devolver `200` de 7,5 KB em HTML
 * — *"Making sure you're not a bot!"*, o desafio de prova de trabalho do Anubis
 * (`/.within.website/x/xess/`) — no lugar do JSON.
 *
 * Medido em 4 processos reais do DJEN, direto E pelo proxy residencial: **8 de 8 falharam**. No
 * mesmo minuto o TRT24, vizinho de configuração, devolveu JSON normalmente.
 *
 * 🔴 O breaker não pegou porque a família não tem tráfego: sem consulta, não há série para derrubar
 * a fonte. Vendia monitoramento e vigilância de parte do Mato Grosso que nunca consultariam nada.
 *
 * ⚠️ As duas seguem `pronta()` de propósito — processo já monitorado não fica órfão
 * (`TribunalRouter::vendavel()` barra a VENDA, não a varredura), e o kit de conferência continua
 * rodando. É a mesma regra que o PJe legado usou antes de sair.
 */
it('as duas fontes do TRT23 nao vendem, mas continuam prontas para varrer', function () {
    $registry = app(\App\Services\Consultas\FonteRegistry::class);

    foreach (['trt23_pje_consulta_api_primeiro_grau', 'trt23_pje_consulta_api_segundo_grau'] as $chave) {
        expect(CatalogoFontesAvulsas::emManutencao($chave))
            ->toBeTrue("{$chave} tem de estar fora de venda — a origem exige um desafio que não atravessamos");

        // A classe continua registrada: o que saiu foi a venda.
        expect($registry->get($chave))->not->toBeNull();
    }
});

it('o monitoramento e a vigilancia param de oferecer o Mato Grosso trabalhista', function () {
    $router = app(TribunalRouter::class);

    foreach ([1, 2] as $grau) {
        expect($router->cobreDestino('5.23', $grau))
            ->toBeFalse("TRT23 grau {$grau} não pode ser vendido enquanto a origem recusa a consulta");
        expect($router->cobreDestinoPorDocumento('5.23', $grau))->toBeFalse();
    }
});

it('o card do TRT23 diz ao cliente por que esta fora, sem culpar a consulta', function () {
    foreach (['trt23_pje_consulta_api_primeiro_grau', 'trt23_pje_consulta_api_segundo_grau'] as $chave) {
        $motivo = (string) config("advocacia.catalogo_fontes.{$chave}.motivo_manutencao");

        expect($motivo)->not->toBe('')
            ->and($motivo)->toContain('23ª Região');
    }
});

it('os outros 21 TRTs seguem vendendo — a queda e de UM tribunal, nao da familia', function () {
    $router = app(TribunalRouter::class);

    foreach ([1, 2, 4, 5, 6, 7, 8, 9, 10, 11, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 24] as $n) {
        expect($router->cobreDestino('5.'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 1))
            ->toBeTrue("TRT{$n} não devia ter saído junto");
    }
});
