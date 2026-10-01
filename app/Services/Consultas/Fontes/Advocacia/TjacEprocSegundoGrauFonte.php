<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJAC — eproc oficial (2º grau). Divide o tribunal com o e-SAJ ({@see TjacEsajSegundoGrauFonte}):
 * sequencial `5…` nasce aqui; `0…` aqui é processo MIGRADO do e-SAJ com o mesmo número.
 * Medição: docs/provedores/tjac-eproc/smokes.md. Gate `EPROC_TJAC_2G_HABILITADO`.
 */
class TjacEprocSegundoGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjac_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjac';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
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
        return [2];
    }

    protected function prefixosDoSequencial(): array
    {
        return ['5'];
    }
}
