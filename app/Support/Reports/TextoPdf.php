<?php

namespace App\Support\Reports;

/**
 * Texto que não se parte em lugar errado no PDF: "R$" não fica numa linha e o número na outra, e a última
 * palavra não desce sozinha. Usa o espaço que não quebra (U+00A0), que o dompdf respeita.
 */
final class TextoPdf
{
    private const NB = "\u{00A0}";

    /** Moedas de antes do real, comuns em matrícula antiga. */
    private const MOEDA_ANTIGA = '/^(N?Cr\$|NCz\$|Cz\$|CR\$)/u';

    public static function junto(?string $texto): string
    {
        $t = trim((string) $texto);
        // "R$ 3.200,00", "Cz$ 1.000".
        $t = (string) preg_replace('/(\p{L}{1,3}\$)\s+(?=\d)/u', '$1'.self::NB, $t);
        // "1 protesto", "30 dias": a quantidade com o que ela conta.
        $t = (string) preg_replace('/(?<![\d.,\/-])(\d{1,4})\s+(?=\p{Ll})/u', '$1'.self::NB, $t);
        // "Ato Av.5", "ato R.4".
        $t = (string) preg_replace('/\b([Aa]to)\s+(?=(?:Av|R)\.)/u', '$1'.self::NB, $t);

        // Frase longa: as três últimas palavras descem juntas. Em texto curto, prender tudo impediria a quebra.
        if (mb_strlen($t) > 40) {
            // `[^ ]` e não `\S`: o `\S` não casa com o espaço que não quebra, e "1 para" já vem preso.
            $t = (string) preg_replace('/ ([^ ]{1,12}) ([^ ]{1,12})$/u', ' $1'.self::NB.'$2', $t);
            $t = (string) preg_replace('/ ([^ ]{1,15})$/u', self::NB.'$1', $t);
        }

        return $t;
    }

    /** O valor como a matrícula escreveu; moeda de antes do real leva o aviso. */
    public static function dinheiro(?string $valor): ?string
    {
        $v = trim((string) $valor);
        if ($v === '') {
            return null;
        }

        return self::junto($v).(preg_match(self::MOEDA_ANTIGA, $v) === 1 ? ' (moeda'.self::NB.'antiga)' : '');
    }

    /** "EXECUÇÃO FISCAL" vira "Execução fiscal"; texto que já tem minúsculas fica como veio. */
    public static function frase(?string $texto): string
    {
        $t = trim((string) $texto);

        return $t !== '' && mb_strtoupper($t) === $t ? mb_strtoupper(mb_substr($t, 0, 1)).mb_strtolower(mb_substr($t, 1)) : $t;
    }
}
