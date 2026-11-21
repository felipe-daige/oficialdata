<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TJRO pelo PJe, 1º grau: por número e por CPF/CNPJ (14/11/2026). Base: {@see PjeLegadoPortalFonteBase}. */
class TjroPjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'tjro';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Rondônia';
    }
}
