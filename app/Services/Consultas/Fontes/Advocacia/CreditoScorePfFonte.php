<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Score de crédito e negativações — Sollos #49 · CPF — SCPC Net + Protesto + Score PF, R$ 0,89.
 * Regras em {@see CreditoScoreFonteBase}.
 */
class CreditoScorePfFonte extends CreditoScoreFonteBase
{
    public function chave(): string
    {
        return 'credito_score_pf';
    }

    public function aceitaPessoa(): array
    {
        return ['PF'];
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.credito_score_pf', '49');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.credito_score_pf', 0.89);
    }

    protected function chaveCredito(): string
    {
        return 'credito';
    }
}
