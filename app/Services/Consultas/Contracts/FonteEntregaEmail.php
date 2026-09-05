<?php

namespace App\Services\Consultas\Contracts;

/**
 * Fonte de certidão em 2 etapas cuja etapa 2 chega por E-MAIL, não por re-consulta de protocolo
 * (docs/verticais/advocacia/certidoes.md). Ex.: TRF unificada/CJF — aceita o pedido e manda
 * o PDF na caixa de SISTEMA em até ~6h; não há endpoint de `obter` pra pollar.
 *
 * O motor, ao ver a etapa 1 aceita mas ainda não emitida (status "Em andamento"), cria um
 * `CertidaoPedido` com `entrega=email`. A ingestão IMAP (`CertidaoEmailIngestor`) casa o e-mail
 * que chega com o pedido pelas chaves de `correlacaoEmail` e o finaliza.
 */
interface FonteEntregaEmail extends Fonte
{
    /**
     * Chaves de correlação p/ casar o e-mail recebido com este pedido. Ex.: tribunal, documento do
     * alvo, e (quando houver) protocolo. Vazio = não dá pra correlacionar (não cria pedido e-mail).
     *
     * @param  array  $alvo  alvo consultado
     * @param  array  $bloco  bloco normalizado da etapa 1 (status "Em andamento")
     * @return array<string, string>
     */
    public function correlacaoEmail(array $alvo, array $bloco): array;

    /** Dias até considerar que o e-mail não vai chegar (timeout → falha o pedido). */
    public function prazoEmailDias(): int;
}
