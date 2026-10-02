<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF4 — 1º grau. Busca por documento roda nas três seções (PR, RS e SC). */
class Trf4ProcessosPrimeiroGrauFonte extends Trf4ProcessosFonteBase
{
    public function chave(): string
    {
        return 'trf4_processos_primeiro_grau';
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
