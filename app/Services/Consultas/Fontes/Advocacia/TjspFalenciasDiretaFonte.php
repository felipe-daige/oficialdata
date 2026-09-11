<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Caminho direto da `certidao_tjsp_falencias`: CERT DIST — FALÊNCIAS, CONCORDATAS E RECUPERAÇÕES (modelo 58).
 */
class TjspFalenciasDiretaFonte extends TjspDistribuicaoDiretaFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_falencias_direta';
    }

    protected function modelo(): string
    {
        return '58';
    }

    protected function natureza(): string
    {
        return '/^PEDIDOS DE FAL/u';
    }
}
