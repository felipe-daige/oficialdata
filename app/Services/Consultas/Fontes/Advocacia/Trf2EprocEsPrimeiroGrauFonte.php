<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF2 — 1º grau da Seção Judiciária do Espírito Santo (JFES), eproc. Origem `50…`. Número e CNPJ (16/11/2026). */
class Trf2EprocEsPrimeiroGrauFonte extends Trf2EprocPrimeiroGrauFonteBase
{
    public function chave(): string
    {
        return 'trf2_eproc_es_primeiro_grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau-es';
    }

    protected function prefixoDaOrigem(): string
    {
        return '50';
    }

    public function siglaCurta(): string
    {
        return 'TRF2-JFES';
    }
}
