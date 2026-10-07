<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJAC — eproc oficial (1º grau). Divide o tribunal com o e-SAJ ({@see TjacEsajPrimeiroGrauFonte}):
 * sequencial `5…` nasce aqui; `0…` aqui é processo MIGRADO do e-SAJ com o mesmo número.
 * Medição: docs/provedores/tjac/eproc-smokes.md. Gate `EPROC_TJAC_1G_HABILITADO`.
 */
class TjacEprocPrimeiroGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjac_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjac';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Acre';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.01'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    protected function prefixosDoSequencial(): array
    {
        return ['5'];
    }
}
