<?php

/*
 * O app-test monta o `.env` de PRODUÇÃO e está na mesma rede docker dos robôs. Em 20/10/2026 isso
 * custou R$ 177,04 de verdade: um teste de inteiro teor que só falseava a InfoSimples seguiu o
 * caminho próprio até o `rpa-onr` de produção, com o `RPA_TOKEN` real, e o robô protocolou dois
 * inteiros teores e uma visualização de matrícula (P26100582834D, VM031395802, P26100582897D) que
 * não existem em banco nenhum de produção — a trilha não tinha como mostrá-los.
 *
 * O token falso não muda a "veracidade" do `rpa.token` (vazio desliga as fontes de robô e mudaria
 * o caminho dos testes); só garante que qualquer chamada que escape do `Http::fake` toma `401`.
 */
it('a suíte nunca carrega o RPA_TOKEN de produção', function () {
    $real = (string) env('RPA_TOKEN', '');

    expect(config('rpa.token'))->toBeString()->not->toBe('');

    if ($real !== '') {
        expect(config('rpa.token'))->not->toBe($real);
    }
});
