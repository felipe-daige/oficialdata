<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TJSP eproc por CPF/CNPJ, 2º grau: órgão TJSP, no host `eproc2g-consulta`, com um captcha. Ver {@see TjspEprocDocumentoFonteBase}. */
class TjspEprocSegundoGrauFonte extends TjspEprocDocumentoFonteBase
{
    public function chave(): string
    {
        return 'tjsp_eproc_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
