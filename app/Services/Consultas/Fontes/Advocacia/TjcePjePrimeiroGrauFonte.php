<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjcePjePrimeiroGrauFonte extends TjcePjeFonteBase
{
    public function chave(): string
    {
        return 'tjce_pje_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }
}
