<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte de duas etapas que sabe reconhecer, num ERRO da etapa 2, o estado "a origem ainda não
 * emitiu" — que é transitório e deve virar nova conferência, não falha terminal.
 *
 * O motor (`CertidaoPedidoService::conferir`) desiste do pedido quando a etapa 2 volta com status
 * diferente de `sucesso`, porque falha determinística re-tentada só repete o erro e fatura de novo.
 * Algumas origens, porém, sinalizam "ainda em processamento" **usando um código de erro**, e aí
 * desistir joga fora um documento que ia ser emitido — depois de o cliente ter pago.
 *
 * Dois casos medidos, e o segundo é o caro:
 *
 * - **TJRJ**: devolve `erro_participante` com "Pré Análise" enquanto não emite.
 * - **RI Digital/ONR — certidão de inteiro teor** (2026-08-12, pedido `P26080439871D`): durante as
 *   ~4 h úteis de fila do cartório, `certid/download` responde **`612`** com
 *   *"O pedido ainda está com o status 'Em Aberto'."*. O `612` é classificado como
 *   `nao_encontrado`, um estado TERMINAL — sem este contrato o motor encerraria como falha um
 *   pedido em fila e estornaria o cliente, **enquanto o emolumento de R$ 76,98 já saiu e o cartório
 *   não devolve**. Pior: não existe `certid/lista`, então o `numero_pedido` descartado não tem como
 *   ser reencontrado pela API.
 *
 * 🔴 Casar por MENSAGEM, nunca pelo código. O mesmo `612` significa de verdade "não existe" em
 * praticamente todas as outras fontes, e tratá-lo como pendente em geral faria o motor conferir
 * para sempre um documento que nunca vai existir.
 *
 * Antes deste contrato a escotilha existia presa a `instanceof FonteCertidaoInfoSimples`, o que
 * deixava de fora qualquer fonte de outra hierarquia — inclusive a família `registradores/*`, que
 * herda de `FonteDadosInfoSimples`.
 */
interface FonteEtapa2Processando
{
    /**
     * `true` quando o erro da etapa 2 é, na verdade, "ainda em processamento na origem" — o motor
     * então consome uma conferência (com backoff e teto) em vez de falhar o pedido.
     *
     * @param  array  $raw  resposta crua do provedor (`errors`, `code`, `data`)
     */
    public function etapa2AindaProcessando(array $raw): bool;
}
