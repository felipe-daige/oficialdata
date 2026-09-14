<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/**
 * TJRS · "Certidão Judicial Cível Negativa de 1º Grau" (`tipoDocumento` 3, classe `cciv1`).
 *
 * A natureza sai do PDF real emitido em 2026-09-14 (código de controle
 * `4056f83d9ccc0363f6ca990b4033e283`): *"por não constar distribuição de ação cível em tramitação
 * contra a seguinte parte interessada"*.
 *
 * ⚠️ O título do documento é "CERTIDÃO JUDICIAL CÍVEL NEGATIVA" — o MESMO da certidão de falência.
 * Quem separa as duas é esta frase, e é por isso que a conferência de natureza existe.
 */
class TjrsCivelFonte extends TjrsDistribuicaoFonteBase
{
    public function chave(): string
    {
        return 'certidao_tjrs_civel';
    }

    protected function tipoDocumento(): string
    {
        return '3';
    }

    /** `^ação cível$` — não casa com a falimentar, que começa por "açãofalimentar". */
    protected function natureza(): string
    {
        return '/^a[çc][ãa]o\s*c[íi]vel$/iu';
    }

    protected function objeto(): string
    {
        return 'ação cível';
    }
}
