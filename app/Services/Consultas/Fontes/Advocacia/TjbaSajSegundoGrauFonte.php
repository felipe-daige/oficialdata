<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjbaSajSegundoGrauFonte extends TjbaSajFonteBase
{
    public function chave(): string
    {
        return 'tjba_saj_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
