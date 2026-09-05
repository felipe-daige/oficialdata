<?php

namespace App\Support;

use App\Models\AccountMember;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Services\Accounts\CotaMembroService;

/**
 * Vínculo de assento, do jeito que o console admin precisa ler.
 *
 * O caixa da conta é UM só, do dono (`docs/plataforma/multiusuario.md`): quem entra como
 * assento nunca ganha carteira própria e `users.credits` dele fica em 0,00 para sempre —
 * dentro de `/app`, `ResolveAccountContext` troca o ator pelo dono antes de qualquer débito.
 *
 * `/admin/usuarios` lista `users` linha a linha, sem resolver conta. Sem esta leitura a tela
 * imprime "R$ 0,00" no operador e ensina o suporte a concluir que falta saldo — quando a
 * pessoa na verdade gasta o caixa do dono e está trabalhando normalmente.
 *
 * Aqui mora a normalização das duas telas do console: quem é o dono, quanto ele tem em caixa
 * e qual o teto de gasto do assento (`account_members.cota_reais`, `null` = sem teto, ver
 * `CotaMembroService`). Dono e usuário sem conta caem em `nenhum()`.
 */
final class VinculoAssento
{
    private function __construct(
        private readonly bool $ehAssento,
        private readonly ?int $usuarioId,
        private readonly ?int $donoId,
        private readonly string $donoNome,
        private readonly string $donoEmail,
        private readonly float $caixaDono,
        private readonly ?string $papel,
        private readonly ?float $cotaTeto,
        private readonly float $cotaConsumida,
    ) {}

    /** Dono da própria conta, ou login ainda sem membership: não há caixa de terceiro. */
    public static function nenhum(): self
    {
        return new self(false, null, null, '', '', 0.0, null, null, 0.0);
    }

    /**
     * Linha crua de `AdminUsuariosService::lista()`: as colunas `conta_*` já vieram do join,
     * então a listagem inteira sai sem uma query por usuário.
     */
    public static function daLinhaAdmin(object $linha): self
    {
        $donoId = $linha->conta_owner_id ?? null;

        if ($donoId === null || (int) $donoId === (int) $linha->id) {
            return self::nenhum();
        }

        return new self(
            true,
            (int) $linha->id,
            (int) $donoId,
            trim(($linha->conta_owner_nome ?? '').' '.($linha->conta_owner_sobrenome ?? '')),
            (string) ($linha->conta_owner_email ?? ''),
            (float) ($linha->conta_owner_credits ?? 0),
            $linha->conta_papel ?? null,
            isset($linha->conta_cota_teto) ? (float) $linha->conta_cota_teto : null,
            // O join devolve o movimento LÍQUIDO do ator (débito negativo, estorno positivo);
            // consumo é o oposto dele, nunca abaixo de zero. Mesma conta do CotaMembroService.
            round(max(0, -1 * (float) ($linha->conta_cota_movimento ?? 0)), 2),
        );
    }

    /** Uma pessoa só (tela de detalhe): resolve por relação, sem repetir o SQL da lista. */
    public static function doUsuario(User $usuario): self
    {
        $membro = AccountMember::with('account.owner')->where('user_id', $usuario->id)->first();
        $dono = $membro?->account?->owner;

        if ($membro === null || $dono === null || (int) $dono->id === (int) $usuario->id) {
            return self::nenhum();
        }

        return new self(
            true,
            (int) $usuario->id,
            (int) $dono->id,
            trim(($dono->name ?? '').' '.($dono->sobrenome ?? '')),
            (string) $dono->email,
            (float) $dono->credits,
            $membro->papel,
            $membro->cota_reais === null ? null : (float) $membro->cota_reais,
            app(CotaMembroService::class)->consumido($membro),
        );
    }

    public function ehAssento(): bool
    {
        return $this->ehAssento;
    }

    public function donoId(): ?int
    {
        return $this->donoId;
    }

    public function donoEmail(): string
    {
        return $this->donoEmail;
    }

    /** Caixa do dono — o dinheiro que este assento realmente gasta. */
    public function caixaDono(): float
    {
        return $this->caixaDono;
    }

    public function papel(): ?string
    {
        return $this->papel;
    }

    public function cotaTeto(): ?float
    {
        return $this->cotaTeto;
    }

    public function cotaConsumida(): float
    {
        return $this->cotaConsumida;
    }

    /**
     * Tudo que esta pessoa já gastou como ator, sem recorte de data.
     *
     * `credit_transactions.user_id` do assento é sempre vazio — o débito sai do caixa do dono.
     * Quem responde "quanto o fulano consumiu" é `actor_user_id`, o mesmo campo que sustenta
     * a cota. Fica sob demanda: a listagem não chama, e o detalhe é uma pessoa só.
     */
    public function consumoComoAtor(): float
    {
        if ($this->usuarioId === null) {
            return 0.0;
        }

        return round(abs((float) SaldoTransacao::where('actor_user_id', $this->usuarioId)
            ->where('amount', '<', 0)->sum('amount')), 2);
    }

    /** Quanto ainda cabe no teto. `null` = sem teto: gasta o caixa livre do dono. */
    public function cotaDisponivel(): ?float
    {
        if ($this->cotaTeto === null) {
            return null;
        }

        return round(max(0, $this->cotaTeto - $this->cotaConsumida), 2);
    }

    /** Nome do dono, com o e-mail como reserva para conta sem nome preenchido. */
    public function rotuloDono(): string
    {
        return $this->donoNome !== '' ? $this->donoNome : $this->donoEmail;
    }

    /**
     * Teto em uma linha. Sem teto é o padrão e precisa ficar explícito: significa que este
     * assento pode queimar o caixa do dono inteiro sozinho.
     */
    public function rotuloCota(): string
    {
        if ($this->cotaTeto === null) {
            return 'sem teto de gasto';
        }

        return Dinheiro::brl((float) $this->cotaDisponivel()).' de teto restante';
    }
}
