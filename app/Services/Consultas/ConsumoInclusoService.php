<?php

namespace App\Services\Consultas;

use App\Models\Processo;
use App\Support\Consultas\EixoFranquia;
use Carbon\CarbonInterface;

/**
 * Quanto das franquias do plano já foi consumido no ciclo (D13, D16 — 2026-09-14).
 *
 * 🔴 As duas franquias se contam em lugares DIFERENTES, e a diferença é estrutural:
 *
 * - **Consultas** no ledger `franquia_consumos` (via `FranquiaCota`), somando as `unidades` das
 *   células VENDIDAS dentro da cota. É lá que existe uma linha por célula coberta, gravada por
 *   `FranquiaCota::reservar()` na hora em que o lote sai.
 * - **Processos** na tabela `processos`, porque a varredura AGRUPA processos por chamada
 *   (`VarrerProcessosMonitoradosCommand` mede "processos por chamada" como alavanca de margem).
 *   Uma chamada pode cobrir processos de contas diferentes; contar franquia ali seria ambíguo por
 *   construção — e o cliente descobriria o limite na fatura, não ao ativar o 101º processo.
 */
class ConsumoInclusoService
{
    /**
     * Consultas inclusas já usadas no ciclo, em unidades COM PESO.
     *
     * 🔴 Lê o ledger da FRANQUIA (`franquia_consumos`), não o de custo. Medido em 2026-09-30:
     * `provedor_custos.preco_cliente_reais` é sempre nulo (ninguém chama `precoCliente()`), e
     * robô próprio sem custo não grava linha — a contagem antiga devolvia 0 para sempre.
     */
    public function consultasUsadas(int $accountId, CarbonInterface $desde): int
    {
        return app(FranquiaCota::class)->usado($accountId, EixoFranquia::CONSULTAS, $desde);
    }

    /**
     * Processos monitorados da conta.
     *
     * Os mais ANTIGOS são os inclusos, quando o limite é alcançado — ordem determinística,
     * explicável ao cliente e estável quando ele ativa e desativa processos.
     */
    public function processosMonitorados(int $userId): int
    {
        return Processo::where('user_id', $userId)->where('monitorado', true)->count();
    }
}
