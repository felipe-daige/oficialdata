<?php

namespace App\Services\Pagamentos;

use App\Actions\Recarga\CancelarRecarga;
use App\Models\AccountSubscription;
use App\Models\CartaoSalvo;
use App\Models\RecargaAutomatica;
use App\Models\User;
use App\Services\Asaas\AsaasClient;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * A carteira do cartão salvo único (2026-10-21): UM cartão ativo por usuário, reaproveitado por
 * recarga automática, depósito e assinatura. Contrato: docs/provedores/asaas/cartao-salvo.md.
 *
 * O cartão só nasce de um pagamento no cartão na página do Asaas (o número nunca passa por nós):
 * os processadores do Asaas chamam {@see registrarDaCobranca()} DENTRO da transação deles e
 * {@see depoisDoCommit()} depois — a troca do cartão na assinatura é chamada externa e não pode
 * segurar a transação nem desfazê-la se falhar.
 */
class CarteiraCartoes
{
    /** @var list<array{sub: int, cartao: int}> assinaturas a levar para o cartão novo depois do commit */
    private array $assinaturasATrocar = [];

    public function __construct(private ?AsaasClient $client = null)
    {
        $this->client ??= AsaasClient::recebimento();
    }

    public function ativo(User|int $user): ?CartaoSalvo
    {
        return CartaoSalvo::ativo()->where('user_id', $user instanceof User ? $user->id : $user)->first();
    }

    /**
     * Registra o cartão de uma cobrança do Asaas paga no cartão (`creditCard.creditCardToken`). O mesmo
     * token do ativo devolve o ativo; outro inativa o anterior ("trocado") e leva a recarga junto — a
     * assinatura que estava no anterior vai depois do commit.
     *
     * @param  array<string, mixed>  $cobranca
     */
    public function registrarDaCobranca(int $userId, array $cobranca, string $origem): ?CartaoSalvo
    {
        $token = (string) data_get($cobranca, 'creditCard.creditCardToken', '');
        $customer = (string) ($cobranca['customer'] ?? '');

        if (($cobranca['billingType'] ?? null) !== 'CREDIT_CARD' || $token === '' || $customer === '') {
            return null;
        }

        $atual = CartaoSalvo::ativo()->where('user_id', $userId)->lockForUpdate()->first();
        if ($atual !== null && $atual->asaas_card_token === $token) {
            return $atual;
        }

        $this->inativarTrocado($atual);

        $bandeira = (string) data_get($cobranca, 'creditCard.creditCardBrand', '');
        $numero = (string) data_get($cobranca, 'creditCard.creditCardNumber', '');
        $novo = CartaoSalvo::create([
            'user_id' => $userId,
            'gateway' => 'asaas',
            'asaas_customer_id' => $customer,
            'asaas_card_token' => $token,
            'bandeira' => $bandeira !== '' ? ucfirst(strtolower($bandeira)) : null,
            'final' => $numero !== '' ? substr($numero, -4) : null,
            'status' => CartaoSalvo::STATUS_ATIVO,
            'origem' => $origem,
            'ativado_em' => now(),
        ]);

        $this->levarUsos($userId, $atual, $novo);

        return $novo;
    }

    /**
     * "Selecionar cartão": volta a usar um cartão já salvo e depois TROCADO, sem pagar de novo — o
     * token dele continua válido no Asaas. Removido não volta (o cliente pediu para esquecê-lo).
     * Recarga e assinatura passam para ele; chamar {@see depoisDoCommit()} depois.
     *
     * @throws RuntimeException cartão removido
     */
    public function selecionar(User $user, CartaoSalvo $cartao): CartaoSalvo
    {
        if ($cartao->estaAtivo()) {
            return $cartao;
        }
        if ($cartao->motivo_inativacao === CartaoSalvo::MOTIVO_REMOVIDO) {
            throw new RuntimeException('Este cartão foi removido. Adicione-o de novo para usar.');
        }

        return DB::transaction(function () use ($user, $cartao) {
            $atual = CartaoSalvo::ativo()->where('user_id', $user->id)->lockForUpdate()->first();
            $this->inativarTrocado($atual);

            $cartao->update([
                'status' => CartaoSalvo::STATUS_ATIVO,
                'motivo_inativacao' => null,
                'inativado_em' => null,
                'ativado_em' => now(),
            ]);

            $this->levarUsos($user->id, $atual, $cartao);

            return $cartao->fresh();
        });
    }

    private function inativarTrocado(?CartaoSalvo $atual): void
    {
        $atual?->update([
            'status' => CartaoSalvo::STATUS_INATIVO,
            'motivo_inativacao' => CartaoSalvo::MOTIVO_TROCADO,
            'inativado_em' => now(),
        ]);
    }

