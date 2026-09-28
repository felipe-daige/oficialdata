<?php

namespace App\Support\Financeiro;

use App\Models\MercadoPagoPayment;

/**
 * Quanto de cada lançamento do ledger é saldo PROMOCIONAL, e não dinheiro que entrou.
 *
 * 🔴 Existe porque a margem da trilha admin contava como receita tudo que saía do saldo. Em
 * 2026-09-27 o ledger de produção tinha R$ 3.700 creditados e só R$ 400 vindos de pagamento
 * (Mercado Pago): o resto era trial, ajuste do admin ("saldo para testes"), recarga demo e saldo
 * incluso do plano — este último gravado como `purchase`, então nem o tipo separava. Consulta paga
 * com saldo de trial não gera lucro nenhum, e a tela mostrava margem positiva nela.
 *
 * Regras (decididas pelo Felipe em 2026-09-27):
 *  - Receita é SÓ o que entrou por `MercadoPagoPayment`. Qualquer outra entrada é promocional.
 *  - Débito gasta o promocional primeiro — a mesma ordem que o `SaldoService` já aplicava ao
 *    trial (`trial_credits_remaining`). Expiração e ajuste negativo também.
 *  - Estorno de compra no MP sai do pago: é o dinheiro que voltou ao cliente.
 *  - Estorno de consumo devolve na proporção do débito de mesma origem. Sem origem conhecida,
 *    volta como promocional — o erro, se houver, subestima a receita, nunca a infla.
 *
 * Funções puras: o `SaldoService` aplica em cada lançamento novo e o comando
 * `saldo:ratear-promocional` reproduz o histórico com a MESMA regra.
 */
final class RateioPromocional
{
    /** Origens de entrada que são dinheiro de verdade. */
    public const ORIGENS_PAGAS = [MercadoPagoPayment::class];

    /**
     * @param  float  $amount  o lançamento, com sinal
     * @param  float  $promocionalAntes  saldo promocional antes do lançamento
     * @param  float  $saldoAntes  saldo total antes do lançamento
     * @param  array{debitado: float, promocional: float}|null  $origem  débitos anteriores da mesma
     *                                                                   origem (valores positivos), para estorno
     * @return float a parte promocional, com o mesmo sinal de `$amount`
     */
    public static function ratear(
        float $amount,
        string $type,
        ?string $sourceType,
        float $promocionalAntes,
        float $saldoAntes,
        ?array $origem,
    ): float {
        $amount = round($amount, 2);

        if ($amount > 0) {
            if (TipoSaldo::natureza($type) === TipoSaldo::NATUREZA_ESTORNO) {
                if ($origem !== null && $origem['debitado'] > 0) {
                    $proporcao = min(1.0, max(0.0, $origem['promocional'] / $origem['debitado']));

                    return round($amount * $proporcao, 2);
                }

                return $amount;
            }

            return in_array($sourceType, self::ORIGENS_PAGAS, true) ? 0.0 : $amount;
        }

        if ($amount < 0) {
            $valor = -$amount;
            $promocional = max(0.0, $promocionalAntes);

            if ($type === 'purchase_refund') {
                $pago = max(0.0, $saldoAntes - $promocional);

                return -round(max(0.0, $valor - min($valor, $pago)), 2);
            }

            return -round(min($valor, $promocional), 2);
        }

        return 0.0;
    }

    /** Saldo promocional depois do lançamento, contido em [0, saldo total]. */
    public static function saldoApos(float $promocionalAntes, float $valorPromocional, float $saldoApos): float
    {
        return round(min(max(0.0, $saldoApos), max(0.0, $promocionalAntes + $valorPromocional)), 2);
    }
}
