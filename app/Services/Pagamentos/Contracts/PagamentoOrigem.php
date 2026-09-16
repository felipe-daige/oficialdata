<?php

namespace App\Services\Pagamentos\Contracts;

use App\Services\Pagamentos\Dto\ComprovantePagamento;
use App\Services\Pagamentos\Dto\GuiaPendente;

/**
 * Quem paga a ORIGEM quando o pedido só existe depois da guia compensada.
 *
 * 🔴 O trilho fica atrás deste contrato porque TJPR, TJBA e TJCE têm formulários e prazos
 * diferentes, e o banco que paga vai mudar sem que nenhuma fonte saiba. Spec:
 * docs/plataforma/pagamento-de-custas.md.
 */
interface PagamentoOrigem
{
    public function nome(): string;

    /** Paga, ou lança `PagamentoRecusado`. Nunca devolve "talvez" — quem chama vai protocolar. */
    public function pagar(GuiaPendente $guia): ComprovantePagamento;
}
