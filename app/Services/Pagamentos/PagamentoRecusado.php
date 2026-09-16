<?php

namespace App\Services\Pagamentos;

use RuntimeException;

class PagamentoRecusado extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $mensagem)
    {
        parent::__construct($mensagem);
    }
}
