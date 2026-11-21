<?php

namespace App\Services\Api;

/**
 * CND Estadual de Bahia — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_ba` — **fechado**: o contrato foi medido por `GET` público, e no portal
 * o `POST` É a emissão, então nenhuma certidão real saiu ainda.
 *
 * 🟢 Abrangência medida num documento público de 27/01/2025: engloba todos os estabelecimentos do
 * contribuinte, inclusive o inscrito em Dívida Ativa da PGE.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaBaFonte}.
 */
class EspecificacaoCndEstadualBa extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'BA';

    protected const ORGAO = 'SEFAZ-BA';

    protected const ESTADO = 'Bahia';
}
