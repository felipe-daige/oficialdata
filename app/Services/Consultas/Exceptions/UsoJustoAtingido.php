<?php

namespace App\Services\Consultas\Exceptions;

/**
 * Localização do plano Investigação Ilimitado acima do uso justo do dia (spec 2026-10-14 §2).
 * Recusa SEM cobrar: a ponte do Telegram tem teto global de 600/dia para a conta inteira.
 */
class UsoJustoAtingido extends \RuntimeException
{
    public function __construct(public readonly int $teto)
    {
        parent::__construct("Você usou as {$teto} localizações de hoje, o limite de uso justo do seu plano. Elas voltam à meia-noite.");
    }
}
