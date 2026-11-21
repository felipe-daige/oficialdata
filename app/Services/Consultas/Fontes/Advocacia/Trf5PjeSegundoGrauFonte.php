<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF5 pelo PJe, 2º grau: por número e por CPF/CNPJ (15/11/2026). Base: {@see PjeLegadoPortalFonteBase}.
 *
 * Só o 2º grau: o 1º grau declara 30 resultados e a origem renderiza uma linha só, inclusive no
 * navegador. Medição em docs/provedores/trf5/smokes.md.
 */
class Trf5PjeSegundoGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'trf5';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da 5ª Região';
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 5ª Região (TRF5)';
    }
}
