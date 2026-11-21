<?php

namespace App\Services\Api;

/**
 * CND Estadual de Paraíba — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_pb` — **fechado**: a ponte própria, os PDFs dos dois alvos, a fila e a
 * API foram medidos, mas capacidade e abertura seguem pendentes.
 *
 * ⚠️ A certidão da PB é "REGULAR", com escopo e ressalvas próprios — preservados na `mensagem`.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaPbFonte}.
 */
class EspecificacaoCndEstadualPb extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'PB';

    protected const ORGAO = 'SEFAZ-PB';

    protected const ESTADO = 'Paraíba';
}
