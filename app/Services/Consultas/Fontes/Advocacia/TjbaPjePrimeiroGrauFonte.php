<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjbaPjePrimeiroGrauFonte extends TjbaPjeFonteBase
{
    public function chave(): string
    {
        return 'tjba_pje_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }
}
