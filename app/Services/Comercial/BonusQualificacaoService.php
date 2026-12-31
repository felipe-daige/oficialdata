<?php

namespace App\Services\Comercial;

use App\Models\TrialQualificacao;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\SaldoService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Solicitação e aprovação manual do trial do Comercial (docs/produtos/bonus-qualificacao.md).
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
            throw new BonusQualificacaoRecusado('Confirme seu e-mail para solicitar o trial.', 422);
        }

        // Decisão do Felipe (2026-11-20): trial exige celular confirmado mesmo com a trava global
        // desligada. docs/plataforma/verificacao-celular.md
        if ($dono->telefone_verificado_em === null) {
            throw new BonusQualificacaoRecusado('Confirme seu celular para solicitar o trial.', 422);
        }

        $contaId = $this->contas->ensureForOwner($dono)->account_id;
        $valor = 0.0;

        try {
            return DB::transaction(function () use ($dono, $respostas, $contaId, $valor) {
                $fresh = User::lockForUpdate()->findOrFail($dono->id);

                if (TrialQualificacao::where('account_id', $contaId)->exists()) {
                    throw new BonusQualificacaoRecusado('Você já respondeu o formulário.', 409);
                }
                if ($fresh->trial_used) {
                    throw new BonusQualificacaoRecusado('Esta conta já utilizou o trial.', 403);
                }

                $q = TrialQualificacao::create([
                    'account_id' => $contaId,
                    'user_id' => $dono->id,
                    'respostas' => $respostas,
                    'status' => TrialQualificacao::RESPONDIDO,
                    'valor_formulario' => $valor,
                ]);

                \App\Jobs\AvisarPedidoTrialAdminJob::dispatch($q->id)->afterCommit();

                return $q;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BonusQualificacaoRecusado('Você já respondeu o formulário.', 409);
        }
    }

    /** `$reuniaoEm` é o horário confirmado da conversa; obrigatório ao marcar reunião, ignorado nos demais. */
    public function triar(TrialQualificacao $q, User $admin, string $status, ?string $observacao = null, ?\DateTimeInterface $reuniaoEm = null): TrialQualificacao
    {
        if (! $admin->is_admin) {
            throw new BonusQualificacaoRecusado('Somente o administrador pode analisar o pedido.', 403);
        }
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

    /**
     * Aprovação explícita, sem saldo. `$tipo` escolhe o trial: o do Comercial (`trial.validade_dias`, padrão) ou
     * o de integrador (plano Integrador por 15 dias) — ver {@see \App\Support\TrialOferta::manuais()}.
     */
    public function concluir(TrialQualificacao $q, User $admin, float $valor = 0, ?string $observacao = null, string $tipo = \App\Support\TrialOferta::MANUAL_COMERCIAL): float
    {
        if (! array_key_exists($tipo, \App\Support\TrialOferta::concessiveis())) {
            throw new BonusQualificacaoRecusado(\App\Support\TrialOferta::ehManual($tipo)
                ? 'Este trial saiu da concessão.'
                : 'Tipo de trial desconhecido.', 422);
        }
        if (! $admin->is_admin) {
            throw new BonusQualificacaoRecusado('Somente o administrador pode aprovar o trial.', 403);
        }
        if ($valor != 0.0) {
            throw new BonusQualificacaoRecusado('Bônus de saldo desativado. A aprovação libera apenas o trial.', 422);
        }

        return DB::transaction(function () use ($q, $admin, $observacao, $tipo) {
            $dono = User::lockForUpdate()->findOrFail($q->user_id);
            $linha = TrialQualificacao::lockForUpdate()->findOrFail($q->id);
            if (! in_array($linha->status, [TrialQualificacao::RESPONDIDO, ...TrialQualificacao::EM_ATENDIMENTO], true) || $linha->valor_atendimento !== null || $dono->trial_used) {
                throw new BonusQualificacaoRecusado('Este pedido não está disponível para aprovação.', 422);
            }
            $inicio = now();
            $fim = $inicio->copy()->addDays(\App\Support\TrialOferta::diasDe($tipo));
            $dono->forceFill([
                'trial_used' => true, 'trial_started_at' => $inicio, 'trial_expires_at' => $fim,
                'trial_source' => $tipo,
            ])->save();
            $linha->forceFill([
                'status' => TrialQualificacao::CONCLUIDO, 'valor_atendimento' => 0,
                'concluido_por' => $admin->id, 'concluido_em' => $inicio,
                'observacao_admin' => $observacao ?? $linha->observacao_admin,
            ])->save();
            \App\Models\AdminActionLog::create([
                'admin_user_id' => $admin->id, 'target_user_id' => $dono->id,
                'acao' => 'trial_aprovar', 'motivo' => $observacao ?: 'Aprovação manual do pedido de trial ('.\App\Support\TrialOferta::planoNomeDe($tipo).').',
                'detalhe' => ['qualificacao_id' => $linha->id, 'plano' => (string) \App\Support\TrialOferta::planoCodigoDe($tipo), 'tipo' => $tipo, 'saldo_concedido' => 0, 'termina_em' => $fim->toIso8601String()],
                'created_at' => $inicio,
            ]);

            return 0.0;
        });
    }

    /**
     * Outros cadastros com o mesmo telefone, CPF ou documento de quem pediu o trial, com
     * `trial_used` para a tela marcar "(teve trial)". Só informa, nunca bloqueia. Usado pela tela
     * antiga de pedidos e pela gaveta de Hoje do admin novo.
     *
     * @return Collection<int, User>
     */
    public function duplicados(?User $u): Collection
    {
        $chaves = $u === null ? [] : array_filter([
            'telefone' => $u->telefone,
            'cpf' => $u->cpf,
            'cnpj' => $u->cnpj,
        ], fn ($v) => filled($v));

        if ($chaves === []) {
            return collect();
        }

        return User::where('id', '!=', $u->id)
            ->where(function ($q) use ($chaves) {
                foreach ($chaves as $coluna => $valor) {
                    $q->orWhere($coluna, $valor);
                }
            })
            ->limit(10)
            ->get(['id', 'name', 'sobrenome', 'email', 'trial_used']);
    }
}
