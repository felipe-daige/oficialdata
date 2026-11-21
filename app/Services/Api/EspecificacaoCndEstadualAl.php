<?php

namespace App\Services\Api;

/**
 * CND Estadual de Alagoas — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_al` — **fechado**: a emissão não foi medida nesta UF. Enquanto isso,
 * Alagoas sai pela revenda na tela e responde 404 na API ao cliente.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaAlFonte}.
 */
class EspecificacaoCndEstadualAl extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'AL';

    protected const ORGAO = 'SEFAZ-AL';

    protected const ESTADO = 'Alagoas';
}
