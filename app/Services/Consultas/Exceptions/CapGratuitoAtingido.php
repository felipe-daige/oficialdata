<?php

namespace App\Services\Consultas\Exceptions;

/**
 * Teto de consultas gratuitas atingido.
 *
 * Existe porque seleção sem custo não passa pelo gate de saldo (`hasEnough($user, 0)` é sempre
 * true): sem este cap, a consulta cadastral seria ilimitada para quem nunca comprou.
 *
 * @property array{bloqueado: bool, limite: int, usadas?: int} $cap
 */
class CapGratuitoAtingido extends \RuntimeException
{
    /** @param  array<string, mixed>  $cap */
    public function __construct(public readonly array $cap)
    {
        parent::__construct('Limite de consultas gratuitas atingido.');
    }
}
