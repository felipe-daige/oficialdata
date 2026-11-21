<?php

namespace App\Services\Api;

use App\Jobs\AvisarPedidoAcessoApiAdminJob;
use App\Models\Account;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Analista\RegistrarEventoUso;
use App\Support\AcessoApi;
use App\Support\Planos\EscadaPlanos;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pedido de liberação da API feito pelo CLIENTE (chat do assistente ou tela `/app/apis`, 2026-11-12).
 *
 * 🔴 Registra a INTENÇÃO e avisa a operação; não abre porta nenhuma. A liberação continua manual, em
 * `accounts.api_liberada_em`, por `AdminAcaoService::definirAcessoApi`. Até 12/11 a tela dizia "peça a
 * liberação" sem botão algum — o pedido não existia em canal nenhum.
 *
 * Um pedido por conta: o segundo clique (ou a segunda conversa) devolve a situação e não reenvia aviso.
 */
class PedidoAcessoApi
{
    public const LIBERADA = 'liberada';

    public const PENDENTE = 'pendente';

    public const PEDIDO_REGISTRADO = 'pedido_registrado';

    public const NAO_RESPONSAVEL = 'nao_responsavel';

    public const SEM_CONTA = 'sem_conta';

    /**
     * @return array{acesso: string, pedido_em: ?string, liberada_em: ?string, token_ativo: bool, plano_integrador: bool}
     */
    public function situacao(User $dono, ?User $ator): array
    {
        $conta = $dono->ownedAccount()->first();
        $planoIntegrador = (EscadaPlanos::caps($dono)['categoria'] ?? null) === SubscriptionPlan::CATEGORIA_INTEGRADOR;

        if (! $conta instanceof Account) {
            return ['acesso' => self::SEM_CONTA, 'pedido_em' => null, 'liberada_em' => null,
                'token_ativo' => false, 'plano_integrador' => $planoIntegrador];
        }

        $liberada = AcessoApi::liberado($conta);
        $acesso = match (true) {
            $ator !== null && $ator->id !== $dono->id => self::NAO_RESPONSAVEL,
            $liberada => self::LIBERADA,
            $conta->api_pedida_em !== null => self::PEDIDO_REGISTRADO,
            default => self::PENDENTE,
        };

        return [
            'acesso' => $acesso,
            'pedido_em' => $conta->api_pedida_em?->toIso8601String(),
            'liberada_em' => $conta->api_liberada_em?->toIso8601String(),
            'token_ativo' => $liberada && $conta->tokens()
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->exists(),
            'plano_integrador' => $planoIntegrador,
        ];
    }

    /**
     * @param  'chat'|'tela'  $origem
     * @return array{acesso: string, pedido_em: ?string, mensagem: string}
     */
    public function registrar(User $dono, ?User $ator, string $origem): array
    {
        $situacao = $this->situacao($dono, $ator);
        if ($situacao['acesso'] !== self::PENDENTE) {
            return ['acesso' => $situacao['acesso'], 'pedido_em' => $situacao['pedido_em'],
                'mensagem' => self::mensagem($situacao['acesso'])];
        }

        /** @var Account $conta */
        $conta = $dono->ownedAccount()->first();
        DB::transaction(function () use ($conta, $dono, $ator) {
            $conta->forceFill(['api_pedida_em' => now(), 'api_pedida_por' => ($ator ?? $dono)->id])->save();
            AvisarPedidoAcessoApiAdminJob::dispatch($conta->id)->afterCommit();
        });

        try {
            app(RegistrarEventoUso::class)->registrar($ator ?? $dono, 'api_pedido_acesso',
                ['origem' => $origem, 'account_id' => $conta->id]);
        } catch (Throwable $e) {
            Log::warning('Evento api_pedido_acesso não gravado', ['account_id' => $conta->id, 'erro' => $e->getMessage()]);
        }

        return ['acesso' => self::PEDIDO_REGISTRADO, 'pedido_em' => $conta->fresh()->api_pedida_em?->toIso8601String(),
            'mensagem' => self::mensagem(self::PEDIDO_REGISTRADO)];
    }

    /** A frase que o cliente lê para cada situação — a AÇÃO dele muda em cada uma. */
    public static function mensagem(string $acesso): string
    {
        return match ($acesso) {
            self::LIBERADA => 'Sua conta já está liberada para a API. O próximo passo é criar o token em /app/apis/tokens.',
            self::PEDIDO_REGISTRADO => 'Pedido registrado. A operação libera a conta manualmente e você recebe aviso; depois é só criar o token.',
            self::NAO_RESPONSAVEL => 'A liberação e o token da API ficam com o responsável pela conta. Peça a ele.',
            self::SEM_CONTA => 'Esta conta não tem um titular para responder pela API. Fale com o suporte.',
            default => 'A API é liberada conta a conta pela nossa operação. Posso registrar o pedido desta conta agora.',
        };
    }
}
