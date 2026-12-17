<?php

namespace App\Services\Consultas\Exceptions;

/**
 * Tentativa de localização acima do teto diário de um plano com uso justo.
 */
class UsoJustoAtingido extends \RuntimeException
{
    public function __construct(public readonly int $teto)
    {
        parent::__construct("Você usou as {$teto} localizações de hoje, o limite de uso justo do seu plano. Elas voltam à meia-noite.");
    }
}
