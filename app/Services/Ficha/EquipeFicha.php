<?php

namespace App\Services\Ficha;

use App\Models\Account;
use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\User;
use App\Notifications\Ficha\ConviteEquipeFichaNotification;
use App\Services\Accounts\AccountService;
use App\Support\Ficha\MarcaFicha;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A equipe do plano da Ficha: o dono convida pelo e-mail e o colega aceita pelo link do convite.
 *
 * Usa a mesma estrutura da OficialData (`accounts`, `account_members`, `account_invitations`, assentos
 * do plano em `AccountService`), com regras mais curtas: só o dono gerencia, todo colega é operador, e
 * só entra quem não tem conta própria (e-mail novo ou ex-colega da Ficha sem conta). O colega pede com
 * o crédito e o saldo do dono; quem pediu fica no pedido (`ficha_pedidos.autor_user_id`).
 */
class EquipeFicha
{
    public const DIAS_CONVITE = 7;

    public const RECUSA_DONO = 'Só o dono da conta convida e remove pessoas da equipe.';

    public const CONVITE_INVALIDO = 'Este convite venceu, foi cancelado ou já foi usado. Peça um novo a quem convidou.';

    public function __construct(private AccountService $contas, private CompradorFicha $compradores) {}

    /** A conta de quem está logado, criada na hora para o comprador que ainda não tem. */
    public function membro(User $user): AccountMember
    {
        return $this->contas->ensureForOwner($user);
    }

    /** @return array{dono: bool, conta: Account, assentos: int, usados: int, membros: Collection, convites: Collection} */
    public function resumo(User $user): array
    {
        $membro = $this->membro($user);
        $conta = $membro->account;

        return [
            'dono' => $membro->isOwner(),
            'conta' => $conta,
            'assentos' => $this->contas->seatsIncluded($conta),
            'usados' => $this->contas->seatsUsed($conta),
            'membros' => $conta->members()->with('user')->orderByRaw("papel = 'owner' desc")->orderBy('entrou_em')->get(),
            'convites' => $conta->activeInvitations()->orderBy('created_at')->get(),
        ];
    }

    public function convidar(User $dono, string $email, ?string $ip): void
    {
        $email = mb_strtolower(trim($email));
        $conta = $this->contaDoDono($dono);

        $existente = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($existente !== null && $conta->members()->where('user_id', $existente->id)->exists()) {
            throw new RuntimeException('Este e-mail já está na equipe.');
        }
        if ($existente !== null && ! $this->podeEntrar($existente)) {
            throw new RuntimeException('Este e-mail já tem uma conta própria. Convide outro e-mail.');
        }

        $token = Str::random(64);
        DB::transaction(function () use ($conta, $dono, $email, $token, $ip) {
            // Mesma ordem de lock do aceite: conta primeiro. Reenviar troca o convite sem gastar lugar.
            $travada = Account::lockForUpdate()->findOrFail($conta->id);
            $this->contas->revokePendingInvitationsForEmail($travada, $email);
            if ($this->contas->seatsUsed($travada) >= ($assentos = $this->contas->seatsIncluded($travada))) {
                throw new RuntimeException($assentos > 1
                    ? "Os {$assentos} usuários do seu plano estão em uso. Remova alguém ou troque de plano."
                    : 'Seu plano tem 1 usuário. Para pôr a equipe, troque de plano.');
            }

            $convite = AccountInvitation::create([
                'account_id' => $travada->id,
                'email' => $email,
                'papel' => AccountMember::PAPEL_OPERADOR,
                'permissoes' => AccountMember::permissoesPadrao(AccountMember::PAPEL_OPERADOR),
                'token_hash' => hash('sha256', $token),
                'convidado_por' => $dono->id,
                'expira_em' => now()->addDays(self::DIAS_CONVITE),
            ]);
            $this->contas->log($travada, $dono, 'convite_criado', $convite, ['email' => $email, 'papel' => AccountMember::PAPEL_OPERADOR, 'marca' => 'ficha'], $ip);
        });

        Notification::route('mail', $email)->notify(new ConviteEquipeFichaNotification($this->nomeDaConta($conta), MarcaFicha::url('/convite/'.$token)));
    }

