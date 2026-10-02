<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF4 — 2º grau. Origem `TRF` do portal. */
class Trf4ProcessosSegundoGrauFonte extends Trf4ProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf4_processos_segundo_grau';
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
