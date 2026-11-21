<?php

namespace App\Services\Api;

/**
 * CND Estadual de Distrito Federal — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_df` — **fechado**. As ressalvas do documento original são preservadas
 * na `mensagem`: no DF o escopo da certidão não é o mesmo de uma CND estadual plena.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaDfFonte}.
 */
class EspecificacaoCndEstadualDf extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'DF';

    protected const ORGAO = 'Receita do Distrito Federal';

    protected const ESTADO = 'Distrito Federal';
}