    public function cancelarConvite(User $dono, int $id, ?string $ip): void
    {
        $conta = $this->contaDoDono($dono);
        $convite = $conta->activeInvitations()->findOrFail($id);
        $convite->update(['revogado_em' => now()]);
        $this->contas->log($conta, $dono, 'convite_revogado', $convite, ['email' => $convite->email, 'marca' => 'ficha'], $ip);
    }

    public function remover(User $dono, int $id, ?string $ip): void
    {
        $conta = $this->contaDoDono($dono);
        $membro = $conta->members()->with('user')->findOrFail($id);
        if ($membro->isOwner()) {
            throw new RuntimeException('O dono não sai da própria conta.');
        }

        $membro->delete();
        $this->contas->log($conta, $dono, 'membro_removido', $membro, ['email' => $membro->user?->email, 'marca' => 'ficha'], $ip);
    }

    public function convite(string $token): ?AccountInvitation
    {
        $convite = AccountInvitation::with('account.owner')->where('token_hash', hash('sha256', $token))->first();

        return $convite?->isPending() && $convite->account?->owner?->origem_cadastro === CompradorFicha::ORIGEM ? $convite : null;
    }

    /** Quem o convite vai entrar: null quando a conta ainda não existe e nasce no aceite. */
    public function convidado(AccountInvitation $convite): ?User
    {
        return User::whereRaw('lower(email) = ?', [mb_strtolower($convite->email)])->first();
    }

    /**
     * Aceita o convite e devolve quem entra. A posse do link prova o e-mail, como no link de entrar.
     * `$nome` e `$senha` só são usados (e exigidos pela tela) quando a conta nasce aqui; o e-mail já
     * fica confirmado, porque o link do convite foi para ele.
     */
    public function aceitar(string $token, ?string $nome, ?string $ip, ?string $userAgent, ?string $senha = null): User
    {
        $convite = $this->convite($token) ?? throw new RuntimeException(self::CONVITE_INVALIDO);

        return DB::transaction(function () use ($convite, $nome, $ip, $userAgent, $senha) {
            $conta = Account::lockForUpdate()->findOrFail($convite->account_id);
            $travado = AccountInvitation::lockForUpdate()->findOrFail($convite->id);
            if (! $travado->isPending()) {
                throw new RuntimeException(self::CONVITE_INVALIDO);
            }

            $user = $this->convidado($travado);
            if ($user !== null && ! $this->podeEntrar($user)) {
                throw new RuntimeException('Este e-mail já tem uma conta própria. Peça um convite para outro e-mail.');
            }
            if ($conta->members()->count() >= $this->contas->seatsIncluded($conta)) {
                throw new RuntimeException('A equipe já está completa. Fale com quem convidou.');
            }

            if ($user === null) {
                $user = $this->compradores->criarConta(['nome' => (string) $nome, 'email' => $travado->email], $ip, $userAgent);
                $user->forceFill(['email_verified_at' => now()] + ($senha !== null ? ['password' => Hash::make($senha)] : []))->save();
            }
            $membro = AccountMember::create([
                'account_id' => $conta->id,
                'user_id' => $user->id,
                'papel' => $travado->papel,
                'permissoes' => $travado->permissoes,
                'convidado_por' => $travado->convidado_por,
                'entrou_em' => now(),
            ]);
            $travado->update(['aceito_em' => now()]);
            $this->contas->log($conta, $user, 'convite_aceito', $membro, ['marca' => 'ficha'], $ip);

            return $user;
        });
    }

    /** O nome que o convidado vê: o do cadastro do dono, que pode ser pessoa ou empresa. */
    public function nomeDaConta(Account $conta): string
    {
        $dono = $conta->owner;

        return trim(($dono?->name ?? '').' '.($dono?->sobrenome ?? '')) ?: (string) $conta->nome;
    }

    private function contaDoDono(User $user): Account
    {
        $membro = $this->membro($user);
        if (! $membro->isOwner()) {
            throw new RuntimeException(self::RECUSA_DONO);
        }

        return $membro->account;
    }

    /** Entra na equipe só conta da Ficha, ativa, não admin e sem conta (própria ou de outra equipe). */
    private function podeEntrar(User $user): bool
    {
        return $user->origem_cadastro === CompradorFicha::ORIGEM && $user->bloqueado_em === null && ! $user->is_admin
            && ! AccountMember::where('user_id', $user->id)->exists();
    }
}
