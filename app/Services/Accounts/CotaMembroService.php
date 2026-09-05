<?php

namespace App\Services\Accounts;

use App\Models\AccountActivityLog;
use App\Models\AccountMember;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Support\AccountContext;
use App\Support\TrilhaConta;

/**
 * Cota de gasto por membro — o teto que o dono repassa a quem trabalha na conta dele.
 *
 * O caixa continua sendo UM só, do dono (`docs/plataforma/multiusuario.md`): ninguém ganha
 * carteira própria, nada muda em estorno, trial, auto top-up ou assinatura. O que a cota faz é
 * limitar QUANTO daquele caixa cada pessoa pode queimar.
 *
 * ⚠️ **O consumo é derivado, nunca contado à parte.** A soma sai de `credit_transactions`
 * filtrada por `actor_user_id` — o mesmo ledger que a tela de saldo mostra. Um contador
 * paralelo em `account_members` divergiria no primeiro estorno assíncrono, e a cota é regra de
 * bloqueio: divergir aqui é barrar quem tem direito ou liberar quem não tem.
 *
 * Como estorno entra com valor POSITIVO e herda o ator do débito de mesma origem
 * (`SaldoService::logTransaction`), fonte que falhou devolve cota sozinha — sem intervenção
 * do dono e sem job de reconciliação.
 *
 * `cota_reais = null` é o padrão e significa **sem teto** (gasta o caixa livre, como sempre
 * foi). Zero é teto de verdade: não pode gastar nada.
 */
class CotaMembroService
{
    /** Membership de quem está atuando agora, ou null quando não há ator limitável. */
    public function membroAtual(): ?AccountMember
    {
        if (! app()->bound(AccountContext::class)) {
            return null;
        }

        $context = app(AccountContext::class);

        // O dono não tem teto: o caixa é dele. Limitar o dono seria limitar a conta.
        return $context->isOwner() ? null : $context->membership();
    }

    /** Quanto este membro já queimou desde que o teto passou a valer (líquido de estornos). */
    public function consumido(AccountMember $membro): float
    {
        $query = SaldoTransacao::where('actor_user_id', $membro->user_id);

        if ($membro->cota_definida_em !== null) {
            $query->where('created_at', '>=', $membro->cota_definida_em);
        }

        return round(max(0, -1 * (float) $query->sum('amount')), 2);
    }

    /** Saldo da cota. `null` = sem teto. */
    public function disponivel(AccountMember $membro): ?float
    {
        if ($membro->cota_reais === null) {
            return null;
        }

        return round(max(0, (float) $membro->cota_reais - $this->consumido($membro)), 2);
    }

    /**
     * O teto barra este débito? Só responde `true` quando existe ator com cota — job de
     * scheduler e ação do dono nunca são barrados por aqui.
     */
    public function bloqueia(float $valor): bool
    {
        $membro = $this->membroAtual();
        if ($membro === null) {
            return false;
        }

        $disponivel = $this->disponivel($membro);

        return $disponivel !== null && $disponivel < round($valor, 2);
    }

    /**
     * Registra na trilha a tentativa barrada. Sem isto o membro vê "sem saldo" e o dono não
     * descobre que a conta tinha dinheiro — só a pessoa é que não tinha cota.
     */
    public function registrarBloqueio(float $valor, string $tipo): void
    {
        $membro = $this->membroAtual();
        if ($membro === null) {
            return;
        }

        AccountActivityLog::create([
            'account_id' => $membro->account_id,
            'actor_user_id' => $membro->user_id,
            'acao' => TrilhaConta::COTA_ESTOUROU,
            'subject_type' => AccountMember::class,
            'subject_id' => $membro->id,
            'detalhes' => [
                'valor' => round($valor, 2),
                'tipo' => $tipo,
                'cota' => $membro->cota_reais === null ? null : (float) $membro->cota_reais,
                'disponivel' => $this->disponivel($membro),
            ],
            'created_at' => now(),
        ]);
    }

    /**
     * Define o teto. `null` devolve o membro ao caixa livre e ZERA o marco — sem isso, um
     * "sem teto" seguido de novo repasse contaria o gasto do período livre contra a cota nova.
     */
    public function definir(AccountMember $membro, ?float $cota, User $ator, ?string $ip = null): void
    {
        $anterior = $membro->cota_reais === null ? null : (float) $membro->cota_reais;

        $membro->cota_reais = $cota === null ? null : round(max(0, $cota), 2);
        // O marco só nasce na SAÍDA de "sem teto". Repasse adicional mantém a régua onde
        // estava: mexer nela perdoaria o que já foi gasto e a conta pagaria duas vezes.
        $membro->cota_definida_em = $cota === null
            ? null
            : ($anterior === null ? now() : $membro->cota_definida_em);
        $membro->save();

        AccountActivityLog::create([
            'account_id' => $membro->account_id,
            'actor_user_id' => $ator->id,
            'acao' => TrilhaConta::COTA_DEFINIDA,
            'subject_type' => AccountMember::class,
            'subject_id' => $membro->id,
            'detalhes' => array_filter([
                'membro' => trim($membro->user->name.' '.$membro->user->sobrenome),
                'cota' => $membro->cota_reais === null ? null : (float) $membro->cota_reais,
                'anterior' => $anterior,
                'valor' => $membro->cota_reais === null ? null : (float) $membro->cota_reais,
            ], fn ($v) => $v !== null),
            'ip' => $ip,
            'created_at' => now(),
        ]);
    }

    /**
     * Números prontos para a tela: repassado, consumido, disponível e o percentual da barra.
     *
     * @return array{teto: float|null, consumido: float, disponivel: float|null, percentual: int, esgotada: bool}
     */
    public function resumo(AccountMember $membro): array
    {
        $teto = $membro->cota_reais === null ? null : (float) $membro->cota_reais;

        // Sem teto não se soma o ledger. O consumo só existe para comparar com o teto — sem
        // ele, nenhuma tela exibe o número (quem quer o gasto da pessoa usa `gastoNaJanela`,
        // que é agregado para a equipe inteira de uma vez). Somar assim mesmo transformava a
        // lista de Equipe em uma query por assento, no caso mais comum, que é ninguém ter cota.
        $consumido = $teto === null ? 0.0 : $this->consumido($membro);
        $disponivel = $teto === null ? null : round(max(0, $teto - $consumido), 2);

        return [
            'teto' => $teto,
            'consumido' => $consumido,
            'disponivel' => $disponivel,
            'percentual' => $teto === null || $teto <= 0 ? 0 : (int) min(100, round($consumido / $teto * 100)),
            'esgotada' => $teto !== null && $disponivel !== null && $disponivel <= 0,
        ];
    }
}
