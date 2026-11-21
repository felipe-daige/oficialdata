<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF2 — 1º grau da Seção Judiciária do Rio de Janeiro (JFRJ), eproc. Origem `51…`. Número e CNPJ (16/11/2026). */
class Trf2EprocRjPrimeiroGrauFonte extends Trf2EprocPrimeiroGrauFonteBase
{
    public function chave(): string
    {
        return 'trf2_eproc_rj_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau-rj';
    }

    protected function prefixoDaOrigem(): string
    {
        return '51';
    }

    public function siglaCurta(): string
    {
        return 'TRF2-JFRJ';
    }
}
