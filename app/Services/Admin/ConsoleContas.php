<?php

namespace App\Services\Admin;

use App\Models\Account;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Entitlements\EntitlementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Projeções de leitura. IDs de conta e pessoa permanecem domínios separados. */
class ConsoleContas
{
    public function __construct(private EntitlementService $entitlements, private AccountService $accounts) {}

    public function lista(array $filtros): LengthAwarePaginator
    {
        $query = $this->contasAtuais()->with(['owner.subscription.plan', 'owner.accountMembership.account.owner'])
            ->withCount('members')->withCount('activeInvitations');
        $consultas = DB::table('consulta_lotes')->selectRaw('count(*)')
            ->whereColumn('consulta_lotes.user_id', 'accounts.owner_user_id')
            ->where('consulta_lotes.created_at', '>=', now()->subDays(30));
        $varreduras = DB::table('monitoramento_execucoes as e')->selectRaw('count(*)')
            ->where(function ($q) {
                $q->whereColumn('e.user_id', 'accounts.owner_user_id')
                    ->orWhereExists(fn ($m) => $m->selectRaw('1')->from('account_members as equipe')
                        ->whereColumn('equipe.account_id', 'accounts.id')->whereColumn('equipe.user_id', 'e.user_id'));
            })
            ->where('e.created_at', '>=', now()->subDays(30))
            ->where('e.desfecho', '<>', 'nao_executada');
        // CNPJ monitorado já vira lote; processo, parte e OAB têm registro próprio.
        $totalSql = '(('.$consultas->toSql().') + ('.$varreduras->toSql().'))';
        $bindings = [...$consultas->getBindings(), ...$varreduras->getBindings()];
        $query->addSelect(['solicitadas_30d' => clone $consultas, 'varreduras_30d' => clone $varreduras])
            ->selectRaw($totalSql.' as consultas_30d', $bindings);
        foreach (['consultas_min' => '>=', 'consultas_max' => '<='] as $campo => $operador) {
            if (isset($filtros[$campo]) && $filtros[$campo] !== '') {
                $query->whereRaw($totalSql.' '.$operador.' ?', [...$bindings, (int) $filtros[$campo]]);
            }
        }
        $busca = trim((string) ($filtros['q'] ?? ''));
        if ($busca !== '') {
            $like = '%'.addcslashes($busca, '%_\\').'%';
            $query->where(fn (Builder $q) => $q->where('nome', 'ilike', $like)
                ->orWhereHas('owner', fn ($u) => $u->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('cnpj', 'ilike', $like)));
        }
        if (in_array($filtros['status'] ?? '', ['ativa', 'bloqueada'], true)) {
            $query->whereHas('owner', fn ($q) => ($filtros['status'] === 'bloqueada') ? $q->whereNotNull('bloqueado_em') : $q->whereNull('bloqueado_em'));
        }
        if (filled($filtros['plano'] ?? null)) {
            $query->whereHas('owner.subscription', fn ($q) => $q->where('subscription_plan_id', $filtros['plano'])->where('status', 'ativa'));
        }
        $ordenar = $filtros['ordenar'] ?? 'created_at';
        if ($ordenar === 'consultas_30d') {
            $query->orderByDesc('consultas_30d');
        } elseif ($ordenar === 'credits') {
            $query->orderByDesc(User::select('credits')->whereColumn('users.id', 'accounts.owner_user_id'));
        } else {
            $query->orderBy($ordenar === 'nome' ? 'nome' : 'created_at', $ordenar === 'nome' ? 'asc' : 'desc');
        }
        $pagina = $query->orderBy('accounts.id')->paginate(20)->withQueryString();
        $usos = app(UsoContas::class)->porTitulares($pagina->pluck('owner_user_id')->all());
        foreach ($pagina as $conta) {
            $conta->uso_console = $usos[$conta->owner_user_id];
            $owner = $conta->owner;
            if ($owner->accountMembership?->account?->owner_user_id === $owner->id) {
                $owner->accountMembership->account->setRelation('owner', $owner);
            }
            $conta->plano_console = $this->entitlements->planFor($conta->owner)->nome;
        }

        return $pagina;
    }

