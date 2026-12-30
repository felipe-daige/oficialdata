<?php

namespace App\Services\Relatorios\Conhecer;

/** O preço final não é o que a pessoa confirmou: nada foi cobrado, e a tela mostra o novo. */
class PrecoMudou extends \RuntimeException
{
    public function __construct(public readonly float $total, public readonly ?float $creditoCompleto = null)
    {
        parent::__construct('O preço mudou para R$ '.number_format($total, 2, ',', '.').'. Confira e consulte de novo.');
    }
}
