<?php

namespace App\Services\Comercial;

/** Recusa de negócio do bônus de qualificação, com o status HTTP que o controller devolve. */
class BonusQualificacaoRecusado extends \RuntimeException
{
    public function __construct(string $mensagem, public readonly int $status)
    {
        parent::__construct($mensagem);
    }
}
