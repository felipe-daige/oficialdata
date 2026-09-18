<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJMG — 2º grau lido direto do **eproc** público (`eproc-consulta-publica-2g.tjmg.jus.br/eproc`).
 *
 * Outro HOST e outro acervo, não um caminho do 1º grau — por isso fonte e card próprios, como no
 * e-SAJ.
 *
 * ## Medido em 2026-09-14, do IP de produção, sem proxy
 *
 * ⚠️ "Portal que responde não é acervo medido" — foi essa confusão que deixou o 2º grau do TRF6 de
 * fora. Aqui houve consulta de verdade nos dois eixos:
 *
 *  - por CNPJ (CEMIG, `06981180000116`): **1.000 processos**, o teto que o portal declara;
 *  - por número (`2000028-23.2025.8.13.0000`, Agravo de Instrumento, 3ª Câmara Cível): **135
 *    eventos, do 1 ao 135**, relatora, 3 documentos públicos e 69 movimentações com prazo.
 *
 * É descoberta por documento em GRAU RECURSAL — o recurso que o cliente não sabe que existe.
 */
class TjmgEprocSegundoGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjmg_eproc_segundo_grau';
    }

    protected function tribunal(): string
    {
        return 'tjmg';
    }

    protected function caderno(): string
    {
        return 'segundo-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Minas Gerais';
    }

    /** Segmento `J.TR` do CNJ: `8` = Justiça Estadual, `13` = Minas Gerais. */
    public function tribunaisAtendidos(): array
    {
        return ['8.13'];
    }

    public function grausAtendidos(): array
    {
        return [2];
    }
}
