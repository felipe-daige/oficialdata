<?php

namespace App\Services\Consultas;

use App\Models\Account;
use App\Models\FranquiaConsumoRegistro;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use App\Support\Consultas\EixoFranquia;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cota mensal do plano: quanto sobra e quais células de um lote ela cobre (escada 2026-10).
 *
 * `alocar()` só DECIDE; `reservar()` grava e precisa rodar na mesma transação do débito do lote,
 * com a conta travada — dois lotes simultâneos não podem gastar a mesma última unidade.
 */
class FranquiaCota
{
    public function __construct(private readonly EntitlementService $ent) {}

    public function limite(User $user, string $eixo): ?int
    {
        return match ($eixo) {
            EixoFranquia::CONSULTAS => $this->ent->consultasInclusasMes($user),
            EixoFranquia::CERTIDOES => $this->ent->certidoesInclusasMes($user),
            default => null,
        };
    }

    public function usado(int $accountId, string $eixo, CarbonInterface $desde): int
    {
        return (int) FranquiaConsumoRegistro::query()
            ->where('account_id', $accountId)
            ->where('eixo', $eixo)
            ->whereNull('estornado_em')
            ->where('created_at', '>=', $desde)
            ->sum('unidades');
    }

    /**
     * @param  list<array{alvo:string, fonte:string}>  $celulas  em ordem de prioridade
     * @return array<string, bool> `"{alvo}|{fonte}" => coberta`
     */
    public function alocar(User $user, array $celulas): array
    {
        $dono = $user->accountOwner();
        $conta = $dono->ownedAccount;
        $inicio = self::inicioDoCiclo($dono);

        $restante = [];
        foreach ([EixoFranquia::CONSULTAS, EixoFranquia::CERTIDOES] as $eixo) {
            $limite = $this->limite($user, $eixo);
            $restante[$eixo] = $limite === null || $conta === null
                ? 0
                : max(0, $limite - $this->usado($conta->id, $eixo, $inicio));
        }

        $resultado = [];
        foreach ($celulas as $celula) {
            $eixo = EixoFranquia::de($celula['fonte']);
            $unidades = EixoFranquia::unidades($celula['fonte']);
            $cabe = $eixo !== null && $restante[$eixo] >= $unidades;

            if ($cabe) {
                $restante[$eixo] -= $unidades;
            }

            $resultado[$celula['alvo'].'|'.$celula['fonte']] = $cabe;
        }

        return $resultado;
    }

    /** @param  list<array{alvo:string, fonte:string}>  $cobertas */
    public function reservar(User $user, int $loteId, array $cobertas): int
    {
        $conta = $user->accountOwner()->ownedAccount;
        if ($conta === null || $cobertas === []) {
            return 0;
        }

        return DB::transaction(function () use ($user, $conta, $loteId, $cobertas) {
            Account::whereKey($conta->id)->lockForUpdate()->first();

            // Reconfere SOB a trava: `alocar()` rodou antes, sem lock, e outro lote pode ter
            // gastado as últimas unidades no meio. O ledger nunca passa do limite; a célula que
            // perdeu a corrida já saiu a R$ 0 no preço (vazamento limitado, aceito — ver plano).
            $inicio = self::inicioDoCiclo($user->accountOwner());
            $restante = [];
            foreach ([EixoFranquia::CONSULTAS, EixoFranquia::CERTIDOES] as $eixo) {
                $limite = $this->limite($user, $eixo);
                $restante[$eixo] = $limite === null ? 0 : max(0, $limite - $this->usado($conta->id, $eixo, $inicio));
            }

            $gravadas = 0;
            foreach ($cobertas as $celula) {
                $eixo = EixoFranquia::de($celula['fonte']);
                $unidades = EixoFranquia::unidades($celula['fonte']);
                if ($eixo === null || $restante[$eixo] < $unidades) {
                    continue;
                }
                $restante[$eixo] -= $unidades;
                $gravadas++;

                FranquiaConsumoRegistro::create([
                    'account_id' => $conta->id,
                    'eixo' => EixoFranquia::de($celula['fonte']),
                    'unidades' => EixoFranquia::unidades($celula['fonte']),
                    'fonte_chave' => $celula['fonte'],
                    'alvo_chave' => $celula['alvo'],
                    'consulta_lote_id' => $loteId ?: null,
                    'created_at' => now(),
                ]);
            }

            return $gravadas;
        });
    }

    /**
     * Início do ciclo vigente — a data de RENOVAÇÃO, não o dia 1º (movido de
     * `FranquiaConsumo::inicioDoCiclo`, que passa a delegar para cá).
     */
    public static function inicioDoCiclo(User $dono): CarbonInterface
    {
        $assinatura = $dono->subscription;

        if ($assinatura?->renova_em !== null) {
            return $assinatura->renova_em->copy()->subMonth();
        }

        $inicio = $assinatura?->iniciada_em?->copy();

        if ($inicio === null) {
            return now()->startOfMonth();
        }

        while ($inicio->copy()->addMonth()->isPast()) {
            $inicio->addMonth();
        }

        return $inicio;
    }
}
