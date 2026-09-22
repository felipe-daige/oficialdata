<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_criminal_eproc` — criminal de 1º grau no eproc.
 *
 * Provado em 2026-09-18 contra o PDF real do pedido **2515707**: *"pesquisando os registros de
 * distribuições de AÇÕES CRIMINAIS no sistema eproc, verificamos NADA CONSTAR"*.
 *
 * ⚠️ **Não substitui a `certidao_tjsp_criminal`, que é do SAJ** — o rodapé manda *"complementar com
 * a Certidão de Distribuição de Ações Criminais SAJ SGC"*. E ⚠️ **não vale para fins eleitorais**,
 * o que o próprio documento diz em caixa alta.
 */
class TjspCriminalEprocDiretaFonte extends EprocCertidaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_criminal_eproc_direta';
    }

    protected function instanciaEsperada(): string
    {
        return 'Primeiro Grau';
    }

    /** Medido no PDF 2515707: *"distribuições de AÇÕES CRIMINAIS no sistema eproc"*. */
    protected function natureza(): ?string
    {
        return '/CRIMINA(?:IS|L)/iu';
    }

    /** `modelo[]` do formulário: `2` Criminal (a base usa `1` Cível por padrão). */
    protected function modeloFormulario(): string
    {
        return '2';
    }
}
