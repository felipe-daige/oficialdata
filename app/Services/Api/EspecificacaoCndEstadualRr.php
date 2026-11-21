<?php

namespace App\Services\Api;

/**
 * CND Estadual de Roraima — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_rr` — **fechado**: a emissão não foi medida nesta UF.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRrFonte}.
 */
class EspecificacaoCndEstadualRr extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'RR';

    protected const ORGAO = 'SEFAZ-RR';

    protected const ESTADO = 'Roraima';
}
