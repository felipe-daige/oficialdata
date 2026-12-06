<?php

namespace App\Services\Relatorios;

use App\Models\CartorioDocumentoPedido;
use App\Models\CertidaoPedido;
use App\Models\ConsultaLote;
use App\Models\ConsultaResultado;
use App\Models\ProvedorCusto;
use App\Models\RelatorioPedido;

/** Ausência de documento ou protocolo não comprova ausência de pagamento. */
class PagamentoCartorioRelatorio
{
    /**
     * R2: a matrícula do imóvel (etapa de identificação). R4 com fiador: a matrícula do imóvel do
     * fiador (`ExecutarFiadorLocacao::LOTES_MATRICULA`). Outro tipo não pede cartório.
     */
    public function naoFoiPago(RelatorioPedido $pedido): bool
    {
        if ($pedido->tipo === 'inquilino') {
            return $this->naoFoiPagoNosLotes($pedido->lotesDa(ExecutarFiadorLocacao::LOTES_MATRICULA));
        }
        if ($pedido->tipo !== 'imovel' || filled(data_get($pedido->composicao, 'opcoes.acervo.path'))) {
            return true;
        }

        return $this->naoFoiPagoNosLotes($pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO));
    }

    /** @param  list<int>  $ids  lotes que pediram `registradores_matricula` */
    public function naoFoiPagoNosLotes(array $ids): bool
    {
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
            if ($this->nuncaSaiu($id)) {
                continue;
            }
            $dados = \App\Jobs\Relatorios\GerarRelatorioJob::dadosDosLotes([$id]);
            $meta = data_get($dados, '_fontes_meta.registradores_matricula',
                data_get($dados, '_fontes_meta.registradores_matricula_direta', []));
            $bloco = $dados['registradores_matricula'] ?? $dados['registradores_matricula_direta'] ?? [];
            // Carimbada fora do ar pelo motor (`nao_aplicavel`, sem código nem custo da origem):
            // a fonte não foi chamada.
            if (($meta['status'] ?? null) === 'nao_aplicavel' && ($meta['billable'] ?? null) !== true
                && empty($meta['codigo']) && (float) ($meta['custo'] ?? 0) <= 0
                && ($bloco['status_consulta'] ?? null) !== 'EM_EMISSAO'
                && blank(data_get($bloco, 'identificadores.numero_pedido')) && blank($bloco['numero_pedido'] ?? null)) {
                continue;
            }
            if (($meta['billable'] ?? null) !== false || ($meta['status'] ?? null) !== 'fatal'
                || ($bloco['status_consulta'] ?? null) === 'EM_EMISSAO'
                || filled(data_get($bloco, 'identificadores.numero_pedido')) || filled($bloco['numero_pedido'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A matrícula nunca foi pedida neste lote: a matriz a excluiu na abertura (`_fontes_excluidas`)
     * ou ela não está nas fontes do lote. Sem intenção, protocolo e custo (checados antes), não
     * há como ter havido pagamento.
     */
    private function nuncaSaiu(int $id): bool
    {
        $chaves = ['registradores_matricula', 'registradores_matricula_direta'];
        $fontes = ConsultaLote::whereKey($id)->value('fontes_selecionadas');
        $fontes = is_string($fontes) ? json_decode($fontes, true) : $fontes;
        if (is_array($fontes) && array_intersect($chaves, $fontes) === []) {
            return true;
        }
        foreach (ConsultaResultado::where('consulta_lote_id', $id)->get(['resultado_dados']) as $r) {
            if (array_intersect($chaves, array_keys((array) data_get($r->resultado_dados, '_fontes_excluidas', []))) !== []) {
                return true;
            }
        }

        return false;
    }
}
