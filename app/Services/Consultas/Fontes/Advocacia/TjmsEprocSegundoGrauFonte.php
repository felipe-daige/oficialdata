<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJMS — eproc oficial (2º grau), só pela saída residencial. Divide o tribunal com o e-SAJ
 * ({@see TjmsEsajSegundoGrauFonte}): sequencial `5…` nasce aqui (354 de 354 no DJEN de 29/09–01/10).
 * Medição: docs/provedores/tjms-eproc/smokes.md. Gate `EPROC_TJMS_2G_HABILITADO`.
 */
class TjmsEprocSegundoGrauFonte extends EprocProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjms_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjms';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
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
        return [2];
    }

    protected function prefixosDoSequencial(): array
    {
        return ['5'];
    }
}
