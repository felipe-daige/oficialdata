<?php

namespace App\Support;

/**
 * O nome de uma parte numa forma COMPARÁVEL: maiúsculas, sem acento, sem pontuação, espaços únicos.
 *
 * Existe para o índice da lista de distribuição do eproc (`eproc_distribuicao_partes`), que só traz
 * NOME — sem CPF/CNPJ. `S.A.` e `SA`, `Ltda.` e `LTDA` precisam cair na mesma chave, senão a mesma
 * empresa vira duas e o cliente deixa de ser achado.
 */
final class NomeParte
{
    public static function normalizar(?string $nome): string
    {
        $nome = trim((string) $nome);

        if ($nome === '') {
            return '';
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $nome);
        $nome = strtoupper($ascii === false ? $nome : $ascii);
        // Pontos de sigla somem colados (`S.A.` → `SA`); o resto da pontuação vira espaço.
        $nome = preg_replace('/\.(?=[A-Z0-9]\b)|(?<=\b[A-Z])\./', '', $nome) ?? $nome;
        $nome = preg_replace('/[^A-Z0-9]+/', ' ', $nome) ?? $nome;

        return trim(preg_replace('/\s+/', ' ', $nome) ?? $nome);
    }
}
