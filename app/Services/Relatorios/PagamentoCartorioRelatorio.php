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
    /** Grupos de chave do documento do cartório: cada grupo é UM ato; dentro dele, caminhos alternativos. */
    public const GRUPOS_MATRICULA = [['registradores_matricula', 'registradores_matricula_direta']];

    /** Kit da escritura: o inteiro teor e, quando entra, o ônus. */
    public const GRUPOS_ESCRITURA = [['registradores_certidao'], ['registradores_certidao_onus']];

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

        return $this->naoFoiPagoNosLotes($pedido->lotesDa(RelatorioPedido::ETAPA_IDENTIFICACAO),
            data_get($pedido->composicao, 'opcoes.modo') === 'escritura' ? self::GRUPOS_ESCRITURA : self::GRUPOS_MATRICULA);
    }

    /**
     * @param  list<int>  $ids  lotes que pediram o documento do cartório
     * @param  list<list<string>>  $grupos  `GRUPOS_MATRICULA` (padrão) ou `GRUPOS_ESCRITURA`
     */
    public function naoFoiPagoNosLotes(array $ids, array $grupos = self::GRUPOS_MATRICULA): bool
    {
        $chaves = array_merge(...$grupos);
        if ($ids === []) {
            return true;
        }
        if (CartorioDocumentoPedido::whereIn('consulta_lote_id', $ids)->where('origem', CartorioDocumentoPedido::ORIGEM_PROTOCOLO)->exists()
            || ProvedorCusto::whereIn('consulta_lote_id', $ids)->whereIn('fonte_chave', $chaves)
                ->where('billable', true)->where('custo_reais', '>', 0)->exists()) {
            return false;
        }
        $intencoes = CertidaoPedido::whereIn('consulta_lote_id', $ids)->whereIn('tipo', array_map(fn (array $g) => $g[0], $grupos))->get();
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
            $dados = null;
            foreach ($grupos as $grupo) {
                if ($this->nuncaSaiu($id, $grupo)) {
                    continue;
                }
                $dados ??= \App\Jobs\Relatorios\GerarRelatorioJob::dadosDosLotes([$id]);
                $meta = [];
                $bloco = [];
                foreach ($grupo as $chave) {
                    $meta = $meta ?: (array) data_get($dados, "_fontes_meta.{$chave}", []);
                    $bloco = $bloco ?: (array) ($dados[$chave] ?? []);
                }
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
        }

        return true;
    }

    /**
     * A matrícula nunca foi pedida neste lote: a matriz a excluiu na abertura (`_fontes_excluidas`)
     * ou ela não está nas fontes do lote. Sem intenção, protocolo e custo (checados antes), não
     * há como ter havido pagamento.
     */
    /** @param  list<string>  $chaves  um grupo de `GRUPOS_*` */
    private function nuncaSaiu(int $id, array $chaves): bool
    {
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
