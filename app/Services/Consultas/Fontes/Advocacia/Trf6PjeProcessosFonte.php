<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF6 — acervo PJe da 6ª Região (Minas Gerais), 1º grau. R$ 0,00.
 *
 * A 6ª Região é a mais nova da Justiça Federal, desdobrada da 1ª em 2022, e cobre Minas Gerais.
 *
 * ⚠️ **Não confundir com `certidao_trf6_civel`/`certidao_trf6_criminal`**, que são CERTIDÕES
 * (documento com validade e fé pública) compradas da InfoSimples. Esta é PESQUISA processual —
 * relação de processos por parte, sem número de certidão e sem validade. Produtos diferentes do
 * mesmo tribunal, e é por isso que ela entra no grupo `processual` e carrega o chip
 * "Não é certidão".
 *
 * ## Medido em 2026-09-02
 *
 * Busca real por CNPJ, via proxy BR: **30 processos** para a Telefônica, com o mesmo módulo dos
 * demais e sem uma linha de ajuste.
 */
class Trf6PjeProcessosFonte extends PjeProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf6_pje_processos';
    }

    protected function tribunal(): string
    {
        return 'trf6';
    }

    protected function estadoPorExtenso(): string
    {
        return 'Regional Federal da 6ª Região';
    }

    /** Segmento `J.TR` do CNJ para a Justiça Federal da 6ª Região (Minas Gerais). */
    public function tribunaisAtendidos(): array
    {
        return ['4.06'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
