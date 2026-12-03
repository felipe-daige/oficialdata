<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Pesquisa processual do TJGO, 1º grau. Ver {@see TjgoProjudiPorGrauFonteBase}. */
class TjgoProjudiPrimeiroGrauFonte extends TjgoProjudiPorGrauFonteBase
{
    protected function grau(): int
    {
        return 1;
    }
}
