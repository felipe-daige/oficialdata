<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJSP · CERT DIST — INVENTÁRIOS, ARROLAMENTOS E TESTAMENTOS (`modelo=2`). Só PF: o objeto da
 * distribuição é sucessão, que não existe para pessoa jurídica.
 */
class TjspInventariosFonte extends TjspDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjsp_inventarios';
    }

    protected function modelo(): string
    {
        return '2';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }
}
