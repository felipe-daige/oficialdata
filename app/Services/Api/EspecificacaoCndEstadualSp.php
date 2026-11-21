<?php

namespace App\Services\Api;

/**
 * CND Estadual de São Paulo — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_sp` — **fechado**: o original do SIDEB consolidado (SFP + PGE) e as datas
 * foram pareados com a origem, mas implantação, alvo de terceiro e TTL seguem pendentes.
 *
 * ⚠️ SP é a UF de maior volume do catálogo e a que mais custa na revenda. É também a que a memória
 * de 06/11/2026 registra como parada por ROI — abrir o gate aqui é decisão comercial, não técnica.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaSpFonte}.
 */
class EspecificacaoCndEstadualSp extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'SP';

    protected const ORGAO = 'SFP/PGE-SP';

    protected const ESTADO = 'São Paulo';
}
