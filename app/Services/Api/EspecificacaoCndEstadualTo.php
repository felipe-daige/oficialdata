<?php

namespace App\Services\Api;

/**
 * CND Estadual de Tocantins: um endpoint só desta UF.
 *
 * Caminho próprio desde 10/12/2026 (robô da SEFAZ-TO com token do reCAPTCHA pago; era revenda desde
 * 10/11/2026). Desenho e preço da faixa própria: {@see EspecificacaoCndEstadualPorUfBase}.
 */
class EspecificacaoCndEstadualTo extends EspecificacaoCndEstadualPorUfBase
{
    public const UF = 'TO';

    protected const ORGAO = 'SEFAZ-TO';

    protected const ESTADO = 'Tocantins';

    /** Caminho próprio desde 10/12/2026 (era revenda): o que a casa vende, diz que vende. */
    public function integravel(): bool
    {
        return true;
    }
}
