<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF5 pelo PJe, 1º grau: só por NÚMERO (16/11/2026). Base: {@see PjeLegadoPortalFonteBase}.
 *
 * A relação da consulta pública declara o total e renderiza UMA linha (inclusive no navegador), e a
 * ordem não é por data de autuação — nem dividir ao meio nem "descascar" a lista fecha em tempo útil.
 * Por número a ficha abre inteira em ~3 s, então serve o monitoramento. Fora da vitrine e da varredura
 * (`graus_documento` só tem o 2º grau). Medição em docs/provedores/trf5/smokes.md.
 */
class Trf5PjePrimeiroGrauFonte extends PjeLegadoPortalFonteBase
{
    protected function tribunal(): string
    {
        return 'trf5';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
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
