<?php

namespace App\Services\Consultas\Onr\Mapa;

/** Mensagem controlada, nunca contém corpo da origem, URL autenticada ou token. */
final class FalhaMapa extends \RuntimeException
{
    public function __construct(
        public readonly string $motivo,
        public readonly int $http = 0,
        public readonly bool $neutra = false,
    ) {
        parent::__construct($motivo);
    }
}
