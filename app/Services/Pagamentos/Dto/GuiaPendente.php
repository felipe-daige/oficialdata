<?php

namespace App\Services\Pagamentos\Dto;

use InvalidArgumentException;

/**
 * Uma guia emitida na origem e ainda NÃO paga.
 *
 * 🔴 Nasce validada porque as duas invariantes custam dinheiro quando falham: guia sem trilho de
 * pagamento faria o robô esperar por um pagamento que ninguém consegue fazer, e valor zero
 * registraria "grátis" onde o certo é "não sei" — o mesmo defeito que o emolumento do MA já causou.
 */
class GuiaPendente
{
    public function __construct(
        public readonly string $origem,
        public readonly string $identificador,
        public readonly float $valor,
        public readonly ?string $pixCopiaCola = null,
        public readonly ?string $linhaDigitavel = null,
        public readonly ?string $vencimento = null,
        public readonly array $extra = [],
    ) {
        if (blank($this->pixCopiaCola) && blank($this->linhaDigitavel)) {
            throw new InvalidArgumentException("Guia {$identificador} veio sem PIX nem linha digitável.");
        }

        if ($this->valor <= 0) {
            throw new InvalidArgumentException("Guia {$identificador} veio com valor desconhecido.");
        }
    }

    /** Chave da trava anti-duplicata: pagar duas vezes a mesma guia é perda sem recurso. */
    public function chaveIdempotencia(): string
    {
        return "{$this->origem}:{$this->identificador}";
    }
}
