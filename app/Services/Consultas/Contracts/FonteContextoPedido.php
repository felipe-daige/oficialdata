<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte de 2 etapas cuja ETAPA 2 não devolve o que identifica o objeto pedido — e por isso precisa
 * carregar o contexto do alvo da etapa 1 até o resultado final.
 *
 * Caso que forçou o contrato (lote #301, 2026-08-11): `registradores/matric/download` responde
 * `informacoes_conta` + `site_receipt` e nada mais. O `mapearObter()` só enxerga essa resposta,
 * então o bloco final saía com `identificadores: []` e `dados: []` — um PDF de R$ 44,00 sem
 * matrícula, sem cartório e sem protocolo na tela. Três consequências medidas:
 *
 * 1. O cliente não sabe de qual imóvel é o documento (dois pedidos no mesmo lote = dois cards
 *    idênticos).
 * 2. `ResultadoDetalhePresenter::blocoTemConteudo()` dá `false` num bloco sem item preenchido, o
 *    lote passa a anunciar "1 sem fontes de regularidade" e a coluna N/CONSULT. conta 1 — a análise
 *    contradizendo o SUCESSO exibido ao lado.
 * 3. Sem matrícula+cartório gravados não há como reconciliar o bloqueio de pedido duplicado do ONR,
 *    que vale para a nossa conta PJ inteira.
 *
 * O contexto é CONGELADO na etapa 1 (`certidao_pedidos.alvo_contexto`): o alvo pode ser editado
 * depois e a tabela de emolumento muda por ato do estado. O que foi pedido e pago naquele instante
 * é o que tem valor probatório.
 */
interface FonteContextoPedido
{
    /**
     * Campos do alvo a congelar no pedido — só o que a etapa 2 não devolve e o card/reconciliação
     * precisam. Nunca credencial: a linha é lida por tela e por export.
     */
    public function contextoPedido(array $alvo): array;

    /**
     * Injeta contexto + correlação no bloco final da etapa 2, antes de ele virar card e registro.
     *
     * Idempotente por contrato: o caminho de retomada (`DISPONIVEL` → `finalizar`) reaplica isto
     * sobre um bloco já enriquecido.
     *
     * @param  array  $bloco  saída do `mapearObter()`
     * @param  array  $contexto  o que `contextoPedido()` congelou na etapa 1
     * @param  array  $correlacao  o que `extrairCorrelacao()` guardou (protocolo, nº do pedido...)
     */
    public function enriquecerBloco(array $bloco, array $contexto, array $correlacao): array;
}
