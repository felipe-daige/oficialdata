<?php

namespace App\Services\Planos;

use App\Models\ConsultaLote;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Advocacia\CatalogoFontesAvulsas;
use App\Services\Consultas\Contracts\FontePrecoDinamico;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\CustoFonte;
use App\Support\Consultas\EixoFranquia;

/**
 * Quanto o cliente pagaria em cada plano pelo MESMO uso real dos últimos dias (2026-10-08).
 *
 * Existe para o cliente que usa muito sem assinar perceber que um plano sai mais barato. Usa as
 * consultas que ele de fato fez (lotes do período, fonte × alvos) e reprecifica tudo pela tabela
 * VIGENTE: o Gratuito pela categoria, cada plano pela cota mensal + desconto percentual com piso
 * de custo + margem mínima — as mesmas regras de `CatalogoFontesAvulsas::precoDe()`.
 *
 * Fora da conta, de propósito: fonte de cartório (emolumento cotado por alvo, não muda com o
 * plano) e fonte grátis para todos. O resultado é estimativa de vitrine, nunca cobrança.
 */
class ComparativoEconomia
{
    public function __construct(
        private CatalogoFontesAvulsas $catalogo,
        private EntitlementService $entitlements,
    ) {}

    /**
     * @return array{dias: int, consultas: int, gasto_gratuito: float, pago_no_periodo: float,
     *     plano_atual: string, planos: list<array<string, mixed>>, melhor: ?array<string, mixed>}|null
     */
    public function paraUsuario(User $user, int $dias = 30): ?array
    {
        $celulas = $this->celulas($user->id, $dias);
        if ($celulas === []) {
            return null;
        }

        $gastoGratuito = 0.0;
        foreach ($celulas as [$chave, $n]) {
            $gastoGratuito += $this->catalogo->precoGratuitoDe($chave) * $n;
        }

        $planos = [];
        foreach ($this->planosPagos() as $plano) {
            $consultas = $this->custoNoPlano($celulas, $plano);
            $mensalidade = round($plano->preco_mensal_centavos / 100, 2) + 0.0;
            $total = round($mensalidade + $consultas, 2);
            $planos[] = [
                'codigo' => $plano->codigo,
                'nome' => $plano->nome,
                'mensalidade' => $mensalidade,
                'consultas' => round($consultas, 2),
                'total' => $total,
                'economia' => round($gastoGratuito - $total, 2),
            ];
        }

        $melhor = collect($planos)->sortBy('total')->first();

        return [
            'dias' => $dias,
            'consultas' => array_sum(array_column($celulas, 1)),
            'gasto_gratuito' => round($gastoGratuito, 2),
            'pago_no_periodo' => round((float) ConsultaLote::where('user_id', $user->id)
                ->where('created_at', '>=', now()->subDays($dias))->sum('creditos_cobrados'), 2),
            'plano_atual' => $this->entitlements->planoContratado($user)->codigo,
            'planos' => $planos,
            // Só recomenda quando o plano sai mais barato que continuar no Gratuito.
            'melhor' => $melhor !== null && $melhor['economia'] > 0 ? $melhor : null,
        ];
    }

    /**
     * As consultas do período, em ordem de compra: [chave, quantidade de alvos].
     *
     * @return list<array{0: string, 1: int}>
     */
    private function celulas(int $userId, int $dias): array
    {
        $out = [];
        $lotes = ConsultaLote::where('user_id', $userId)
            ->where('created_at', '>=', now()->subDays($dias))
            ->whereNotNull('fontes_selecionadas')
            ->orderBy('created_at')
            ->get(['fontes_selecionadas', 'total_participantes']);

        foreach ($lotes as $lote) {
            $alvos = max(1, (int) $lote->total_participantes);
            foreach ((array) $lote->fontes_selecionadas as $chave) {
                $fonte = $this->catalogo->fonteDe((string) $chave);
                if ($fonte === null || $fonte instanceof FontePrecoDinamico
                    || $this->catalogo->precoGratuitoDe((string) $chave) <= 0.0) {
                    continue;
                }
                $out[] = [(string) $chave, $alvos];
            }
        }

        return $out;
    }

