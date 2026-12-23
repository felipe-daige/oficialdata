<?php

namespace App\Support\Consultas;

use Carbon\CarbonInterface;

/**
 * Prazo de um alvo dentro do `ProcessarConsultaJob` (KYC de empresa: 300 s por CNPJ).
 *
 * Contado do início do job do alvo. Não interrompe o que já começou: só impede fonte nova e nova
 * tentativa.
 *
 * Contrato do lote: `consulta_lotes.resultado_resumo['prazo_segundos']` (int > 0), gravado por quem
 * cria o lote ANTES de despachar o job. Sem a chave, o job não tem prazo. O valor devolvido de cada
 * fonte é o do `precosVenda` do job, como em todo lote à la carte (4 casas; o saldo arredonda o total).
 */
final class PrazoDoAlvo
{
    private function __construct(private readonly CarbonInterface $fim) {}

    public static function iniciar(int $segundos): self
    {
        return new self(now()->addSeconds($segundos));
    }

    public function estourou(): bool
    {
        return $this->restante() === 0;
    }

    /** Segundos que faltam, nunca negativo. */
    public function restante(): int
    {
        return (int) max(0, ceil(($this->fim->getTimestampMs() - now()->getTimestampMs()) / 1000));
    }
}
