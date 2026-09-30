<?php

namespace App\Services\Comercial;

use App\Models\TrialQualificacao;
use App\Models\User;
use App\Notifications\BonusAtendimentoLiberadoNotification;
use App\Services\Accounts\AccountService;
use App\Services\SaldoService;
use App\Support\Dinheiro;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Escritor único do bônus de qualificação (docs/produtos/bonus-qualificacao.md).
 *
 * 🔴 A guarda contra repetição é de ESTADO, não de botão: `UNIQUE(account_id)` + lock do dono no
 * envio, lock da linha na conclusão. Um segundo clique depois do primeiro terminar não é
 * concorrência — só o estado persistido o recusa.
 */
class BonusQualificacaoService
{
    public function __construct(
        private SaldoService $saldo,
        private AccountService $contas,
    ) {}

    /** Conta nunca teve trial nem bônus. Recebe SEMPRE o dono. */
    public function elegivel(User $dono): bool
    {
        return ! $dono->trial_used && $this->daConta($dono) === null;
    }

    public function daConta(User $dono): ?TrialQualificacao
    {
        $contaId = $dono->ownedAccount?->id;

        return $contaId === null ? null : TrialQualificacao::where('account_id', $contaId)->first();
    }

    public function enviar(User $dono, array $respostas): TrialQualificacao
    {
        if (! $dono->hasVerifiedEmail()) {
            throw new BonusQualificacaoRecusado('Confirme seu e-mail para liberar o bônus.', 422);
        }

        $contaId = $this->contas->ensureForOwner($dono)->account_id;
        $valor = (float) config('bonus_qualificacao.valor_formulario');

        try {
            return DB::transaction(function () use ($dono, $respostas, $contaId, $valor) {
                $fresh = User::lockForUpdate()->findOrFail($dono->id);

                if (TrialQualificacao::where('account_id', $contaId)->exists()) {
                    throw new BonusQualificacaoRecusado('Você já respondeu o formulário.', 409);
                }
                if ($fresh->trial_used) {
                    throw new BonusQualificacaoRecusado('Esta conta já recebeu o saldo de boas-vindas.', 403);
                }

                $q = TrialQualificacao::create([
                    'account_id' => $contaId,
                    'user_id' => $dono->id,
                    'respostas' => $respostas,
                    'status' => TrialQualificacao::RESPONDIDO,
                    'valor_formulario' => $valor,
                ]);

                $this->saldo->concederBonusQualificacao($dono, $valor, 'Bônus do formulário', $q);

                return $q;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BonusQualificacaoRecusado('Você já respondeu o formulário.', 409);
        }
    }

    /** `$reuniaoEm` é o horário confirmado da conversa; obrigatório ao marcar reunião, ignorado nos demais. */
    public function triar(TrialQualificacao $q, User $admin, string $status, ?string $observacao = null, ?\DateTimeInterface $reuniaoEm = null): TrialQualificacao
    {
        if ($status === TrialQualificacao::REUNIAO && $reuniaoEm === null) {
            throw new BonusQualificacaoRecusado('Informe o dia e a hora da reunião.', 422);
        }

        return DB::transaction(function () use ($q, $admin, $status, $observacao, $reuniaoEm) {
            $linha = TrialQualificacao::lockForUpdate()->findOrFail($q->id);

            $destinos = [TrialQualificacao::REUNIAO, TrialQualificacao::WHATSAPP, TrialQualificacao::NEGADO];
            $valida = in_array($status, $destinos, true) && (
                $linha->status === TrialQualificacao::RESPONDIDO
                || (in_array($linha->status, TrialQualificacao::EM_ATENDIMENTO, true)
                    && in_array($status, TrialQualificacao::EM_ATENDIMENTO, true))
            );
            if (! $valida) {
                throw new BonusQualificacaoRecusado("Não dá para passar de {$linha->status} para {$status}.", 422);
            }

            $linha->forceFill([
                'status' => $status,
                'triado_por' => $admin->id,
                'triado_em' => now(),
                'reuniao_em' => $status === TrialQualificacao::REUNIAO ? $reuniaoEm : null,
                'observacao_admin' => $observacao ?? $linha->observacao_admin,
            ])->save();

            return $linha;
        });
    }

    public function concluir(TrialQualificacao $q, User $admin, float $valor, ?string $observacao = null): float
    {
        $valor = round($valor, 2);
        $teto = (float) config('bonus_qualificacao.teto_atendimento');
        if ($valor < 0 || $valor > $teto) {
            throw new BonusQualificacaoRecusado('O valor precisa ficar entre R$ 0 e '.Dinheiro::brl($teto).'.', 422);
        }

        [$liberado, $dono] = DB::transaction(function () use ($q, $admin, $valor, $observacao) {
            $linha = TrialQualificacao::lockForUpdate()->findOrFail($q->id);

            if (! in_array($linha->status, TrialQualificacao::EM_ATENDIMENTO, true) || $linha->valor_atendimento !== null) {
                throw new BonusQualificacaoRecusado('Este atendimento não está aberto para conclusão.', 422);
            }

            $linha->forceFill([
                'status' => TrialQualificacao::CONCLUIDO,
                'valor_atendimento' => $valor,
                'concluido_por' => $admin->id,
                'concluido_em' => now(),
                'observacao_admin' => $observacao ?? $linha->observacao_admin,
            ])->save();

            $dono = $linha->user;
            $liberado = $this->saldo->concederBonusQualificacao($dono, $valor, 'Bônus do atendimento', $linha);

            return [$liberado, $dono];
        });

        // Depois do commit: e-mail não pode sair de transação que ainda pode voltar atrás.
        if ($liberado > 0) {
            try {
                $dono->notify(new BonusAtendimentoLiberadoNotification($liberado, $dono->fresh()->bonus_expira_em));
            } catch (\Throwable $e) {
                Log::warning('Falha ao enfileirar aviso de bônus do atendimento', ['user_id' => $dono->id, 'message' => $e->getMessage()]);
            }
        }

        return $liberado;
    }
}
