<?php

namespace App\Services\Api;

/**
 * TJSP, 1º grau (`esaj.tjsp.jus.br/cpopg`) — o maior acervo estadual do país, de graça na origem.
 *
 * Medido em 2026-09-01, `curl` puro do próprio `app-1`, sem proxy, sem browser, sem captcha e sem
 * login: relação por `DOCPARTE` devolveu **1.000 processos** para um CNPJ, 25 por página; cinco
 * fichas seguidas sem pausa responderam `200`. Contra a fixture da fonte paga do mesmo processo,
 * as movimentações vão de 5 para 105.
 */
class EspecificacaoProcessosTjspPrimeiroGrau extends EspecificacaoEsajProcessos
{
    protected function tribunal(): string
    {
        return 'tjsp';
    }

    protected function uf(): string
    {
        return 'SP';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de São Paulo';
    }

    protected function grau(): int
    {
        return 1;
    }
}
