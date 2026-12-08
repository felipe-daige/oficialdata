<?php

namespace App\Services\Api;

/**
 * CND Estadual de São Paulo — um endpoint só desta UF.
 *
 * Gate `cnd_estadual_direta_sp` — **aberto em 08/12/2026** (Felipe): SIDEB consolidado (SFP + PGE),
 * relogin automático no gov.br pelo e-CNPJ quando a sessão de 1 h cai, negativa e positiva conferidas
 * com a origem. Só CNPJ; CPF segue pela revenda. Origem só em dias úteis, 06h às 21h.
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

    /**
     * Escrito, como MG, RS e MT: o que a casa vende, diz que vende. A derivação da base também daria
     * `true` com o gate aberto e `rpa.sefaz_sp.base_url` preenchido.
     */
    public function integravel(): bool
    {
        return true;
    }
}
