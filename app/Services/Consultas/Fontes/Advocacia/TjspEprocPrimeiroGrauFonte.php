<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TJSP eproc por CPF/CNPJ, 1º grau: órgãos SP (cível e turmas recursais), EF (Fazenda Pública e execução fiscal) e CR, com um captcha. Ver {@see TjspEprocDocumentoFonteBase}. */
class TjspEprocPrimeiroGrauFonte extends TjspEprocDocumentoFonteBase
{
    public function chave(): string
    {
        return 'tjsp_eproc_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
