<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjbaSajPrimeiroGrauFonte extends TjbaSajFonteBase
{
    public function chave(): string
    {
        return 'tjba_saj_primeiro_grau';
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
