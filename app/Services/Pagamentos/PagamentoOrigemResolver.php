<?php

namespace App\Services\Pagamentos;

use App\Services\Pagamentos\Contracts\PagamentoOrigem;
use App\Services\Pagamentos\Dto\ComprovantePagamento;
use App\Services\Pagamentos\Dto\GuiaPendente;
use Illuminate\Support\Facades\DB;

/**
 * Escolhe o trilho que paga a origem e aplica o teto diário antes de qualquer pagamento.
 *
 * 🔴 O trilho vem do CONFIG, nunca do tribunal: `PagamentoOrigem::para($origem)` recebe o slug do
 * tribunal só porque um trilho futuro (ex.: `btg`) pode precisar de conta bancária diferente por
 * praça — hoje só existe `assistido`, e o `match` não finge que `btg` já existe.
 */
class PagamentoOrigemResolver
{
    public function para(string $origem): PagamentoOrigem
    {
        return match ((string) config('pagamentos.trilho')) {
            // 'btg' entra na Task 11; até lá o resolver não finge que existe.
            default => new PagamentoAssistido,
        };
    }

    /**
     * 🔴 O freio vem ANTES de enfileirar. Enfileirar e barrar depois deixaria a fila do operador
     * cheia de guias que ninguém deve pagar — e alguém pagaria.
     */
    public function pagarComTeto(GuiaPendente $guia): ComprovantePagamento
    {
        $gastoHoje = (float) DB::table('provedor_custos')
            ->whereDate('created_at', today())
            ->where('provedor', 'like', 'custas_%')
            ->sum('custo_reais');

        $teto = (float) config('pagamentos.teto_dia_reais');

        if ($gastoHoje + $guia->valor > $teto) {
            throw new PagamentoRecusado(
                'TETO_DIARIO',
                "Guia de R\$ {$guia->valor} estouraria o teto diário de R\$ {$teto} (já gastos R\$ {$gastoHoje})."
            );
        }

        return $this->para($guia->origem)->pagar($guia);
    }
}
