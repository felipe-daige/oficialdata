<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Pesquisa processual do TJGO, 2º grau. Ver {@see TjgoProjudiPorGrauFonteBase}. */
class TjgoProjudiSegundoGrauFonte extends TjgoProjudiPorGrauFonteBase
{
    protected function grau(): int
    {
        return 2;
    }
}
