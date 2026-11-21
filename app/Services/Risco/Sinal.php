<?php

namespace App\Services\Risco;

/**
 * O que UMA fonte consultada diz sobre o risco do alvo, já num eixo e numa gravidade.
 */
final class Sinal
{
    public function __construct(
        public readonly string $fonte,
        public readonly string $eixo,
        public readonly string $gravidade,
        public readonly string $motivo,
        public readonly ?float $valor = null,
        public readonly ?int $quantidade = null,
        public readonly ?string $data = null,
    ) {}

    public function toArray(): array
    {
        return [
            'fonte' => $this->fonte,
            'eixo' => $this->eixo,
            'gravidade' => $this->gravidade,
            'motivo' => $this->motivo,
            'valor' => $this->valor,
            'quantidade' => $this->quantidade,
            'data' => $this->data,
        ];
    }
}