    /** Cota do mês primeiro (em ordem de compra), o resto pelo preço do plano. */
    private function custoNoPlano(array $celulas, SubscriptionPlan $plano): float
    {
        $caps = (array) $plano->capabilities;
        $restante = [
            EixoFranquia::CONSULTAS => \App\Support\Planos\EscadaPlanos::cotaMensalEquivalente($caps),
            EixoFranquia::CERTIDOES => (int) ($caps['certidoes_inclusas_mes'] ?? 0),
            EixoFranquia::PROTESTO_DIVIDA => (int) ($caps['protesto_divida_inclusas_mes'] ?? 0),
            // Investigativos (2026-10-14): no mês, o Ilimitado rende no máximo o uso justo × 30, e a
            // cota diária (08/12/2026) o dia × 30. Teto, como `cotaMensalEquivalente()`.
            EixoFranquia::LOCALIZACAO => match (true) {
                (bool) ($caps['localizacao_ilimitada'] ?? false) => (int) ($caps['localizacao_teto_dia'] ?? 0) * 30,
                (int) ($caps['localizacao_inclusas_dia'] ?? 0) > 0 => (int) $caps['localizacao_inclusas_dia'] * 30,
                default => (int) ($caps['localizacao_inclusas_mes'] ?? 0),
            },
            EixoFranquia::CREDITO => (int) ($caps['credito_inclusas_mes'] ?? 0),
            // Cota especial por mês (16/12/2026): só com a cota diária.
            EixoFranquia::ESPECIAIS => \App\Support\Planos\EscadaPlanos::diaria($caps)
                ? (int) ($caps['especiais_inclusas_mes'] ?? config('planos.cota_diaria.especiais_mes.'.$plano->codigo, 0))
                : 0,
        ];
        $investigativo = ($caps['categoria'] ?? null) === \App\Models\SubscriptionPlan::CATEGORIA_INVESTIGATIVO;
        $inclusas = (array) ($caps['fontes_inclusas'] ?? []);
        $total = 0.0;

        foreach ($celulas as [$chave, $n]) {
            if (in_array($chave, $inclusas, true)) {
                continue;
            }
            $eixo = EixoFranquia::de($chave, (bool) ($caps['escada_ordinarias'] ?? false), $investigativo, \App\Support\Planos\EscadaPlanos::cartorioNaCota($caps), \App\Support\Planos\EscadaPlanos::diaria($caps));
            $unidades = EixoFranquia::unidades($chave, (bool) ($caps['escada_ordinarias'] ?? false), $investigativo);
            for ($i = 0; $i < $n; $i++) {
                if ($eixo !== null && ($restante[$eixo] ?? 0) >= $unidades) {
                    $restante[$eixo] -= $unidades;

                    continue;
                }
                $total += $this->precoNoPlano($chave, $plano);
            }
        }

        return $total;
    }

    /** Mesma regra do `precoDe()` para um plano de desconto percentual, sem precisar de assinante. */
    public function precoNoPlano(string $chave, SubscriptionPlan $plano): float
    {
        $margem = (array) (((array) $plano->capabilities)['margem_avulsa'] ?? []);
        $desconto = ($margem['tipo'] ?? null) === 'desconto' ? (float) $margem['valor'] : 0.0;
        $valor = round($this->catalogo->precoGratuitoDe($chave) * (1 - $desconto / 100), 2);

        $custoPiso = (float) (config("advocacia.custo_maximo.{$chave}") ?? CustoFonte::de($chave) ?? 0.0);
        if ($custoPiso > 0.0) {
            $valor = max($valor, round($custoPiso * (1 + (float) config('advocacia.margem_minima_pct', 20) / 100), 2));
        }
        if (\App\Support\Consultas\AcordoComercial::pisoSensivelNoPlano($chave, $plano->codigo)) {
            $valor = max(1.0, $valor);
        }

        return $valor;
    }

    /** @return \Illuminate\Support\Collection<int, SubscriptionPlan> */
    private function planosPagos(): \Illuminate\Support\Collection
    {
        return SubscriptionPlan::allActive()
            ->filter(fn (SubscriptionPlan $p) => $p->preco_mensal_centavos > 0)
            ->sortBy('preco_mensal_centavos')
            ->values();
    }
}
