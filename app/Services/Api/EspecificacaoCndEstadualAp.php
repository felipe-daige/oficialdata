<?php

namespace App\Services\Api;

/**
 * CND Estadual de Amapá — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_ap` — **fechado**: o PDF negativo original foi conferido, mas a
 * implantação e os demais desfechos seguem pendentes.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaApFonte}.
 */
class EspecificacaoCndEstadualAp extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'AP';

    protected const ORGAO = 'SEFAZ-AP';

    protected const ESTADO = 'Amapá';
}
