<?php

namespace App\Services\Api;

/**
 * CND Estadual de Piauí — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * 🔴 **AUTORIZADA mas NÃO em venda: a prova que falta é pelo caminho de DUAS etapas.** Sondado em
 * 10/11/2026, o `sefaz/pi/certidao-debitos` de UMA etapa devolveu `609` (não faturado) — o mesmo
 * defeito do lote 1015. O `CaminhoDiretoResolver` já prefere a `CndEstadualPiFonte` neste canal,
 * mas o `consulta:smoke-fonte` chama a fonte do registry e não exercita as duas etapas, então não
 * há ato real por aquele caminho. O PI ficou fora de `api.cnd_estadual_revenda_ufs` até que haja:
 * vender agora seria vender a chamada que não entrega.
 *
 * ⚠️ O PI sai em DUAS etapas no provedor (`certidao-debitos` solicita, `visualizar-cert` entrega) —
 * gate `cnd_estadual_pi_duas_etapas`, ABERTO desde 19/10/2026. A chamada única só solicitava e
 * nunca entregava (lote 1015); quem resolve é a `CndEstadualPiFonte`, sob a mesma chave.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualPi extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'PI';

    protected const ORGAO = 'SEFAZ-PI';

    protected const ESTADO = 'Piauí';
}
