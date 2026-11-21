<?php

namespace App\Services\Api;

/**
 * CND Estadual de Ceará — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_ce` — **fechado**.
 *
 * ⚠️ Igual ao AM: o original da origem é **HTML** e o PDF é impressão derivada — a resposta declara
 * os dois em `documento_formato_original`, `documento_pdf_tipo` e `documento_original_url`.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaCeFonte}.
 */
class EspecificacaoCndEstadualCe extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'CE';

    protected const ORGAO = 'SEFAZ-CE';

    protected const ESTADO = 'Ceará';
}
