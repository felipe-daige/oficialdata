<?php

namespace App\Services\Relatorios;

use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;

/** Ausência de documento ou protocolo não comprova ausência de pagamento. */
class PagamentoCartorioRelatorio
{
    public function naoFoiPago(RelatorioPedido $pedido): bool
    {
        if ($pedido->tipo !== 'imovel' || filled(data_get($pedido->composicao, 'opcoes.acervo.path'))) {
            return true;
        }
        $ids = $pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO);
        if ($ids === []) {
            return true;
        }
        if (CartorioDocumentoPedido::whereIn('consulta_lote_id', $ids)->where('origem', CartorioDocumentoPedido::ORIGEM_PROTOCOLO)->exists()
            || ProvedorCusto::whereIn('consulta_lote_id', $ids)->whereIn('fonte_chave', ['registradores_matricula', 'registradores_matricula_direta'])
                ->where('billable', true)->where('custo_reais', '>', 0)->exists()) {
            return false;
        }
        $intencoes = CertidaoPedido::whereIn('consulta_lote_id', $ids)->where('tipo', 'registradores_matricula')->get();
        foreach ($intencoes as $intencao) {
            if (filled(data_get($intencao->correlacao, 'numero_pedido'))
                || $intencao->estado !== CertidaoPedido::FALHOU
                || ! in_array(data_get($intencao->correlacao, 'vm_fase'), ['preparacao', 'recusado_sem_ato'], true)) {
                return false;
            }
        }
        foreach ($ids as $id) {
            if ($intencoes->contains('consulta_lote_id', $id)) {
                continue;
            }
            $dados = \App\Jobs\Relatorios\GerarRelatorioJob::dadosDosLotes([$id]);
            $meta = data_get($dados, '_fontes_meta.registradores_matricula',
                data_get($dados, '_fontes_meta.registradores_matricula_direta', []));
            $bloco = $dados['registradores_matricula'] ?? $dados['registradores_matricula_direta'] ?? [];
            if (($meta['billable'] ?? null) !== false || ($meta['status'] ?? null) !== 'fatal'
                || ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO'
                || filled(data_get($bloco, 'identificadores.numero_pedido')) || filled($bloco['numero_pedido'] ?? null)) {
                return false;
            }
        }

        return true;
    }
}
