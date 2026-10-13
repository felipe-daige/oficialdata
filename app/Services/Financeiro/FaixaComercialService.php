<?php

namespace App\Services\Financeiro;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Services\Monitoramento\PrecoMonitoramento;

/**
 * A "faixa" da página /app/faixa-comercial.
 *
 * **Sobrou UMA faixa** (2026-08-18): `capabilities.desconto_pct` do tier assinado, que incide
 * sobre o preço por uso (consultas avulsas por fonte fora do preço fixo). Verificação de processo
 * e vigilância de parte NÃO descontam mais — migraram para preço fixo por plano (2026-08-22 e
 * 2026-08-18, respectivamente). A segunda faixa — de VOLUME do monitoramento processual, em que o
 * unitário caía de
 * R$ 15 para R$ 12 conforme a carteira crescia — morreu junto com a mensalidade: o preço passou a
 * ser por verificação, igual para carteira de 1 e de 1.000 (hoje uma escada fixa por plano, não
 * mais um valor único).
 *
 * `doMonitoramento()` continua existindo porque a tela ainda mostra o consumo do produto, mas o
 * que ela devolve agora é o preço único e a projeção do ritmo atual, não uma escada.
 *
 * Nenhuma regra nova nasce aqui: `EntitlementService` e `PrecoMonitoramento` continuam donos do
 * cálculo, e esta classe só monta a leitura da tela. Duplicar o desconto aqui produziria uma
 * página que promete um preço e uma fatura que cobra outro.
 */
class FaixaComercialService
{
    public function __construct(
        private EntitlementService $entitlements = new EntitlementService,
        private PrecoMonitoramento $precos = new PrecoMonitoramento,
    ) {}

    /**
     * Faixa do plano + o que ela poupou no período, e o ganho do próximo tier com desconto.
     *
     * ⚠️ A economia é ESTIMADA sobre o consumo elegível: o valor gravado no ledger já está com o
     * desconto aplicado, então o preço cheio é reconstruído dividindo pelo fator. Fonte de
     * repasse (matrícula, inteiro teor) nunca recebe desconto e entra no lote junto — por isso a
     * tela diz "estimativa", e não um número exato.
     *
     * @return array{plano: string, desconto_pct: float, elegivel: float, economia: float,
     *               proximo: ?array{plano: string, desconto_pct: float, economia_extra: float}}
     */
    public function doPlano(User $user, float $consumoElegivel): array
    {
        $plano = $this->entitlements->planFor($user);
        $pct = $this->entitlements->descontoPercentual($user);
        $fator = $this->entitlements->descontoFator($user);

        $consumoElegivel = round(max(0, $consumoElegivel), 2);
        $cheio = $fator > 0 ? round($consumoElegivel / $fator, 2) : $consumoElegivel;

        return [
            'plano' => (string) $plano->nome,
            'desconto_pct' => $pct,
            'elegivel' => $consumoElegivel,
            'economia' => round($cheio - $consumoElegivel, 2),
            'proximo' => $this->proximoTier($plano, $pct, $cheio),
        ];
    }

    /**
     * Próximo tier ATIVO com desconto maior. Devolve o que ele teria poupado a mais sobre o
     * mesmo consumo — incentivo de upgrade medido no gasto real do cliente, não em promessa.
     *
     * @return array{plano: string, desconto_pct: float, economia_extra: float}|null
     */
    private function proximoTier(SubscriptionPlan $atual, float $pctAtual, float $cheio): ?array
    {
        if ($cheio <= 0) {
            return null;
        }

        $candidato = SubscriptionPlan::allActive()
            ->sortBy('ordem')
            ->first(function (SubscriptionPlan $p) use ($atual, $pctAtual) {
                return (int) $p->ordem > (int) $atual->ordem
                    && (float) $p->capability('desconto_pct', 0) > $pctAtual;
            });

        if ($candidato === null) {
            return null;
        }

        $pctNovo = (float) $candidato->capability('desconto_pct', 0);
        $extra = round($cheio * ($pctNovo - $pctAtual) / 100, 2);

        return $extra > 0
            ? ['plano' => (string) $candidato->nome, 'desconto_pct' => $pctNovo, 'economia_extra' => $extra]
            : null;
    }

    /**
     * Consumo do monitoramento processual. `null` quando a carteira está vazia — falar de preço
     * para quem não monitora nada é ruído, não incentivo.
     *
     * `mensal_estimado` soma a frequência REAL de cada processo, então dois clientes com a mesma
     * quantidade veem números diferentes. É a leitura correta: quem decide quantas verificações
     * acontecem é a cadência, não a carteira.
     *
     * @return array{quantidade: int, unitario: float, mensal_estimado: float}|null
     */
    public function doMonitoramento(User $user): ?array
    {
        $quantidade = $this->precos->quantidadeMonitorada($user);

        if ($quantidade < 1) {
            return null;
        }

        return [
            'quantidade' => $quantidade,
            'unitario' => $this->precos->precoMonitoramentoDe($user),
            'unidade' => $this->precos->unidadeDe($user),
            'mensal_estimado' => $this->precos->mensalEstimadoDe($user),
        ];
    }
}
