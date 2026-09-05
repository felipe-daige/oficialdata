<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMA — acervo PJe, lido da consulta pública pelo container de RPA. R$ 0,00.
 *
 * 🔴 **Cobertura NOVA.** O Maranhão não existe no catálogo da InfoSimples — não havia como
 * monitorar processo daqui a preço nenhum. Diferente do TJMG, esta fonte não divide tribunal com
 * nenhuma paga, então ENTRA na vitrine: fora dela, a cobertura estaria construída, no ar para o
 * monitoramento e impossível de comprar na consulta avulsa. Foi exatamente o que aconteceu com o
 * TJAL até 2026-09-02.
 *
 * ## Medido em 2026-09-02
 *
 * Chromium no `oficialdata-rpa-1`, via proxy BR, CNPJ `02558157000162`: **30 processos** na
 * relação, com o MESMO módulo do TJMG e sem uma linha de ajuste — a tela do PJe é a mesma.
 *
 * ✅ Captcha desligado, conferido a cada consulta pelo container.
 *
 * ⚠️ **Só o 1º grau.** O 2º grau do PJe é outro endereço e não passou por smoke; declarar grau 2
 * sem medição faria o `TribunalRouter` prometer o que ninguém verificou.
 */
class TjmaPjeProcessosFonte extends PjeProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjma_pje_processos';
    }

    protected function tribunal(): string
    {
        return 'tjma';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Justiça do Maranhão';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual do Maranhão. */
    public function tribunaisAtendidos(): array
    {
        return ['8.10'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
