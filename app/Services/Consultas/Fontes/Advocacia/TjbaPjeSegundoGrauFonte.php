<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjbaPjeSegundoGrauFonte extends TjbaPjeFonteBase
{
    public function chave(): string
    {
        return 'tjba_pje_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }
}
