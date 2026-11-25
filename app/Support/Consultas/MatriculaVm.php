<?php

namespace App\Support\Consultas;

/**
 * Matrícula no formulário da VISUALIZAÇÃO do ONR — regra medida em 21/11/2026 com o preparo
 * gratuito (R$ 0) no 1º RI de Palhoça/SC: o servidor conta CARACTERES; com mais de 7, lê o número
 * como CNM (Código Nacional de Matrícula) e confere o módulo 97.
 *
 * | Enviado     | ONR                                   |
 * |-------------|---------------------------------------|
 * | `1234567`   | confirmação                           |
 * | `123.456`   | confirmação                           |
 * | `12345678`  | "CNM inválido!"                       |
 * | `1.234.567` | "CNM inválido!" (7 dígitos, 9 chars)  |
 * | `10000022`  | módulo 97 ok → "mais de 1 cartório"   |
 *
 * O inteiro teor aceitou `12345678` e `1.234.567`: esta regra é SÓ da visualização.
 *
 * Consequência que este arquivo resolve: o contrato publicado aceita zeros à esquerda e pontuação,
 * e `0000000000021916` ou `1.234.567` iam ao ONR como CNM inválido. Fora do CNM, pontuação e zeros
 * à esquerda são forma, não número — o robô já compara a confirmação só por dígitos sem zeros.
 */
final class MatriculaVm
{
    public const LIMITE = 7;

    /** O valor que o robô digita no formulário. A intenção do pedido guarda o que o cliente mandou. */
    public static function paraOnr(string $matricula): string
    {
        $limpo = trim($matricula);
        if (mb_strlen($limpo) <= self::LIMITE || self::cnmValido($limpo) || ! self::soNumero($limpo)) {
            return $limpo;
        }

        $curta = ltrim((string) preg_replace('/\D/', '', $limpo), '0');

        return $curta !== '' && strlen($curta) <= self::LIMITE ? $curta : $limpo;
    }

    /** Motivo de recusa, ou null. Só para o que o ONR certamente recusa — dúvida não recusa. */
    public static function recusa(string $matricula): ?string
    {
        $limpo = trim($matricula);
        if ($limpo === '' || ! self::soNumero($limpo) || mb_strlen(self::paraOnr($limpo)) <= self::LIMITE) {
            return null;
        }

        if (Cnm::de($limpo) !== null) {
            return self::cnmValido($limpo) ? null
                : 'O CNM informado não confere nos dígitos verificadores, e o ONR o recusaria. Confira o CNM ou '
                    .'informe o número da matrícula do imóvel. Nenhum pedido foi feito e nada foi cobrado.';
        }

        return 'Na visualização, o ONR lê número com mais de 7 dígitos como CNM (Código Nacional de Matrícula). '
            .'Informe o número da matrícula do imóvel, com até 7 dígitos, ou o CNM completo de 16 dígitos. '
            .'Nenhum pedido foi feito e nada foi cobrado.';
    }

    private static function soNumero(string $valor): bool
    {
        return preg_match('/^[\d.\s\/-]+$/', $valor) === 1;
    }

    /** CNM de 16 dígitos com módulo 97 = 1, a conta que o próprio ONR faz (ISO 7064). */
    private static function cnmValido(string $valor): bool
    {
        if (Cnm::de($valor) === null) {
            return false;
        }

        $resto = 0;
        foreach (str_split((string) preg_replace('/\D/', '', $valor)) as $d) {
            $resto = ($resto * 10 + (int) $d) % 97;
        }

        return $resto === 1;
    }
}
