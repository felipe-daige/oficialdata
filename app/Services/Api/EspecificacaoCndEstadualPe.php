<?php

namespace App\Services\Api;

/**
 * CND Estadual de Pernambuco — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * 🔴 **Tem caminho próprio ESCRITO e ainda assim entra aqui.** O documento que a
 * `CndEstadualDiretaPeFonte` emite é negativa de **dívida ativa**, que não serve para licitação —
 * escopo menor que o da `cnd_estadual` vendida. Por equivalência, o PE ficou fora do ramo de API do
 * resolver. ⚠️ A certidão da revenda em PE cobre dívida ativa **também**: a ressalva de licitação
 * vale para o documento do estado, não para o nosso caminho, e segue publicada na `mensagem`.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualPe extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'PE';

    protected const ORGAO = 'SEFAZ-PE';

    protected const ESTADO = 'Pernambuco';
}
