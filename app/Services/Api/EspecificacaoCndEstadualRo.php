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
class EspecificacaoCndEstadualRo extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'RO';

    protected const ORGAO = 'SEFIN-RO';

    protected const ESTADO = 'Rondônia';

    /** Caminho próprio desde 09/12/2026 (era revenda): o que a casa vende, diz que vende. */
    public function integravel(): bool
    {
        return true;
    }
}
