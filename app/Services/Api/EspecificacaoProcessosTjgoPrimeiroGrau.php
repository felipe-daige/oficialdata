<?php

namespace App\Services\Api;

/** Processos do TJGO, 1º grau. Ver {@see EspecificacaoProcessosTjgoBase}. */
class EspecificacaoProcessosTjgoPrimeiroGrau extends EspecificacaoProcessosTjgoBase
{
    protected function grau(): int
    {
        return 1;
    }
}
