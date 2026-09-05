<?php

namespace App\Support;

/**
 * Data DIGITADA pelo usuário que vai para uma origem paga — nascimento, expedição de RG/CIN.
 *
 * Existe porque `before_or_equal:today` não valida data: aceita `0001-05-04` e `0002-04-08`, que é
 * exatamente o que um `<input type="date">` produz enquanto o ano ainda está sendo digitado (o
 * campo já vale `0002-…` no primeiro dígito do ano, e o `change` do browser dispara ali). O valor
 * parcial era gravado no perfil durável, ia para a origem e voltava `608` **faturado**.
 *
 * A janela é 1900-01-01 → hoje: nascimento e expedição de documento não existem fora dela, e
 * qualquer coisa antes de 1900 é dígito faltando, não pessoa centenária.
 */
final class DataInformada
{
    public const MINIMA = '1900-01-01';

    /** Data dentro da janela civil (1900 → hoje). Vazio e formato inválido são `false`. */
    public static function valida(?string $valor): bool
    {
        return self::normalizar($valor) !== null;
    }

    /**
     * Data → `Y-m-d`, aceitando `Y-m-d` (input do painel) ou `d/m/Y` (grafia da RFB). Devolve
     * `null` para vazio, formato inválido, data inexistente (31/02) ou fora da janela.
     */
    public static function normalizar(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            // `!` zera a hora: sem isso `createFromFormat` herda o relógio atual e a comparação com
            // `today` derruba a data de hoje por causa dos minutos.
            $dt = \DateTimeImmutable::createFromFormat('!'.$formato, $valor);

            // Round-trip pega data inexistente: o PHP transborda `2002-02-31` em 3 de março.
            if ($dt === false || $dt->format($formato) !== $valor) {
                continue;
            }

            if ($dt < new \DateTimeImmutable(self::MINIMA) || $dt > new \DateTimeImmutable('today')) {
                return null;
            }

            return $dt->format('Y-m-d');
        }

        return null;
    }

    /**
     * Regra de validação pronta, para usar com `nullable`. Substitui o par
     * `date_format:Y-m-d|before_or_equal:today`, que deixava passar o ano parcial.
     */
    public static function regra(?string $rotulo = null): \Closure
    {
        // Mensagem por rótulo em vez de `messages()['campo.date_format']`: com regra de closure não
        // há chave para o array de mensagens do controller sobrescrever.
        $alvo = $rotulo !== null ? $rotulo.' inválida' : 'A data em :attribute é inválida';

        return static function (string $atributo, mixed $valor, \Closure $falhar) use ($alvo): void {
            if ($valor === null || $valor === '') {
                return;
            }

            if (! is_string($valor) || ! self::valida($valor)) {
                $falhar($alvo.' — informe uma data entre 01/01/1900 e hoje.');
            }
        };
    }
}
