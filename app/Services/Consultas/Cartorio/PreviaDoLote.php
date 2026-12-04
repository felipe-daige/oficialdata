<?php

namespace App\Services\Consultas\Cartorio;

use App\Jobs\Relatorios\GerarRelatorioJob;
use App\Models\ConsultaLote;
use App\Models\PesquisaPreviaPedido;

/**
 * O desfecho da Pesquisa Prévia que um lote de UMA UF abriu (lote a R$ 0, quem cobra é o pedido de
 * cima: relatório de bens ou pesquisa nacional). Uma regra só para os dois decidirem a devolução.
 */
final class PreviaDoLote
{
    /**
     * Prova de que NADA foi pago no ONR por esta UF: a prévia falhou sem débito, sem pagamento e, se
     * chegou ao portal, com o saldo antes/depois lido; ou o lote fechou sem abrir prévia (fonte excluída
     * ou fatal não faturável antes de enfileirar). Sem prova, não se devolve: o emolumento pode ter saído.
     */
    public static function semPagamento(int $loteId, string $uf): bool
    {
        $origem = self::origem($loteId, $uf);
        if ($origem !== null) {
            return $origem->estado === PesquisaPreviaPedido::FALHA && ! $origem->debitou()
                && $origem->pago_em === null && (float) $origem->valor_pago <= 0
                && ! ($origem->tocouOPortal() && ($origem->saldo_antes === null || $origem->saldo_depois === null));
        }
        $fechado = ConsultaLote::whereKey($loteId)->whereIn('status', ['concluido', 'erro', 'finalizado'])->exists();
        if (! $fechado) {
            return false;
        }
        $dados = GerarRelatorioJob::dadosDosLotes([$loteId]);
        $meta = data_get($dados, '_fontes_meta.pesquisa_previa_bens', []);

        return isset($dados['_fontes_excluidas']['pesquisa_previa_bens'])
            || (($meta['billable'] ?? null) === false && ($meta['status'] ?? null) === 'fatal');
    }

    /** A prévia terminou com resposta do ONR (com ou sem imóvel): paga e entregue, nada a devolver. */
    public static function respondida(int $loteId, string $uf): bool
    {
        $origem = self::origem($loteId, $uf);

        return $origem !== null && in_array($origem->estado, [PesquisaPreviaPedido::RESPONDIDO, PesquisaPreviaPedido::VAZIO], true);
    }

    private static function origem(int $loteId, string $uf): ?PesquisaPreviaPedido
    {
        return PesquisaPreviaPedido::where('referencia_tipo', 'consulta_lote')->where('referencia_id', $loteId)
            ->where('uf', strtoupper($uf))->first();
    }
}
