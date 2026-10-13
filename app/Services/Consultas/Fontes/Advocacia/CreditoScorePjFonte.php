<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * Score de crédito e negativações — Sollos #88 · CNPJ — BVS Define Risco Positivo + Score PJ, R$ 1,29.
 * Regras em {@see CreditoScoreFonteBase}.
 */
class CreditoScorePjFonte extends CreditoScoreFonteBase
{
    public function chave(): string
    {
        return 'credito_score_pj';
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    protected function idConsulta(string $tipoPessoa): string
    {
        return (string) config('consultas.providers.sollos.consultas.credito_score_pj', '88');
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.credito_score_pj', 1.29);
    }

    protected function chaveCredito(): string
    {
        return 'registroCredito';
    }
}
