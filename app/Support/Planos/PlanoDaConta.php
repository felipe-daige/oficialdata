<?php

namespace App\Support\Planos;

use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Support\Carbon;

/**
 * O plano que o console do admin EXIBE para uma conta — nome, trial e a data que o encerra.
 *
 * Resolvido pelo `EntitlementService::planFor()`, nunca por SQL própria: ele já junta dono, trial,
 * acordo vigente e rótulo negociado numa regra só. Tudo é do DONO — o membro herda a assinatura,
 * e ler a dele dizia "Gratuito" para todo assento de uma conta paga.
 *
 * Usado pela lista de usuários (`AdminUsuariosService`) e pela trilha de consultas.
 */
final class PlanoDaConta
{
    /**
     * Plano de cada usuário pedido, com os donos carregados de uma vez e memoizado por dono.
     *
     * @param  iterable<int|string|null>  $userIds
     * @return array<int, array{nome:string,trial:bool,expira_em:?Carbon,expira_rotulo:?string}> por id pedido
     */
    public static function deUsuarios(iterable $userIds): array
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $usuarios = User::with(['accountMembership.account.owner.subscription.plan', 'subscription.plan'])->findMany($ids->all());

        $memo = [];
        $planos = [];
        foreach ($usuarios as $usuario) {
            $dono = $usuario->accountOwner();
            $planos[$usuario->id] = $memo[$dono->id] ??= self::exibido($dono);
        }

        return $planos;
    }

    /**
     * A data acompanha o plano mostrado: trial e acordo personalizado têm data de morte
     * (`expira`); assinatura paga tem ciclo (`renova`). Gratuito não tem data.
     *
     * @return array{nome:string,trial:bool,expira_em:?Carbon,expira_rotulo:?string}
     */
    public static function exibido(User $dono): array
    {
        $assinatura = $dono->subscription;
        $acordoVigente = $assinatura?->vigente()
            && $assinatura->plan?->codigo === SubscriptionPlan::CODIGO_PERSONALIZADO;

        // Trial resolve o plano do trial em `planFor`, e o console precisa da diferença:
        // benefício com data de morte não é assinatura contratada.
        $trial = $dono->hasActiveTrial() && ! $acordoVigente;

        [$expiraEm, $rotulo] = match (true) {
            $trial => [$dono->trial_expires_at, 'expira'],
            $acordoVigente => [
                ($fim = $assinatura->acordo_personalizado['termina_em'] ?? null) ? Carbon::parse($fim) : null,
                'expira',
            ],
            (bool) $assinatura?->vigente() => [$assinatura->renova_em, 'renova'],
            default => [null, null],
        };

        return [
            'nome' => app(EntitlementService::class)->planFor($dono)->nome,
            'trial' => $trial,
            'expira_em' => $expiraEm,
            'expira_rotulo' => $expiraEm ? $rotulo : null,
        ];
    }
}
