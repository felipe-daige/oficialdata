<?php

namespace App\Services\Consultas\Anubis;

class SolucaoAnubis
{
    public function __construct(
        public readonly int $nonce,
        public readonly string $hash,
        public readonly float $segundos,
    ) {}
}
