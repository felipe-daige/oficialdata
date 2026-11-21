<?php

namespace App\Services\Api;

/**
 * CND Estadual de Rondônia — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * Sem caminho nosso escrito: Rondônia nunca teve portal medido nesta frente.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualRo extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'RO';

    protected const ORGAO = 'SEFAZ-RO';

    protected const ESTADO = 'Rondônia';
}
