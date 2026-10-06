<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** TRF6 2º grau. Contrato e fixture reais: docs/provedores/trf6-eproc/README.md. */
class Trf6EprocSegundoGrauFonte extends Trf6EprocProcessosFonte
{
    public function chave(): string
    {
        return 'trf6_eproc_segundo_grau';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
