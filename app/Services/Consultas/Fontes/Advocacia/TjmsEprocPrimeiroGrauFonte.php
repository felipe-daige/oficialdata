<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJMS — eproc oficial (1º grau), só pela saída residencial. Divide o tribunal com o e-SAJ
 * ({@see TjmsEsajPrimeiroGrauFonte}): sequencial `5…` nasce aqui (354 de 354 no DJEN de 29/09–01/10).
 * Medição: docs/provedores/tjms/eproc-smokes.md. Gate `EPROC_TJMS_1G_HABILITADO`.
 */
class TjmsEprocPrimeiroGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjms_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Mato Grosso do Sul';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.12'];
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
