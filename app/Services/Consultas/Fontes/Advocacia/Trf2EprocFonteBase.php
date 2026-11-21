<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TRF2 pelo eproc — três instalações com host de consulta próprio (`eproc-consulta.jfrj|jfes|trf2.jus.br`),
 * Turnstile + imagem e nomes de campo SORTEADOS a cada carga (`campos_sorteados`, casados pelo rótulo
 * em {@see \App\Services\Consultas\Eproc\CamposSorteados}).
 *
 * Fase 1 paga em 16/11/2026 (~R$ 0,10, docs/provedores/trf2/smokes.md): número e CNPJ nas três — Caixa na
 * JFRJ (14), Vale na JFES (401) e no 2º grau (579). A busca casa o CNPJ EXATO do cadastro: Caixa, INSS e
 * Petrobras deram zero na JFES (ente como entidade/filial). CPF sem prova: a ficha mascara o documento.
 */
abstract class Trf2EprocFonteBase extends EprocProcessosFonteBase
{
    protected function tribunal(): string
    {
        return 'trf2';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da 2ª Região';
    }

    /** Segmento `J.TR` do CNJ: `4` = Justiça Federal, `02` = 2ª Região. */
    public function tribunaisAtendidos(): array
    {
        return ['4.02'];
    }

    public function origemPorExtenso(): string
    {
        return 'O Tribunal Regional Federal da 2ª Região (TRF2)';
    }
}
