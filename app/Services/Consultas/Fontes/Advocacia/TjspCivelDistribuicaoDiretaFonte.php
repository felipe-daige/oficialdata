<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_civel`: CERTIDÃO DE DISTRIBUIÇÃO CÍVEL EM GERAL — SAJ SGC (modelo 52).
 */
class TjspCivelDistribuicaoDiretaFonte extends TjspDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_civel_direta';
    }

    protected function modelo(): string
    {
        return '52';
    }

    protected function natureza(): string
    {
        return '/^A\\S+ES C\\S+VEIS/u';
    }
}
