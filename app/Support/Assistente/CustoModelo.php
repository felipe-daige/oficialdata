<?php

namespace App\Support\Assistente;

/**
 * Custo estimado, em R$, de tokens de um modelo de IA. A tabela de preço (US$ por milhão, entrada/saída)
 * e o câmbio são os MESMOS da leitura de matrícula (`cartorio.leitura_matricula.precos_usd` /
 * `cambio_usd_brl`): um ledger de preço de modelo só, para o custo do assistente e o da matrícula
 * não divergirem quando alguém atualizar a tarifa.
 *
 * ⚠️ Estimativa conservadora: cobra toda a entrada pelo preço cheio, sem o desconto de entrada em cache.
 * A fatura da OpenAI é a verdade; isto serve para comparar contas e turnos entre si.
 */
class CustoModelo
{
    /** null = modelo sem preço na tabela (não chutar zero: custo ausente ≠ custo nulo). */
    public static function reais(string $modelo, int $entrada, int $saida): ?float
    {
        $cfg = (array) config('cartorio.leitura_matricula');
        foreach ((array) ($cfg['precos_usd'] ?? []) as $prefixo => $par) {
            if (str_contains($modelo, (string) $prefixo)) {
                $usd = ($entrada * (float) $par[0] + $saida * (float) $par[1]) / 1_000_000;

                return round($usd * (float) ($cfg['cambio_usd_brl'] ?? 5.4), 6);
            }
        }

        return null;
    }
}
