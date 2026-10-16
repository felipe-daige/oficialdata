<?php

namespace App\Actions\MercadoPago;

use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\MercadoPago\MercadoPagoClient;
use App\Services\Subscription\ConcederSaldoService;
use App\Support\Consultas\AcordoComercial;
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
 * A oferta pode usar um tier existente ou `personalizado` com perfil em `config/ofertas.php`.
 * No segundo caso, mantém cotas próprias, cobrança ao custo e exceções já negociadas.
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
                // Cancelada pela tela dentro do período pago: quem encerra é o agendamento.
                if (! $sub->cancelamentoAgendado()) {
                    $sub->update(['status' => AccountSubscription::STATUS_CANCELADA]);
                }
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

        $condicoes = null;
        $mensalidade = null;
        if (isset($oferta['oferta'])) {
            $perfil = config('ofertas.'.$oferta['oferta']);
            $mensalidade = is_array($perfil) ? (int) round($perfil['mensalidade'] * 100) : null;
            $recorrencia = $dados['auto_recurring'] ?? [];
            if ($plano->codigo !== SubscriptionPlan::CODIGO_PERSONALIZADO || $mensalidade === null
                || (int) round(($recorrencia['transaction_amount'] ?? 0) * 100) !== $mensalidade
                || ($recorrencia['currency_id'] ?? null) !== 'BRL'
                || ($recorrencia['frequency_type'] ?? null) !== 'months'
                || (int) ($recorrencia['frequency'] ?? 0) !== 1) {
                Log::warning('Oferta exclusiva não vinculada: condições de cobrança divergentes', ['user_id' => $dona->id]);

                return null;
            }
            $condicoes = AcordoComercial::condicoesDaOferta($oferta['oferta']);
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

        $acordo = null;
        if ($condicoes !== null) {
            $anterior = $atual?->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO
                ? ($atual->acordo_personalizado ?? []) : [];
            $acordo = array_replace($anterior, $condicoes, [
                'beneficios' => array_replace($anterior['beneficios'] ?? [], $condicoes['beneficios']),
                'fontes' => array_replace($anterior['fontes'] ?? [], $condicoes['fontes']),
                'mensalidade_centavos' => $mensalidade,
                'duracao_meses' => null,
                'termina_em' => null,
                'cobranca' => 'mercadopago',
            ]);
        }

        return AccountSubscription::updateOrCreate(['user_id' => $dona->id], [
            'subscription_plan_id' => $plano->id,
            'status' => AccountSubscription::STATUS_PENDENTE,
            'ciclo' => 'mensal',
            'iniciada_em' => null,
            'renova_em' => null,
            'mp_preapproval_id' => $preapprovalId,
            'acordo_personalizado' => $acordo,
            'saldo_mensal_contratado' => (float) $plano->creditos_inclusos,
            'proration_pendente' => null,
        ]);
    }
}
