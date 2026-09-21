<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Consulta oficial do TJRS; habilitação depende da homologação de cada grau. */
class TjrsEprocSegundoGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjrs_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjrs';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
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
        return [2];
    }
}
