<?php

namespace App\Services\Api;

/**
 * CND Estadual de Paraná — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * 🔴 **AUTORIZADA mas NÃO em venda: `609` na sondagem paga de 10/11/2026** (tentativas à origem
 * excedidas, não faturado), no CNPJ da casa. Combina com o que a classe própria já dizia — a SEFA-PR
 * reprova a reputação do nosso egresso de datacenter —, e sugere que a revenda sofre do mesmo mal.
 * Por isso o PR ficou fora de `api.cnd_estadual_revenda_ufs`: o endpoint é card, e `integravel()`
 * dá `false`.
 *
 * 🔴 **Tem caminho próprio ESCRITO e ainda assim entra aqui.** A `CndEstadualDiretaPrFonte` existe —
 * e é a melhor API de todas as UFs (JSON, dedup por booleano, `429` com `x-ratelimit-reset`) — mas
 * exige **saída residencial**: do IP de datacenter a SEFA-PR reprova a reputação do egresso. Por
 * isso ela não está no ramo de API do `CaminhoDiretoResolver`, e para este canal o PR é UF sem
 * caminho. Se o egresso residencial entrar em produção, o PR migra para a faixa própria sozinho.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualPr extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'PR';

    protected const ORGAO = 'SEFA-PR';

    protected const ESTADO = 'Paraná';
}
