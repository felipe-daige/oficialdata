<?php

namespace App\Services\Api;

/**
 * CND Estadual de Espírito Santo — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * 🔴 **AUTORIZADA mas NÃO em venda: o provedor está pausado nesta UF.** Sondado em 10/11/2026 no CNPJ
 * da casa, `sefaz/es/certidao-debitos` devolveu `615` — *"A API foi pausada temporariamente"* —, e
 * não faturado. É pausa DELES, não nossa, então o endpoint existe como card e `integravel()` dá
 * `false` porque o ES ficou fora de `api.cnd_estadual_revenda_ufs`. Reacrescentar a UF àquela lista
 * (uma linha, sem deploy de código) a põe em venda no dia em que o provedor reabrir.
 *
 * Sem caminho nosso escrito. ⚠️ As portas processuais do ES foram medidas em 06/11/2026 (PDPJ só
 * logado, `api.pdpj` 403), mas isso é outra frente — a CND estadual do ES nunca teve portal medido.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualEs extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'ES';

    protected const ORGAO = 'SEFAZ-ES';

    protected const ESTADO = 'Espírito Santo';
}
