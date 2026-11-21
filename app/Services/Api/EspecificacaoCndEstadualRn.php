<?php

namespace App\Services\Api;

/**
 * CND Estadual de Rio Grande do Norte — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * Sem caminho nosso escrito: o RN nunca teve portal medido nesta frente.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualRn extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'RN';

    protected const ORGAO = 'SEFAZ-RN';

    protected const ESTADO = 'Rio Grande do Norte';
}
