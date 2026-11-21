<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF3 pelo PJe, 1º grau (SP e MS): por número e por CPF/CNPJ (15/11/2026). Base: {@see PjeLegadoPortalFonteBase}.
 *
 * A origem fica atrás de um Akamai que só deixa passar navegador: o portal `trf3` declara
 * `via_navegador` e as requisições saem pela ponte `rpa/pje-transporte`. Medição em
 * docs/provedores/trf3/smokes.md.
 */
class Trf3PjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'trf3';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da 3ª Região';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 3ª Região (TRF3)';
    }
}
