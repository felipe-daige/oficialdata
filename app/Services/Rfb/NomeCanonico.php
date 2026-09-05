<?php

namespace App\Services\Rfb;

/**
 * A forma canônica de um nome: MAIÚSCULA, sem acento, sem espaço dobrado.
 *
 * Existe porque os dois lados do casamento precisam da MESMA forma, e o casamento é por igualdade
 * exata — é o que sobra quando o CPF do sócio vem mascarado na origem. A normalização acontece na
 * escrita (importador) e na pergunta (busca); nunca dentro da query, senão o índice de `doc_socio`
 * perde a serventia e a varredura vira sequencial em 28 milhões de linhas.
 */
final class NomeCanonico
{
    private const ACENTOS = [
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E',
        'Ë' => 'E', 'Í' => 'I', 'Ì' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ó' => 'O', 'Ò' => 'O', 'Ô' => 'O',
        'Õ' => 'O', 'Ö' => 'O', 'Ú' => 'U', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
        'á' => 'A', 'à' => 'A', 'â' => 'A', 'ã' => 'A', 'ä' => 'A', 'é' => 'E', 'è' => 'E', 'ê' => 'E',
        'ë' => 'E', 'í' => 'I', 'ì' => 'I', 'î' => 'I', 'ï' => 'I', 'ó' => 'O', 'ò' => 'O', 'ô' => 'O',
        'õ' => 'O', 'ö' => 'O', 'ú' => 'U', 'ù' => 'U', 'û' => 'U', 'ü' => 'U', 'ç' => 'C', 'ñ' => 'N',
    ];

    public static function normalizar(string $nome): string
    {
        // O dump vem em LATIN1; o cadastro do app vem em UTF-8. Só converte o que não é UTF-8
        // válido — converter duas vezes transformaria "JOSÉ" em "JOSÃ‰".
        if (! preg_match('//u', $nome)) {
            $nome = mb_convert_encoding($nome, 'UTF-8', 'ISO-8859-1');
        }

        $nome = strtoupper(strtr($nome, self::ACENTOS));

        if (str_contains($nome, '  ')) {
            $nome = (string) preg_replace('/ {2,}/', ' ', $nome);
        }

        return trim($nome);
    }
}
