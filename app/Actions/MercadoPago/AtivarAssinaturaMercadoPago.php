<?php

namespace App\Actions\MercadoPago;

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\Subscription\ConcederSaldoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Processa uma notificação de preapproval (ciclo de vida da assinatura).
 *
 * Fonte de verdade: consulta /preapproval/{id} no MP. Idempotente:
 * - authorized + ainda não ativa → ativa e concede o 1º mês (purchase). Reentrega: no-op.
 * - cancelled/finished → cancelada (saldo preservado).
 * - paused → inadimplente.
 *
 * Oferta exclusiva (2026-10-08): preço negociado é um preapproval_plan próprio no MP, cujo link
 * (init_point) vai direto ao cliente. A assinatura nasce no MP, então chega aqui com id que não
 * conhecemos — `services.mercadopago.ofertas_exclusivas` diz de qual conta e de qual plano ela é.
 * O plano é um da escada (ex.: `corporativo`), nunca uma linha nova: ~95 regras de preço são
 * chaveadas pelo código do plano, e um código novo cairia na tabela cheia. Só o valor cobrado muda.
 */
class AtivarAssinaturaMercadoPago
{
    public function __construct(
        private MercadoPagoClient $client = new MercadoPagoClient,
        private ConcederSaldoService $conceder = new ConcederSaldoService,
    ) {}

    public function execute(string $preapprovalId): ?AccountSubscription
    {
        $dados = $this->client->buscarPreapproval($preapprovalId);
        $status = $dados['status'] ?? null;

        return DB::transaction(function () use ($preapprovalId, $status, $dados) {
            $sub = AccountSubscription::lockForUpdate()
                ->where('mp_preapproval_id', $preapprovalId)->first()
                ?? ($status === 'authorized' ? $this->vincularOfertaExclusiva($preapprovalId, $dados) : null);

            if ($sub === null) {
                return null;
            }

            if ($status === 'authorized') {
                // Ativa + concede o 1º mês SÓ se ainda não estava ativa (idempotência).
                if ($sub->status !== AccountSubscription::STATUS_ATIVA) {
                    $sub->update([
                        'status' => AccountSubscription::STATUS_ATIVA,
                        'iniciada_em' => $sub->iniciada_em ?? now(),
                    ]);
                    $this->conceder->conceder($sub, primeiraComoCompra: true);
                }
            } elseif (in_array($status, ['cancelled', 'finished'], true)) {
                $sub->update(['status' => AccountSubscription::STATUS_CANCELADA]);
            } elseif ($status === 'paused') {
                $sub->update(['status' => AccountSubscription::STATUS_INADIMPLENTE]);
            }

            return $sub->fresh();
        });
    }

    /**
     * Assina a conta da oferta no plano dela, com o preapproval que o cliente criou pelo link.
     * Volta pendente para o ramo `authorized` ativar e conceder como em qualquer assinatura.
     *
     * @param  array<string, mixed>  $dados
     */
    private function vincularOfertaExclusiva(string $preapprovalId, array $dados): ?AccountSubscription
    {
        $oferta = config('services.mercadopago.ofertas_exclusivas.'.($dados['preapproval_plan_id'] ?? ''));
        $dona = is_array($oferta) ? User::find($oferta['user_id'] ?? null)?->accountOwner() : null;
        $plano = is_array($oferta) ? SubscriptionPlan::where('codigo', $oferta['plano'] ?? '')->first() : null;

        if ($dona === null || $plano === null) {
            return null;
        }

        $atual = AccountSubscription::lockForUpdate()->where('user_id', $dona->id)->first();

        // Outra cobrança recorrente viva na conta: trocar em silêncio deixaria duas cobranças no
        // cartão do cliente. Fica para o admin resolver.
        if ($atual?->mp_preapproval_id && $atual->status !== AccountSubscription::STATUS_CANCELADA) {
            Log::warning('Oferta exclusiva não vinculada: conta já tem cobrança recorrente', [
                'user_id' => $dona->id, 'preapproval_atual' => $atual->mp_preapproval_id, 'preapproval_novo' => $preapprovalId,
            ]);

            return null;
        }

        return AccountSubscription::updateOrCreate(['user_id' => $dona->id], [
            'subscription_plan_id' => $plano->id,
            'status' => AccountSubscription::STATUS_PENDENTE,
            'ciclo' => 'mensal',
            'iniciada_em' => null,
            'renova_em' => null,
            'mp_preapproval_id' => $preapprovalId,
            'acordo_personalizado' => null,
            'saldo_mensal_contratado' => (float) $plano->creditos_inclusos,
            'proration_pendente' => null,
        ]);
    }
}
