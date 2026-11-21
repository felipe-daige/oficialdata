<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF2 — 2º grau, eproc (`eproc-consulta.trf2.jus.br`). O recurso MANTÉM o número da origem (`51…`/`50…`)
 * e o originário vem `0000`. Número e CNPJ (16/11/2026).
 */
class Trf2EprocSegundoGrauFonte extends Trf2EprocFonteBase
{
    public function chave(): string
    {
        return 'trf2_eproc_segundo_grau';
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
