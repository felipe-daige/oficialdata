<?php

namespace App\Services\Pagamentos\Dto;

/** O que prova que a guia foi paga — é o que a origem exige anexado no pedido. */
class ComprovantePagamento
{
    public function __construct(
        public readonly string $identificador,
        public readonly float $valor,
        public readonly string $pagoEm,
        public readonly ?string $e2eId = null,
        public readonly ?string $comprovantePath = null,
    ) {}
}
