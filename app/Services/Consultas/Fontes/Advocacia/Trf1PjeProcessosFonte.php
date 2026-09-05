<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF1 — acervo PJe da 1ª Região, 1º grau. R$ 0,00.
 *
 * 🔴 **O maior ganho isolado desta família: a 1ª Região cobre TREZE estados mais o Distrito
 * Federal** (AC, AM, AP, BA, DF, GO, MA, MG, MT, PA, PI, RO, RR e TO). Uma fonte, catorze unidades
 * da federação na Justiça Federal.
 *
 * 🔴 E é buraco conhecido do catálogo pago: `docs/produtos/monitoramento-processos/expansao-tribunais.md`
 * registra que a InfoSimples atende 5 das 6 federais. Aqui a origem é gratuita e nossa.
 *
 * ## Medido em 2026-09-02
 *
 * Busca real por CNPJ, via proxy BR: **30 processos** para a Telefônica, com números federais
 * legítimos (`0031082-64.2003.4.01.3400 - Telefonia`, `0011078-69.2004.4.01.3400 - Interdição`).
 *
 * ⚠️ **A busca é LENTA (~25 s)** — é o acervo de catorze unidades sendo varrido. Foi ela que
 * obrigou a subir `esperaResultadoMs` de 20 s para 45 s: com o teto curto, este tribunal dava
 * `TIMEOUT` e teria sido declarado morto funcionando perfeitamente.
 *
 * ⚠️ **A ficha NÃO está sob `/pje/`** — o TRF1 serve em `/consultapublica/`. Cravar o prefixo no
 * regex do link filtrava todos os itens fora e devolvia `VAZIO` num tribunal com 30 processos.
 */
class Trf1PjeProcessosFonte extends PjeProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf1_pje_processos';
    }

    protected function tribunal(): string
    {
        return 'trf1';
    }

    protected function estadoPorExtenso(): string
    {
        return 'Regional Federal da 1ª Região';
    }

    /**
     * Segmento `J.TR` do CNJ para a Justiça Federal da 1ª Região.
     *
     * `4.01` cobre AC, AM, AP, BA, DF, GO, MA, MG, MT, PA, PI, RO, RR e TO — a competência é
     * federal, então o segmento não se divide por estado como na Justiça Estadual.
     */
    public function tribunaisAtendidos(): array
    {
        return ['4.01'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
