<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_inventarios`: CERT DIST — INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS (modelo 54).
 *
 * ⚠️ O modelo 54 é o único dos cinco que o tribunal declara **só para PF** (`tpPessoa: "F"` em
 * `consultarCamposPorModeloSelecionado.do`). Enquanto a chave não estiver em
 * `advocacia.fontes_pf_liberadas`, `aceitaPessoa()` fica VAZIA e esta fonte serve só à
 * CONFERÊNCIA dos pedidos que a vendida protocolou — que é o que ela faz desde 2026-09-11.
 */
class TjspInventariosDiretaFonte extends TjspDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_inventarios_direta';
    }

    protected function modelo(): string
    {
        return '54';
    }

    protected function natureza(): string
    {
        return '/^INVENT/u';
    }

    protected function modeloAceitaPj(): bool
    {
        return false;
    }
}
