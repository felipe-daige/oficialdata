<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Pesquisa processual do TJMT, 2º grau. Ver {@see TjmtProcessosPorGrauFonteBase}. */
class TjmtProcessosSegundoGrauFonte extends TjmtProcessosPorGrauFonteBase
{
    protected function grau(): int
    {
        return 2;
    }
}
