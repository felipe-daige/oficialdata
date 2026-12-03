<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Índice de distribuição do eproc do TJSP, 1º grau. Ver {@see TjspEprocDistribuicaoPorGrauFonteBase}. */
class TjspEprocDistribuicaoPrimeiroGrauFonte extends TjspEprocDistribuicaoPorGrauFonteBase
{
    protected function grau(): int
    {
        return 1;
    }
}
