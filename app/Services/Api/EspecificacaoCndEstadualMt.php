<?php

namespace App\Services\Api;

/**
 * CND Estadual de Mato Grosso — um endpoint só desta UF.
 *
 * ✅ **HOMOLOGADA em 31/10/2026**: CND 0065617687, negativa, 31,13 s, R$ 0 de origem. É a única UF
 * desta família cujo captcha sai de graça — o gate aceita **Altcha**, prova de trabalho que custa
 * ~100 ms da nossa CPU em vez de um solver pago.
 *
 * 🔴 Gate `cnd_estadual_direta_mt` — **fechado, e é a única razão pela qual este endpoint não está
 * aberto ao cliente hoje**: não falta medição, falta a decisão de abrir. A virada é conjunta
 * (decisão do Felipe em 30/10/2026). Descomentar a linha em `advocacia.fontes_publicas_liberadas` e
 * rodar `route:cache` abre este endpoint sozinho.
 *
 * ⚠️ A origem é ASSÍNCRONA: abre um requerimento e pede ~15 s por volta, então é a mais lenta da
 * família e a mais barata.
 *
 * Desenho, preço, derivação de `integravel()` e por que a UF é fixada no servidor:
 * {@see EspecificacaoCndEstadualPorUfBase}. A fonte que roda aqui é
 * {@see \App\Services\Consultas\Fontes\Advocacia\CndEstadualDiretaMtFonte}.
 */
class EspecificacaoCndEstadualMt extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'MT';

    protected const ORGAO = 'SEFAZ-MT';

    protected const ESTADO = 'Mato Grosso';

    /**
     * ✅ **ABERTA a cliente em 10/11/2026**, por decisão do Felipe (*"essa mt ai voce pode abrir se
     * funciona"*), depois do ato real: CND **0065762225**, NEGATIVA, autenticação
     * `2MUA9LT2U2L9B292`, válida até 08/01/2027, 30,65 s, **R$ 0,00 de origem**, no CNPJ da casa.
     *
     * 🔴 **Funcionou depois de um conserto, e o defeito era o pior tipo.** A primeira tentativa do
     * dia devolveu `retry` em 0,47 s com o requerimento JÁ ABERTO na origem — ato feito, documento
     * abandonado. A tela de espera passou a vir com `<meta refresh content="15">` sem `url=`, e o
     * `SefazMtCndProvider` exigia o destino na expressão. Ver `SefazMtCndProvider::ESPERA`.
     *
     * A derivação da base também daria `true` agora (o gate `cnd_estadual_direta_mt` foi
     * descomentado), mas a linha fica escrita pelo mesmo motivo de MG e RS: o que a casa vende, diz
     * que vende, e a terceira UF aberta é uma edição revisável no diff.
     */
    public function integravel(): bool
    {
        return true;
    }
}
