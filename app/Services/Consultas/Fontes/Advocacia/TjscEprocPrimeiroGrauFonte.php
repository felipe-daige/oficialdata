<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Consulta oficial do TJSC; habilitação depende da homologação de cada grau. */
class TjscEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjsc_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjsc';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Santa Catarina';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.24'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
