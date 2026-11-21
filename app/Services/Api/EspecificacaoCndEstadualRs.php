<?php

namespace App\Services\Api;

/**
 * CND Estadual de Rio Grande do Sul — um endpoint só desta UF.
 *
 * ✅ **ABERTA ao cliente**: o gate `cnd_estadual_direta_rs` está liberado desde 19/10/2026. ALTCHA
 * resolvido por nós, R$ 0 de origem, PF e PJ.
 *
 * 🔴 Existe porque a revenda não entrega: a InfoSimples devolvia `620` **cobrado** na página "em
 * processamento".
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaRsFonte}.
 */
class EspecificacaoCndEstadualRs extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'RS';

    protected const ORGAO = 'SEFAZ-RS';

    protected const ESTADO = 'Rio Grande do Sul';

    /**
     * Sobrescreve o piso derivado da base: o RS está VENDIDO desde 19/10/2026.
     *
     * Aqui a derivação daria o mesmo resultado — o gate `cnd_estadual_direta_rs` está em
     * `$fontesPublicasValidadas`, que é CÓDIGO e não env, então vale em qualquer ambiente. A linha
     * existe pelo mesmo princípio de MG: as duas UFs que a casa vende DIZEM que vendem, e abrir uma
     * terceira continua sendo uma edição consciente, revisável no diff. Ver o docblock da base.
     */
    public function integravel(): bool
    {
        return true;
    }
}
