<?php

namespace App\Support\Api;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Consultas\FranquiaCota;
use App\Support\Planos\EscadaPlanos;

/**
 * Preço da busca processual nacional pela API — por BUSCA, não por tribunal.
 *
 * Decidido pelo Felipe (11/11/2026): R$ 3,90 avulso, R$ 2,90 assinante, e quem tem cota de
 * consultas gasta 1 unidade e paga R$ 0. Desde 09/12/2026 só a cota MENSAL (acordos): na cota
 * diária da escada a busca sai pelo preço ({@see FranquiaCota::buscaUsaCota()}). FIXADOS em 12/11/2026 (custo real medido: R$ 0,30 a
 * R$ 0,66 por busca), em `config('api.busca_nacional')` para mudar sem deploy.
 *
 * 🔴 **Não passa por `CatalogoFontesAvulsas::precificar()`.** Aquele soma tribunal a tribunal (com o
 * TJBA PJe como extraordinário, fora da cota); aqui o produto é a busca inteira. O total é rateado
 * por tribunal só para virar `precosVenda` do job — é isso que faz o estorno por fonte que já
 * existe devolver `total ÷ N` por tribunal que falha, sem código novo de estorno.
 *
 * Acordo personalizado (cortesia, preço fixo, custo) não muda este preço: cortesia zera a tela,
 * nunca a chamada de robô — a mesma lógica do piso do canal.
 *
 * "Assinante" é a mesma régua da faixa da API ({@see FaixaPrecoApi}): plano da categoria integrador.
 *
 * Spec: docs/plataforma/api/busca-processual-nacional.md §3.6.
 */
final class PrecoBuscaNacional
{
    /** `fonte_chave` da única linha de `franquia_consumos` que a busca grava. */
    public const CHAVE_COTA = 'busca_processual_nacional';

    /**
     * @param  list<string>  $fontes
     * @return array{coberta: bool, total: float, precos: array<string, float>, motivo: string}
     */
    public static function cotar(User $dono, array $fontes): array
    {
        // Cortesia por conta (piloto com teto, 23/11/2026): R$ 0 e sem gastar a cota do plano.
        if (CortesiaBuscaNacional::restantes($dono) > 0) {
            return ['coberta' => false, 'total' => 0.0, 'precos' => array_fill_keys($fontes, 0.0), 'motivo' => 'cortesia'];
        }

        if (app(FranquiaCota::class)->cabeBusca($dono)) {
            return ['coberta' => true, 'total' => 0.0, 'precos' => array_fill_keys($fontes, 0.0), 'motivo' => 'cota'];
        }

        $assinante = self::assinante($dono);
        $total = self::precoForaDaCota($dono);

        return [
            'coberta' => false,
            'total' => $total,
            'precos' => self::ratear($total, $fontes),
            'motivo' => $assinante ? 'assinante' : 'avulso',
        ];
    }

    /**
     * Quanto `$quantidade` buscas debitam agora, na ordem de `cotar()`: cortesia, cota, preço. Preço × N
     * mostrava R$ 0 para quem tinha 2 cortesias e pedia 5.
     */
    public static function totalPara(User $dono, int $quantidade, int $cotaJaReservada = 0): float
    {
        return self::orcamento($dono, $quantidade, $cotaJaReservada)['total'];
    }

    /** @return array{total:float, unidades:int} As cortesias não consomem a franquia da conta. */
    public static function orcamento(User $dono, int $quantidade, int $cotaJaReservada = 0): array
    {
        $pagas = max(0, $quantidade - CortesiaBuscaNacional::restantes($dono));
        $franquia = app(FranquiaCota::class);
        $cota = $franquia->buscaUsaCota($dono)
            ? max(0, $franquia->restante($dono, \App\Support\Consultas\EixoFranquia::CONSULTAS) - $cotaJaReservada)
            : 0;

        return ['total' => round(max(0, $pagas - $cota) * self::precoForaDaCota($dono), 2), 'unidades' => min($pagas, $cota)];
    }

    /** O que a busca custa a esta conta quando a cota não cobre — é o valor riscado no card da cota. */
    public static function precoForaDaCota(User $dono): float
    {
        return round((float) config(self::assinante($dono) ? 'api.busca_nacional.preco_assinante' : 'api.busca_nacional.preco_avulso'), 2);
    }

    private static function assinante(User $dono): bool
    {
        return (EscadaPlanos::caps($dono)['categoria'] ?? null) === SubscriptionPlan::CATEGORIA_INTEGRADOR;
    }

    /**
     * Partes iguais em centavos; o resto de centavos vai para a PRIMEIRA fonte. A soma fecha exata.
     *
     * @param  list<string>  $fontes
     * @return array<string, float>
     */
    public static function ratear(float $total, array $fontes): array
    {
        $n = count($fontes);
        if ($n === 0) {
            return [];
        }

        $totalCentavos = (int) round($total * 100);
        $parte = intdiv($totalCentavos, $n);
        $resto = $totalCentavos - $parte * $n;

        $precos = [];
        foreach (array_values($fontes) as $i => $fonte) {
            $precos[$fonte] = round(($parte + ($i === 0 ? $resto : 0)) / 100, 2);
        }

        return $precos;
    }

    /** Mesmo documento na mesma conta dentro da janela: o resultado guardado, sem robô. */
    public static function reaproveitado(): float
    {
        return round((float) config('api.busca_nacional.preco_reaproveitado', 0.30), 2);
    }
}
