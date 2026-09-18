<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp` — cível de **1º grau no eproc** (Comarcas e Turmas Recursais).
 *
 * Provado em 2026-09-18 contra o PDF real do pedido **2502822**, que a revenda havia protocolado em
 * 10/09 e que baixou por aqui sem login: *"pesquisando os registros de distribuições de AÇÕES
 * CÍVEIS EM GERAL no sistema eproc, verificamos NADA CONSTAR"*.
 *
 * ⚠️ **Não substitui a `certidao_tjsp_civel`, que é do SAJ** — o rodapé deste documento manda
 * *"complementar com a certidão de distribuição Cível em Geral – SAJ SGC"*. São dois acervos.
 */
class TjspCivelEprocDiretaFonte extends EprocCertidaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_direta';
    }

    protected function instanciaEsperada(): string
    {
        return 'Primeiro Grau';
    }

    /** Medido no PDF 2502822: *"distribuições de AÇÕES CÍVEIS EM GERAL no sistema eproc"*. */
    protected function natureza(): ?string
    {
        return '/C[IÍ]VE(?:IS|L)/iu';
    }
}
