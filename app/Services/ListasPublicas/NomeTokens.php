<?php

namespace App\Services\ListasPublicas;

use Illuminate\Support\Str;

/**
 * Palavras significativas de um nome, para casar o alvo com as listas públicas.
 *
 * Sem acento, em caixa alta, só letras e dígitos, sem partícula ("DA", "DOS", "OF") nem sufixo
 * societário ("LTDA", "LIMITED"). A ordem some: a OFAC escreve "MADURO MOROS, Nicolas" e o cadastro
 * diz "NICOLAS MADURO MOROS".
 *
 * A pontuação é o Jaccard dos dois conjuntos, de 0 a 100. É simples de propósito: a tela mostra
 * "possível correspondência, revisar", e uma regra que o operador entende vale mais que um score
 * opaco.
 */
final class NomeTokens
{
    private const IGNORADAS = [
        // partículas
        'DE', 'DA', 'DO', 'DAS', 'DOS', 'DI', 'DU', 'DEL', 'DELLA', 'LA', 'LE', 'EL', 'AL', 'THE', 'OF', 'AND', 'Y', 'E', 'EM',
        // sufixos societários
        'LTDA', 'LTD', 'ME', 'EPP', 'EIRELI', 'SA', 'CIA', 'INC', 'LLC', 'CORP', 'CO', 'LIMITED', 'CORPORATION', 'PLC', 'GMBH', 'BV', 'NV', 'SRL', 'SAS',
        // tratamento
        'MR', 'MRS', 'MS', 'DR', 'SR', 'SRA',
    ];

    /** @return list<string> */
    public static function de(?string $nome): array
    {
        $texto = strtoupper(Str::ascii((string) $nome));
        $texto = (string) preg_replace('/[^A-Z0-9]+/', ' ', $texto);

        $palavras = array_filter(
            explode(' ', $texto),
            fn (string $p) => strlen($p) >= 2 && ! in_array($p, self::IGNORADAS, true),
        );

        $palavras = array_values(array_unique($palavras));
        sort($palavras);

        return $palavras;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    public static function score(array $a, array $b): int
    {
        $uniao = count(array_unique(array_merge($a, $b)));

        return $uniao === 0 ? 0 : (int) round(100 * count(array_intersect($a, $b)) / $uniao);
    }

    /** Literal de array do Postgres (`{"A","B"}`), com aspas mesmo sem precisar. */
    public static function literal(array $tokens): string
    {
        return '{'.implode(',', array_map(fn (string $t) => '"'.$t.'"', $tokens)).'}';
    }
}
