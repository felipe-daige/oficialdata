<?php

namespace App\Support\Consultas;

use App\Models\ConsultaLote;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\DB;

/**
 * Orçamento de custo por consulta: o que uma fonte de custo VARIÁVEL ainda pode gastar neste lote.
 *
 * Felipe, 24/11/2026: "mesmo com o teto não pode exceder o que o usuário paga, não podemos ficar no
 * prejuízo". O teto por fonte (`consultas.retry.auto.teto_gasto_reais`) só barra a PRÓXIMA repetição:
 * o PJe do TJBA vai a R$ 1,60 por chamada, então os dois graus repetindo passavam de R$ 7 numa busca
 * nacional de R$ 3,90 (o lote 1170 custou R$ 14,23).
 *
 * Orçamento = o que o cliente pagou × (1 − impostos e taxas), menos a reserva das outras fontes, e o
 * que sobra é repartido entre as fontes variáveis que ainda não rodaram (o 2º grau não fica sem nada
 * porque o 1º gastou tudo). "Pagou", nesta ordem: a soma dos preços de venda; na busca nacional pela
 * cota, a unidade do plano (mensalidade ÷ consultas do mês); na cortesia, o preço avulso. Sem preço de
 * venda (lote de plano, monitoramento) não há orçamento.
 *
 * Gasto: o do lote inteiro em `provedor_custos` quando o lote tem um alvo só (as fatias da busca
 * nacional são jobs diferentes); com vários alvos, só o desta execução, porque a tabela não diz o alvo.
 *
 * Spec: docs/plataforma/camada-consultas/auto-retry-e-dedup-intra-lote.md §"Orçamento por consulta".
 */
final class OrcamentoCustoConsulta
{
    /** @return list<string> */
    public static function fontes(): array
    {
        return array_values((array) config('consultas.orcamento_custo.fontes', []));
    }

    /**
     * R$ que a fonte ainda pode gastar nesta chamada (centavos para baixo), ou null sem orçamento.
     *
     * @param  array<string, float>|null  $precosVenda
     * @param  array<string, float>  $gastoNestaExecucao  R$ por fonte já gastos por este job
     */
    public static function restante(ConsultaLote $lote, string $chave, ?array $precosVenda, array $gastoNestaExecucao = []): ?float
    {
        $variaveis = self::fontes();
        if (! in_array($chave, $variaveis, true)) {
            return null;
        }

        $nacional = (array) ($lote->resultado_resumo['busca_nacional'] ?? []);
        $fontesDoLote = array_values((array) ($nacional !== [] ? ($nacional['fontes'] ?? []) : ($lote->fontes_selecionadas ?? [])));
        $pago = self::pago($lote, $nacional, $precosVenda, $fontesDoLote);
        if ($pago === null) {
            return null;
        }

        $impostos = min(99.0, max(0.0, (float) config('advocacia.custo_impostos_taxas_pct', 15))) / 100;
        $reserva = $nacional !== []
            ? (float) config('consultas.orcamento_custo.reserva_busca_nacional', 0.95)
            : array_sum(array_map(BuscaProcessual::custoDe(...), array_diff($fontesDoLote, $variaveis)));

        $doLote = (int) $lote->total_participantes <= 1 ? self::gastoNoLote((int) $lote->id, $variaveis) : [];
        $gasto = [];
        foreach ($variaveis as $fonte) {
            $gasto[$fonte] = max((float) ($doLote[$fonte] ?? 0), (float) ($gastoNestaExecucao[$fonte] ?? 0));
        }

        $sobra = $pago * (1 - $impostos) - $reserva - array_sum($gasto);
        $aindaNaoRodaram = array_filter(
            array_intersect($variaveis, $fontesDoLote),
            fn (string $fonte) => $fonte !== $chave && $gasto[$fonte] <= 0,
        );

        return floor(max(0.0, $sobra) / (1 + count($aindaNaoRodaram)) * 100 + 1e-9) / 100;
    }

    /** @param  list<string>  $fontesDoLote */
    private static function pago(ConsultaLote $lote, array $nacional, ?array $precosVenda, array $fontesDoLote): ?float
    {
        if ($nacional !== []) {
            $soma = array_sum(array_map('floatval', (array) ($nacional['precos'] ?? [])));
            if ($soma > 0) {
                return $soma;
            }
            $dono = User::find($lote->user_id);

            return ! empty($nacional['cota_registro_id']) && $dono !== null
                ? self::valorDaUnidade($dono)
                : (float) config('api.busca_nacional.preco_avulso', 3.90);
        }

        if ($precosVenda === null) {
            return null;
        }
        $soma = array_sum(array_map(fn (string $f) => (float) ($precosVenda[$f] ?? 0), $fontesDoLote));
        // Relatório: a parte do preço dele que pode ir para as fontes variáveis, já sem depender do plano da conta.
        if ($soma <= 0 && isset($lote->resultado_resumo['teto_custo'])) {
            return (float) $lote->resultado_resumo['teto_custo'];
        }
        $dono = User::find($lote->user_id);

        return $soma > 0 ? $soma : ($dono !== null ? self::valorDaUnidade($dono) : 0.0);
    }

    /** O que uma unidade da cota vale para a conta: mensalidade ÷ consultas do mês. */
    public static function valorDaUnidade(User $quem): float
    {
        $dono = $quem->accountOwner();
        $centavos = (int) (SubscriptionPlan::where('codigo', EscadaPlanos::codigo($dono))->value('preco_mensal_centavos') ?? 0);
        // O Personalizado é uma linha de preço 0: o valor real é o do acordo (`EntitlementService::mensalidadeDaAssinatura`).
        $acordo = $dono->subscription?->acordo_personalizado;
        if (is_array($acordo) && is_numeric($acordo['mensalidade_centavos'] ?? null)) {
            $centavos = max($centavos, (int) $acordo['mensalidade_centavos']);
        }
        $cota = EscadaPlanos::cotaMensalEquivalente(EscadaPlanos::caps($dono));

        return $centavos > 0 && $cota > 0
            ? $centavos / 100 / $cota
            : (float) config('consultas.orcamento_custo.valor_unidade_padrao', 1.46);
    }

    /**
     * @param  list<string>  $fontes
     * @return array<string, float>
     */
    private static function gastoNoLote(int $loteId, array $fontes): array
    {
        return DB::table('provedor_custos')
            ->where('consulta_lote_id', $loteId)
            ->whereIn('fonte_chave', $fontes)
            ->groupBy('fonte_chave')
            ->selectRaw('fonte_chave, sum(custo_reais) as gasto')
            ->pluck('gasto', 'fonte_chave')
            ->map(fn ($v) => (float) $v)
            ->all();
    }
}
