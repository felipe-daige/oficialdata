<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF1 (PJe), 2º grau. Ver {@see Trf1PjeFonteBase}. */
class Trf1PjeSegundoGrauFonte extends Trf1PjeFonteBase
{
    public function chave(): string
    {
        return 'trf1_pje_segundo_grau';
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
