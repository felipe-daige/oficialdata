<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJPR — eproc oficial (1º grau), consulta pública por CPF/CNPJ (21/11/2026).
 *
 * O TJPR aderiu ao eproc em out/2025 e migra do Projudi por fases; o Projudi segue com o resto do
 * acervo e fora da busca nacional (reCAPTCHA por nota). Sem `FonteReconheceNumero`: o prefixo do
 * sequencial que nasce aqui não foi medido, então esta fonte não disputa número com o Projudi —
 * serve à busca por documento. Medição: docs/provedores/tjpr/eproc-smokes.md.
 */
class TjprEprocPrimeiroGrauFonte extends EprocProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjpr_eproc_primeiro_grau';
    }

    protected function tribunal(): string
    {
        return 'tjpr';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Paraná';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.16'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }
}
