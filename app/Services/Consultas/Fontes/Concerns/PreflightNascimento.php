<?php

namespace App\Services\Consultas\Fontes\Concerns;

/**
 * Preflight GRÁTIS da data de nascimento digitada contra a oficial da Receita Federal (injetada no
 * alvo pelo `cadastro_pf`, que roda antes no mesmo lote).
 *
 * Existe porque errar o nascimento numa fonte de antecedentes é cobrado: a PF devolve `608`
 * ("nome, nome da mãe ou data de nascimento não conferem") e o SP devolve `611`/`612` — todos
 * billable. Confrontar de graça o que já está em memória converte uma cobrança por erro de
 * digitação num aviso específico e gratuito.
 *
 * Compartilhado por `AntecedentesPfFonte` e `AntecedentesSpFonte`: era código privado duplicado, e
 * duas fontes com a mesma pergunta precisam da mesma resposta.
 */
trait PreflightNascimento
{
    /**
     * Data → `Y-m-d` aceitando as duas grafias em jogo: o alvo traz ISO (input do painel) e a RFB
     * devolve `d/m/Y`. Sem isso a comparação acusaria divergência onde só há formato diferente.
     */
    protected function dataIso(?string $valor): ?string
    {
        $valor = trim((string) $valor);
        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            $dt = \DateTimeImmutable::createFromFormat('!'.$formato, $valor);
            if ($dt !== false && $dt->format($formato) === $valor) {
                return $dt->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * Nascimento digitado que CONTRADIZ o oficial da Receita. Só acusa divergência quando os dois
     * lados são datas válidas — ausência de preflight nunca bloqueia a consulta.
     */
    protected function nascimentoDivergeDaReceita(array $alvo): bool
    {
        $oficial = $this->dataIso($alvo['birthdate_oficial'] ?? null);
        $informado = $this->dataIso($alvo['birthdate'] ?? null);

        return $oficial !== null && $informado !== null && $oficial !== $informado;
    }

    /** Frase pronta do aviso, com a data oficial em pt-BR. Null quando não há divergência. */
    protected function avisoDivergenciaNascimento(array $alvo): ?string
    {
        if (! $this->nascimentoDivergeDaReceita($alvo)) {
            return null;
        }

        $oficial = $this->dataIso($alvo['birthdate_oficial'] ?? null);

        return 'A data de nascimento informada não confere com a da Receita Federal ('
            .\DateTimeImmutable::createFromFormat('Y-m-d', $oficial)->format('d/m/Y')
            .'). Corrija a ficha do alvo antes de emitir a certidão.';
    }
}
