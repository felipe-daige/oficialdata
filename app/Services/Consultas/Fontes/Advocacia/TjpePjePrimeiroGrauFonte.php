<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJPE pelo PJe, 1º grau: por número e por CPF/CNPJ, pela saída residencial (o AWS WAF da
 * origem desafia o IP de datacenter) — 14/11/2026. Base: {@see PjeLegadoPortalFonteBase}.
 */
class TjpePjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'tjpe';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Pernambuco';
    }
}
