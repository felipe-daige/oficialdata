<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF1 (PJe), 1º grau. Ver {@see Trf1PjeFonteBase}. */
class Trf1PjePrimeiroGrauFonte extends Trf1PjeFonteBase
{
    public function chave(): string
    {
        return 'trf1_pje_primeiro_grau';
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
