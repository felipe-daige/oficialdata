<?php

namespace App\Services\Ficha;

use App\Actions\Asaas\CancelarAssinaturaAsaas;
use App\Actions\Asaas\CriarAssinaturaAsaas;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\SaldoService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Assinatura da Ficha do Imóvel (Felipe, 02/12/2026): mensalidade no Asaas que vira crédito em reais.
 *
 * O crédito é o "de campanha" do `SaldoService`, que só paga a parte nossa: 🔴 cartório é dinheiro de
 * terceiro e sai do Pix ou do saldo depositado, nunca do bônus. O desconto do plano mora em
 * `margem_avulsa` e os preços dos relatórios já o aplicam. Cobrança, renovação mensal e
 * cancelamento são os da OficialData (`CriarAssinaturaAsaas`, `ProcessarCobrancaAsaas`,
 * `assinatura:conceder-saldo`); aqui mora só o que é da Ficha.
 */
class AssinaturaFicha
{
    /** Na ordem da vitrine. Os valores vivem em `config('planos.ficha')`. */
    public const PLANOS = ['ficha_entrada', 'ficha_corretor', 'ficha_imobiliaria', 'ficha_rede'];

    public function __construct(private SaldoService $saldo) {}

    /** @return Collection<int, SubscriptionPlan> */
    public function planos(): Collection
    {
        return SubscriptionPlan::where('is_active', true)->whereIn('codigo', self::PLANOS)->orderBy('ordem')->get();
    }

    public static function ehPlanoFicha(?SubscriptionPlan $plan): bool
    {
        return $plan !== null && $plan->categoria() === SubscriptionPlan::CATEGORIA_FICHA;
    }

    /** A assinatura da Ficha da conta, em qualquer status, ou null. */
    public function assinatura(User $user): ?AccountSubscription
    {
        $sub = AccountSubscription::with('plan')->where('user_id', $user->accountOwner()->id)->first();

        return self::ehPlanoFicha($sub?->plan) ? $sub : null;
    }

    /** Já assinou: o saldo da conta aparece em "Meu plano" e a sobra de um pedido não pede devolução. */
    public function assinante(User $user): bool
    {
        return $this->assinatura($user) !== null;
    }

    /** @return string a fatura da 1ª mensalidade no Asaas. O plano só muda quando ela é paga. */
    public function assinar(User $user, string $codigo): string
    {
        $this->exigirDono($user);
        if (! in_array($codigo, self::PLANOS, true)) {
            throw new RuntimeException('Este plano não existe.');
        }
        $atual = $this->assinatura($user);
        if ($atual?->vigente() && ! $atual->cancelamentoAgendado() && $atual->plan?->codigo === $codigo) {
            throw new RuntimeException('Você já assina este plano.');
        }

        return app(CriarAssinaturaAsaas::class)->execute($user, $codigo, 'mensal', $user->cnpj ?: $user->cpf)['invoice_url'];
    }

    /** Para de cobrar; o plano e o crédito seguem até o fim do mês já pago. */
    public function cancelar(User $user): AccountSubscription
    {
        $this->exigirDono($user);
        $sub = $this->assinatura($user);
        if ($sub === null || $sub->cancelamentoAgendado()) {
            throw new RuntimeException('Não há assinatura para cancelar.');
        }

        return app(CancelarAssinaturaAsaas::class)->execute($user->accountOwner());
    }

    /** Colega de equipe usa o plano, mas quem assina, troca e cancela é o dono da conta. */
    public function dono(User $user): bool
    {
        return $user->accountOwner()->id === $user->id;
    }

    private function exigirDono(User $user): void
    {
        if (! $this->dono($user)) {
            throw new RuntimeException('Só o dono da conta assina, troca ou cancela o plano.');
        }
    }

    /**
     * Crédito do mês, chamado pelo `ConcederSaldoService` dentro da transação dele. Antes, vence a
     * sobra acima de um ciclo (rollover do plano); o balde vale até o fim do ciclo seguinte, então
     * quem para de pagar ainda usa o que tem por uns 60 dias.
     */
    public function concederCredito(AccountSubscription $sub, User $user, float $mensal): void
    {
        $plan = $sub->plan;
        $teto = round((float) $plan->rollover_cap_multiplicador * $mensal, 2);
        $this->saldo->aparaCreditoCampanha($user, $teto, "Crédito do plano {$plan->nome} que sobrou de mais de um mês.", $sub);

        if ($mensal > 0) {
            $validade = (int) ceil(now()->diffInDays(now()->addMonthsNoOverflow(2)));
            $this->saldo->concederCreditoCampanha($user, $mensal, "Crédito do plano {$plan->nome}", $sub, $validade);
        }
    }

    /** @return array{plano: ?SubscriptionPlan, ativa: bool, cancelando: bool, renova_em: ?Carbon, credito: float, credito_vence: ?Carbon, saldo: float} */
    public function resumo(User $user): array
    {
        $owner = $user->accountOwner()->fresh();
        $sub = $this->assinatura($owner);
        $credito = round((float) $owner->credito_campanha_restante, 2);

        return [
            'plano' => $sub?->plan,
            'ativa' => (bool) $sub?->vigente(),
            'cancelando' => (bool) $sub?->cancelamentoAgendado(),
            'renova_em' => $sub?->vigente() ? ($sub->cancela_em ?? $sub->renova_em) : null,
            'credito' => $credito,
            'credito_vence' => $credito > 0 ? $owner->credito_campanha_expira_em : null,
            'saldo' => round(max(0.0, (float) $owner->credits - $credito), 2),
        ];
    }
}
