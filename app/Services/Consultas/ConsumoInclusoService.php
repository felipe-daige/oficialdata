<?php

namespace App\Services\Consultas;

use App\Models\Processo;
use App\Models\ProvedorCusto;
use App\Support\Consultas\PesoConsulta;
use Carbon\CarbonInterface;

/**
 * Quanto das franquias do plano já foi consumido no ciclo (D13, D16 — 2026-09-14).
 *
 * 🔴 As duas franquias se contam em lugares DIFERENTES, e a diferença é estrutural:
 *
 * - **Consultas** no ledger `provedor_custos`, somando o PESO das chamadas cobradas a R$ 0. É lá
 *   que existe uma linha por chamada, de todos os provedores.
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
     * `preco_cliente_reais = 0` é o que define "inclusa": o que foi VENDIDO não gasta franquia, e
     * o cliente não queima consulta inclusa naquilo que comprou.
     *
     * ⚠️ Linha com preço `null` (caminho que ainda não informa o preço praticado) NÃO conta. Erra
     * a favor do cliente, nunca contra — o inverso cobraria franquia por chamada que ele pagou.
     */
    public function consultasUsadas(int $accountId, CarbonInterface $desde): int
    {
        return ProvedorCusto::query()
            ->where('account_id', $accountId)
            ->where('preco_cliente_reais', 0)
            ->where('origem', 'consulta')
            ->where('created_at', '>=', $desde)
            ->pluck('fonte_chave')
            ->sum(fn (?string $chave) => $chave === null ? 1 : PesoConsulta::de($chave));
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