    /**
     * Recarga ligada no Asaas passa a cobrar o cartão novo (a linha espelha o token, que é o que o job
     * lê); legada do Mercado Pago e desligada ficam como estão. Assinatura que estava no anterior vai
     * para a fila de {@see depoisDoCommit()}.
     */
    private function levarUsos(int $userId, ?CartaoSalvo $atual, CartaoSalvo $novo): void
    {
        RecargaAutomatica::where('user_id', $userId)
            ->where('gateway', RecargaAutomatica::GATEWAY_ASAAS)
            ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
            ->update($this->espelho($novo));

        if ($atual !== null) {
            AccountSubscription::where('user_id', $userId)
                ->where('cartao_salvo_id', $atual->id)
                ->whereNotNull('asaas_subscription_id')
                ->pluck('id')
                ->each(fn ($id) => $this->assinaturasATrocar[] = ['sub' => (int) $id, 'cartao' => $novo->id]);
        }
    }

    /**
     * Leva ao cartão novo as assinaturas que estavam no anterior (`PUT /creditCard`, sem cobrar). Falha
     * fica no log e a assinatura segue no cartão antigo — o cartão novo continua o ativo.
     */
    public function depoisDoCommit(): void
    {
        $fila = $this->assinaturasATrocar;
        $this->assinaturasATrocar = [];

        foreach ($fila as ['sub' => $subId, 'cartao' => $cartaoId]) {
            $sub = AccountSubscription::find($subId);
            $cartao = CartaoSalvo::find($cartaoId);
            if ($sub === null || $cartao === null || ! $sub->asaas_subscription_id || $sub->cartao_salvo_id === $cartao->id) {
                continue;
            }

            try {
                $this->client->cartaoNaAssinatura($sub->asaas_subscription_id, $cartao->asaas_card_token, self::ip());
                $sub->update(['cartao_salvo_id' => $cartao->id]);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Remove o cartão ativo: vira `inativo` ("removido"; o Asaas não apaga token, nós esquecemos), a
     * recarga que cobrava nele desliga e a assinatura que estava nele volta a fatura (boleto, Pix ou
     * cartão a cada mês). Falha ao trocar a forma no Asaas fica no log; a assinatura sai do cartão
     * aqui mesmo, para nada cobrar um cartão que o cliente removeu sem ele ver.
     *
     * @throws RuntimeException sem cartão ativo
     */
    public function remover(User $user): CartaoSalvo
    {
        $cartao = $this->ativo($user);
        if ($cartao === null) {
            throw new RuntimeException('Nenhum cartão salvo para remover.');
        }

        $assinaturas = DB::transaction(function () use ($user, $cartao) {
            $cartao->update([
                'status' => CartaoSalvo::STATUS_INATIVO,
                'motivo_inativacao' => CartaoSalvo::MOTIVO_REMOVIDO,
                'inativado_em' => now(),
            ]);

            $recarga = RecargaAutomatica::where('user_id', $user->id)
                ->where('cartao_salvo_id', $cartao->id)
                ->whereIn('status', [RecargaAutomatica::STATUS_ATIVA, RecargaAutomatica::STATUS_INADIMPLENTE])
                ->first();
            if ($recarga !== null) {
                app(CancelarRecarga::class)->execute($user);
            }

            $subs = AccountSubscription::where('user_id', $user->id)->where('cartao_salvo_id', $cartao->id)->get();
            AccountSubscription::whereKey($subs->pluck('id'))->update(['cartao_salvo_id' => null]);

            return $subs;
        });

        foreach ($assinaturas as $sub) {
            if (! $sub->asaas_subscription_id) {
                continue;
            }
            try {
                $this->client->atualizarAssinatura($sub->asaas_subscription_id, ['billingType' => 'UNDEFINED']);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $cartao->fresh();
    }

    /** @return array<string, mixed> colunas da recarga que espelham o cartão */
    public function espelho(CartaoSalvo $cartao): array
    {
        return [
            'cartao_salvo_id' => $cartao->id,
            'asaas_customer_id' => $cartao->asaas_customer_id,
            'asaas_card_token' => $cartao->asaas_card_token,
            'cartao_bandeira' => $cartao->bandeira,
            'cartao_final' => $cartao->final,
            'cartao_validade' => null,
        ];
    }

    /** IP do cliente para o Asaas (`remoteIp`); fora de requisição dele (webhook, fila), o da requisição corrente. */
    public static function ip(): string
    {
        return (string) (request()?->ip() ?: '127.0.0.1');
    }
}
