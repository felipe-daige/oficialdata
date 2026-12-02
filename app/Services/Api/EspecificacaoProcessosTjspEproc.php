<?php

namespace App\Services\Api;

/**
 * API do eproc do TJSP com os dois graus numa chamada, no ar de 01/12/2026 até a troca por uma API por grau.
 *
 * @deprecated FORA do `CatalogoApisProprias`. Apagar no deploy seguinte, junto da `TjspEprocProcessosFonte`.
 */
class EspecificacaoProcessosTjspEproc extends EspecificacaoProcessosTjspEprocBase
{
    protected function grau(): int
    {
        return 1;
    }

    public function slug(): string
    {
        return 'processos-tjsp-eproc';
    }

    public function chaveFonte(): ?string
    {
        return 'tjsp_eproc_processos';
    }
}
