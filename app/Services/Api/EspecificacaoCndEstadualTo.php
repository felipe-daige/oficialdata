<?php

namespace App\Services\Api;

/**
 * CND Estadual de Tocantins — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * Sem caminho nosso escrito: o Tocantins nunca teve portal medido nesta frente.
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualTo extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'TO';

    protected const ORGAO = 'SEFAZ-TO';

    protected const ESTADO = 'Tocantins';
}
