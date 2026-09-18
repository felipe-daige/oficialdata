<?php

namespace App\Support;

/**
 * Estado civil como o TJBA o exige: CÓDIGO, não texto.
 *
 * 🔴 Medido em 2026-09-17, e custou dez requisições para descobrir. O formulário tem um `<select>`
 * cujo `value` é numérico, e mandar a palavra ("Solteiro") derruba o INSERT do tribunal com
 * `JpaSystemException: could not execute statement` — erro de banco, que não diz qual campo está
 * errado. Toda a matriz de PF falhou por isso antes de o `<select>` ser lido.
 */
class EstadoCivilTjba
{
    /** Os 7 do `selectEstadoCivil`, lidos do DOM em 2026-09-17. */
    private const CODIGOS = [
        'casado' => '1',
        'divorciado' => '2',
        'separado judicialmente' => '3',
        'solteiro' => '4',
        'uniao estavel' => '5',
        'viuvo' => '6',
        'outros' => '7',
    ];

    /** O código que o TJBA espera, ou `7` (Outros) quando o cadastro traz algo fora da lista. */
    public static function codigo(?string $estadoCivil): string
    {
        $chave = static::normalizar((string) $estadoCivil);

        if ($chave === '') {
            return self::CODIGOS['outros'];
        }

        foreach (self::CODIGOS as $rotulo => $codigo) {
            if ($chave === $rotulo) {
                return $codigo;
            }
        }

        // "casada", "solteira", "viúva" — o cadastro guarda no gênero de quem preencheu, e a lista
        // do tribunal é masculina. Prefixo resolve sem tabela de flexão.
        foreach (self::CODIGOS as $rotulo => $codigo) {
            if (str_starts_with($chave, mb_substr($rotulo, 0, mb_strlen($rotulo) - 1))) {
                return $codigo;
            }
        }

        return self::CODIGOS['outros'];
    }

    private static function normalizar(string $valor): string
    {
        $sem = preg_replace('/[^a-z ]/', '', mb_strtolower(
            (string) iconv('UTF-8', 'ASCII//TRANSLIT', trim($valor))
        ));

        return trim(preg_replace('/\s+/', ' ', (string) $sem));
    }
}
