<?php

namespace App\Services\Api;

/** Processos do TJGO, 2º grau. Ver {@see EspecificacaoProcessosTjgoBase}. */
class EspecificacaoProcessosTjgoSegundoGrau extends EspecificacaoProcessosTjgoBase
{
    protected function grau(): int
    {
        return 2;
    }
}
