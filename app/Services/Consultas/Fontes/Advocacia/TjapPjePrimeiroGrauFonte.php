<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TJAP pelo PJe, 1º grau: por número e por CPF/CNPJ (14/11/2026). Base: {@see PjeLegadoPortalFonteBase}. */
class TjapPjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'tjap';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Amapá';
    }
}
