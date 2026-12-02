<?php

namespace App\Services\Api;

/** TJSP eproc por CPF/CNPJ, 2º grau. Ver {@see EspecificacaoProcessosTjspEprocBase}. */
class EspecificacaoProcessosTjspEprocSegundoGrau extends EspecificacaoProcessosTjspEprocBase
{
    protected function grau(): int
    {
        return 2;
    }
}
