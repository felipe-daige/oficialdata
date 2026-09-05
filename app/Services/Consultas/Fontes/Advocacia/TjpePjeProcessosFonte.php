<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJPE — acervo PJe, lido da consulta pública pelo container de RPA. R$ 0,00.
 *
 * 🔴 **Cobertura NOVA.** Pernambuco não existe no catálogo da InfoSimples — não havia como
 * consultar nem monitorar processo daqui a preço nenhum. Entra na vitrine pelo mesmo motivo do
 * TJMA: sem card, a cobertura ficaria só no monitoramento e ninguém conseguiria comprá-la.
 *
 * ## Medido em 2026-09-02
 *
 * Busca real por CNPJ, via proxy BR: **30 processos** com o Banco do Brasil e 30 com a Telefônica.
 *
 * ⚠️ **O caminho é `/1g/`, não `/pje/`** — a URL padrão da família devolve outra coisa aqui.
 *
 * ⚠️ **Balanceador com nós DESIGUAIS.** A mesma URL devolve ora a tela completa, ora uma sem o
 * formulário: três buscas seguidas deram falha-sucesso-sucesso. O módulo do container recarrega
 * uma vez antes de desistir, o que cai noutro nó e resolve. Sem isso, o tribunal seria declarado
 * indisponível em cerca de uma consulta a cada três.
 */
class TjpePjeProcessosFonte extends PjeProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjpe_pje_processos';
    }

    protected function tribunal(): string
    {
        return 'tjpe';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Justiça de Pernambuco';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Estadual de Pernambuco. */
    public function tribunaisAtendidos(): array
    {
        return ['8.17'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
