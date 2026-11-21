<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * 1º grau do TRF2: uma fonte por SEÇÃO, porque cada seção tem o próprio eproc. O número diz a seção
 * pelo código de origem (`OOOO`, posições 17–20): DJEN de 4 dias, 753 comunicações — `51…` JFRJ em
 * 504 de 504 e `50…` JFES em 223 de 223. A fonte que não reconhece o número sai da disputa no
 * `TribunalRouter`, então o processo nunca vai ao acervo da outra seção.
 */
abstract class Trf2EprocPrimeiroGrauFonteBase extends Trf2EprocFonteBase implements FonteReconheceNumero
{
    /** Os dois primeiros dígitos do código de origem desta seção. */
    abstract protected function prefixoDaOrigem(): string;

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        if ($sistema !== null && $sistema !== $this->sistema()) {
            return false;
        }

        $digitos = preg_replace('/\D/', '', $numeroCnj) ?? '';

        return strlen($digitos) === 20 && substr($digitos, 13, 3) === '402'
            && substr($digitos, 16, 2) === $this->prefixoDaOrigem();
    }
}
