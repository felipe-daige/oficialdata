<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Pesquisa processual do TJMT, 1º grau. Ver {@see TjmtProcessosPorGrauFonteBase}. */
class TjmtProcessosPrimeiroGrauFonte extends TjmtProcessosPorGrauFonteBase
{
    protected function grau(): int
    {
        return 1;
    }
}
