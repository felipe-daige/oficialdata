<?php

namespace App\Services\Api;

/** TJSP eproc por CPF/CNPJ, 1º grau. Ver {@see EspecificacaoProcessosTjspEprocBase}. */
class EspecificacaoProcessosTjspEprocPrimeiroGrau extends EspecificacaoProcessosTjspEprocBase
{
    protected function grau(): int
    {
        return 1;
    }
}
