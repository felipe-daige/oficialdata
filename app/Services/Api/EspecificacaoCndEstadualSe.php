<?php

namespace App\Services\Api;

/**
 * CND Estadual de Sergipe — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_se` aberto em 09/12/2026: robô com login A1 da casa, emite para CNPJ e CPF.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSeFonte}.
 */
class EspecificacaoCndEstadualSe extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'SE';

    protected const ORGAO = 'SEFAZ-SE';

    protected const ESTADO = 'Sergipe';
}
