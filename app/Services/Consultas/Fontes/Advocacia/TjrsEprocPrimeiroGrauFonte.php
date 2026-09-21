<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Consulta oficial do TJRS; habilitação depende da homologação de cada grau. */
class TjrsEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrs_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrs';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Rio Grande do Sul';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.21'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
