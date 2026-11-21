<?php

namespace App\Services\Api;

/**
 * CND Estadual de Rio de Janeiro — um endpoint só desta UF, entre as dez autorizadas em 10/11/2026.
 *
 * Sem caminho nosso escrito. É a segunda UF de maior volume do catálogo depois de SP, e a primeira
 * candidata a caminho próprio quando o ROI justificar (ver a memória de 06/11/2026).
 *
 * Desenho, preço de revenda (R$ 0,66 / R$ 0,39) e a exceção de regra que isto representa:
 * {@see EspecificacaoCndEstadualRevendaPorUfBase}.
 */
class EspecificacaoCndEstadualRj extends EspecificacaoCndEstadualRevendaPorUfBase
{
    public const UF = 'RJ';

    protected const ORGAO = 'SEFAZ-RJ';

    protected const ESTADO = 'Rio de Janeiro';
}
