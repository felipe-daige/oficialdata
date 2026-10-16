<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Parse canônico de datas no formato brasileiro d/m/Y (padrão das fontes InfoSimples,
 * ex.: data_validade de certidões). Carbon::parse('05/08/2026') interpreta m/d/Y
 * (8 de maio) — usar este helper sempre que a origem do dado for pt-BR.
 */
class DataBr
{
    public static function parse(?string $valor): ?Carbon
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        if (preg_match('#^\d{2}/\d{2}/\d{4}$#', $valor)) {
            try {
                return Carbon::createFromFormat('d/m/Y', $valor)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        // Data BR COM hora (`14/10/2026 11:51:42`), como o PJe publica as movimentações. Sem este
        // ramo o `Carbon::parse` lia no formato americano: `01/10` virava 10 de janeiro e dia > 12
        // virava null — movimentação do PJe com data errada ou sumida (achado em 2026-10-16).
        if (preg_match('#^(\d{2}/\d{2}/\d{4}) (\d{2}:\d{2})(:\d{2})?$#', $valor, $m)) {
            try {
                $data = Carbon::createFromFormat('!d/m/Y H:i:s', $m[1].' '.$m[2].($m[3] ?? ':00'));

                return $data !== false && $data->format('d/m/Y') === $m[1] ? $data : null;
            } catch (\Throwable) {
                return null;
            }
        }

        // Formatos não-BR (ISO 8601 etc.) seguem o parse padrão.
        try {
            return Carbon::parse($valor);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Data de origem externa pronta para leitura em pt-BR. A RFB, o dump de sócios e a Minha
     * Receita publicam ISO (`2022-03-16`) e o produto exibia isso cru — quem lê a rede lê
     * `16/03/2022`. Competência mensal (`2026-07`) vira `07/2026`.
     *
     * O reconhecimento é por FORMA, nunca por `Carbon::parse` solto: o valor chega de campo de
     * texto livre da origem, e `Carbon` transforma qualquer coisa parecida com número numa data.
     * O que não tem forma de data volta exatamente como veio.
     */
    public static function formatar(?string $valor): ?string
    {
        $valor = trim((string) $valor);

        if ($valor === '') {
            return null;
        }

        // Já está em pt-BR (d/m/Y ou m/Y): devolver intacto evita reinterpretar o que a origem
        // pt-BR já entregou pronto.
        if (preg_match('#^\d{2}/\d{2}/\d{4}$#', $valor) || preg_match('#^\d{2}/\d{4}$#', $valor)) {
            return $valor;
        }

        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})(?:[T ]|$)#', $valor, $partes)) {
            return checkdate((int) $partes[2], (int) $partes[3], (int) $partes[1])
                ? $partes[3].'/'.$partes[2].'/'.$partes[1]
                : $valor;
        }

        if (preg_match('#^(\d{4})-(\d{2})$#', $valor, $partes)) {
            return ((int) $partes[2] >= 1 && (int) $partes[2] <= 12)
                ? $partes[2].'/'.$partes[1]
                : $valor;
        }

        return $valor;
    }
}
