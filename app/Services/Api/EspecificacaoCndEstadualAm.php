<?php

namespace App\Services\Api;

/**
 * CND Estadual de Amazonas — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_am` — **fechado**.
 *
 * ⚠️ O documento oficial da origem é **HTML**; o PDF que entregamos é impressão derivada dele, e a
 * resposta diz isso em `documento_formato_original` e `documento_pdf_tipo`. Os bytes originais
 * continuam disponíveis em `documento_original_url`.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAmFonte}.
 */
class EspecificacaoCndEstadualAm extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'AM';

    protected const ORGAO = 'SEFAZ-AM';

    protected const ESTADO = 'Amazonas';
}
