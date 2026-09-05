<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · CERTIDÃO DE DISTRIBUIÇÃO CÍVEL EM GERAL — SAJ SGC (`modelo=4`).
 *
 * Mesmo documento que o `certidao_tjsp` (`pedido-civel`) tenta entregar, por um caminho que
 * funciona e sem GOV.BR. Quando esta estiver validada, aquela sai da vitrine (F4 da spec) —
 * mantendo a LEITURA do bloco antigo, porque resultado já comprado continua sendo exibido.
 */
class TjspCivelDistribuicaoFonte extends TjspDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_civel';
    }

    protected function modelo(): string
    {
        return '4';
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }
}
