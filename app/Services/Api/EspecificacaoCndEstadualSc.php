<?php

namespace App\Services\Api;

/**
 * CND Estadual de Santa Catarina — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_sc` — **fechado**: a emissão não foi medida nesta UF.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaScFonte}.
 */
class EspecificacaoCndEstadualSc extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'SC';

    protected const ORGAO = 'SEFAZ-SC';

    protected const ESTADO = 'Santa Catarina';
}