    private function contasAtuais(): Builder
    {
        return Account::query()->whereNotExists(fn ($q) => $q->from('account_members as vinculo_atual')->join('accounts as conta_atual', 'conta_atual.id', '=', 'vinculo_atual.account_id')
            ->whereColumn('vinculo_atual.user_id', 'accounts.owner_user_id')->whereColumn('conta_atual.owner_user_id', '<>', 'accounts.owner_user_id'));
    }

    public function resumo(): array
    {
        return ['contas' => $this->contasAtuais()->count(), 'pessoas' => User::count(), 'equipes' => $this->contasAtuais()->has('members', '>', 1)->count()];
    }

    public function conta(int $id): array
    {
        $conta = Account::with(['owner.subscription.plan', 'owner.accountMembership.account.owner', 'members.user'])->findOrFail($id);
        $titular = $conta->owner;
        $membros = $conta->members->reject(fn ($m) => $m->user_id === $titular->id);
        $movimento = DB::table('credit_transactions')->where('user_id', $titular->id)->where('created_at', '>=', now()->subDays(30));
        $varreduras = DB::table('monitoramento_execucoes')->whereIn('user_id', $conta->members->pluck('user_id')->push($titular->id)->unique())
            ->where('created_at', '>=', now()->subDays(30))->where('desfecho', '<>', 'nao_executada')->count();

        return [
            'tipo' => 'conta', 'id' => $id, 'titulo' => $conta->nome, 'titular' => $titular,
            'pessoas' => $membros->map(fn ($m) => ['id' => $m->user_id, 'nome' => trim($m->user?->name.' '.$m->user?->sobrenome), 'papel' => $m->papel])->prepend(['id' => $titular->id, 'nome' => trim($titular->name.' '.$titular->sobrenome), 'papel' => 'Responsável']),
            'plano' => $this->entitlements->planFor($titular)->nome, 'saldo' => $titular->is_admin ? null : $titular->credits,
            'consumo' => $titular->is_admin ? 0.0 : abs((float) (clone $movimento)->where('amount', '<', 0)->sum('amount')),
            'varreduras' => $varreduras,
            'uso' => app(UsoContas::class)->porTitulares([$titular->id])[$titular->id],
            'pedidos' => DB::table('consulta_lotes')->where('user_id', $titular->id)->where('created_at', '>=', now()->subDays(30))->count(),
            'ultima' => DB::table('account_activity_logs')->where('account_id', $id)->max('created_at'),
            'assentos' => $this->accounts->seatsUsed($conta), 'inclusos' => $this->accounts->seatsIncluded($conta),
            'ficha' => '/app/admin/usuarios/'.$titular->id,
            'trilha' => '/app/admin/consultas?user='.$titular->id.'&escopo=conta',
        ];
    }

    public function pessoa(int $id): array
    {
        $pessoa = User::with(['accountMembership.account.owner', 'ownedAccount'])->findOrFail($id);

        return [
            'tipo' => 'pessoa', 'id' => $id, 'titulo' => trim($pessoa->name.' '.$pessoa->sobrenome), 'pessoa' => $pessoa,
            'vinculo' => $pessoa->accountMembership, 'propria' => $pessoa->ownedAccount,
            'consumo' => abs((float) DB::table('credit_transactions')->where('actor_user_id', $id)->where('amount', '<', 0)->where('created_at', '>=', now()->subDays(30))->sum('amount')),
            'ultima' => DB::table('account_activity_logs')->where('actor_user_id', $id)->max('created_at'),
            'ficha' => '/app/admin/usuarios/'.$id,
            'trilha' => '/app/admin/consultas?user='.$id.'&escopo=pessoa',
        ];
    }
}
