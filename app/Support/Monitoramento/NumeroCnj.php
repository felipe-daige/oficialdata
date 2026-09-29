<?php

namespace App\Support\Monitoramento;

/**
 * Acha um número de processo CNJ dentro de um texto livre — a linha de uma lista de card.
 *
 * Existe para o botão "Monitorar" dos cards de resultado
 * (docs/produtos/monitoramento-processos/monitorar-a-partir-do-card.md): as listas do presenter são
 * TEXTO ("Processo: X · Classe: Y"), e o número precisa sair estruturado do presenter, nunca de
 * regex no Blade.
 *
 * 🔴 O dígito verificador (módulo 97, Res. CNJ 65/2008) é conferido de propósito. Linha de card
 * carrega muito número comprido — matrícula, inscrição, protocolo — e 20 dígitos que não são
 * processo virariam um botão que oferece monitorar lixo. Processo do TCU (`015.398/2002-5`) não é
 * CNJ e fica sem botão até existir origem para ele.
 */
final class NumeroCnj
{
    /**
     * Formatado (`NNNNNNN-DD.AAAA.J.TR.OOOO`) ou cru (20 dígitos), nunca fatia de número maior.
     */
    private const PADRAO = '/(?<![\d.\-\/])(\d{7}-?\d{2}\.?\d{4}\.?\d\.?\d{2}\.?\d{4})(?![\d\-\/]|\.\d)/';

    /** Primeiro número CNJ válido do texto, só dígitos; null quando não há. */
    public static function extrair(?string $texto): ?string
    {
        if ($texto === null || $texto === '' || ! preg_match_all(self::PADRAO, $texto, $achados)) {
            return null;
        }

        foreach ($achados[1] as $candidato) {
            $digitos = preg_replace('/\D/', '', $candidato) ?? '';

            if (strlen($digitos) === 20 && self::dvValido($digitos)) {
                return $digitos;
            }
        }

        return null;
    }

    /**
     * Valor do campo `Processo:` de uma linha de card, quando não é CNJ (ex.: TCU `015.398/2002-5`).
     *
     * Só o rótulo exato — "Processo" como PRIMEIRA palavra do campo — para não pegar "Nº do
     * processo administrativo" ou texto corrido. Null quando não há o campo.
     */
    public static function rotulado(?string $texto): ?string
    {
        if ($texto === null || ! preg_match('/(?:^|\s[·;]\s)Processo:\s*([^·;]+?)\s*(?=\s[·;]\s|$)/u', $texto, $m)) {
            return null;
        }

        $valor = trim($m[1]);

        return preg_match('/\d/', $valor) ? mb_substr($valor, 0, 40) : null;
    }

    /** DV = 98 − (NNNNNNN AAAA J TR OOOO 00 mod 97). */
    public static function dvValido(string $digitos): bool
    {
        if (! preg_match('/^\d{20}$/', $digitos)) {
            return false;
        }

        $base = substr($digitos, 0, 7).substr($digitos, 9, 11).'00';
        $resto = 0;

        foreach (str_split($base) as $c) {
            $resto = ($resto * 10 + (int) $c) % 97;
        }

        return str_pad((string) (98 - $resto), 2, '0', STR_PAD_LEFT) === substr($digitos, 7, 2);
    }
}
