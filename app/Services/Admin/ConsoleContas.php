<?php

namespace App\Services\Admin;

use App\Models\Account;
use App\Models\AccountSubscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Entitlements\EntitlementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Projeções de leitura. IDs de conta e pessoa permanecem domínios separados. */
class ConsoleContas
{
    /** Recortes da lista de Clientes, na ordem dos chips. `todas` não filtra. */
    public const SEGMENTOS = ['todas', 'pagantes', 'trial', 'gratuito', 'api', 'bloqueadas', 'acordo'];

    public function __construct(private EntitlementService $entitlements, private AccountService $accounts) {}

    /**
     * Contas (uma por dono) com filtros `q`, `segmento`, `status`, `plano`, `consultas_min/max` e
     * `ordenar`. O console antigo pagina de 20; o admin novo pede 25.
     */
    public function lista(array $filtros, int $porPagina = 20): LengthAwarePaginator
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
        $this->buscar($query, (string) ($filtros['q'] ?? ''));
        if (($recorte = $this->recorte((string) ($filtros['segmento'] ?? ''))) !== null) {
            $query->whereRaw(...$recorte);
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
        $pagina = $query->orderBy('accounts.id')->paginate($porPagina)->withQueryString();
        $usos = app(UsoContas::class)->porTitulares($pagina->pluck('owner_user_id')->all());
        foreach ($pagina as $conta) {
            $conta->uso_console = $usos[$conta->owner_user_id];
            $owner = $conta->owner;
            if ($owner->accountMembership?->account?->owner_user_id === $owner->id) {
                $owner->accountMembership->account->setRelation('owner', $owner);
            }
            $plano = $this->entitlements->planFor($conta->owner);
            $conta->plano_console = $plano->nome;
            $conta->plano_console_gratuito = $plano->codigo === SubscriptionPlan::CODIGO_FREE;
        }

        return $pagina;
    }

    /**
     * Quantas contas cada recorte tem, já com a busca aplicada (o número do chip é o que o clique
     * mostra). Uma consulta só, com um `count(*) filter` por recorte.
     *
     * @return array<string, int> chave do recorte => contas
     */
    public function segmentos(string $busca = ''): array
    {
        $query = $this->contasAtuais();
        $this->buscar($query, $busca);
        $colunas = ['count(*) as todas'];
        $bindings = [];
        foreach (self::SEGMENTOS as $segmento) {
            if (($recorte = $this->recorte($segmento)) !== null) {
                $colunas[] = 'count(*) filter (where '.$recorte[0].') as '.$segmento;
                array_push($bindings, ...$recorte[1]);
            }
        }
        $linha = (array) $query->toBase()->selectRaw(implode(', ', $colunas), $bindings)->first();

        return array_map(fn (string $segmento) => (int) ($linha[$segmento] ?? 0), array_combine(self::SEGMENTOS, self::SEGMENTOS));
    }

    /**
     * Último sinal de vida de cada conta: a sessão mais recente do dono ou de alguém da equipe, ou o
     * último lote de consulta (os lotes ficam no caixa do dono). A sessão some quando expira, por
     * isso o lote entra: ele guarda a atividade antiga.
     *
     * @param  list<int>  $titulares
     * @return array<int, CarbonImmutable|null> id do dono => instante em UTC
     */
    public function ultimaAtividade(array $titulares): array
    {
        $resultado = array_fill_keys($titulares, null);
        if ($titulares === []) {
            return $resultado;
        }
        $maisRecente = function (int $dono, CarbonImmutable $instante) use (&$resultado) {
            if ($resultado[$dono] === null || $instante->gt($resultado[$dono])) {
                $resultado[$dono] = $instante;
            }
        };
        $donoDe = array_combine($titulares, $titulares);
        foreach (DB::table('account_members as m')->join('accounts as a', 'a.id', '=', 'm.account_id')
            ->whereIn('a.owner_user_id', $titulares)->get(['m.user_id', 'a.owner_user_id']) as $membro) {
            $donoDe[$membro->user_id] = $membro->owner_user_id;
        }
        foreach (DB::table('sessions')->whereIn('user_id', array_keys($donoDe))
            ->selectRaw('user_id, max(last_activity) as ultimo')->groupBy('user_id')->get() as $linha) {
            $maisRecente((int) $donoDe[$linha->user_id], CarbonImmutable::createFromTimestamp((int) $linha->ultimo, 'UTC'));
        }
        foreach (DB::table('consulta_lotes')->whereIn('user_id', $titulares)
            ->selectRaw('user_id, max(created_at) as ultimo')->groupBy('user_id')->get() as $linha) {
            $maisRecente((int) $linha->user_id, CarbonImmutable::parse($linha->ultimo, 'UTC'));
        }

        return $resultado;
    }

    /**
     * Pessoas que casam com a busca e não têm conta: nem dona de uma, nem membro de equipe (a linha
     * de `accounts` só nasce no primeiro acesso). Mais recentes primeiro.
     *
     * @return Collection<int, User>
     */
    public function pessoasSemConta(string $busca, int $limite): Collection
    {
        $termos = $this->termos($busca);
        if ($termos === null) {
            return collect();
        }

        $semConta = User::query()
            ->whereNotExists(fn ($q) => $q->from('accounts')->whereColumn('accounts.owner_user_id', 'users.id'))
            ->whereNotExists(fn ($q) => $q->from('account_members')->whereColumn('account_members.user_id', 'users.id'));

        return $this->casarPessoa($semConta, ...$termos)
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limite)
            ->get(['id', 'name', 'sobrenome', 'email', 'created_at']);
    }

    /**
     * Busca por nome da conta, ou nome, sobrenome, e-mail, CPF e CNPJ do dono ou de alguém da equipe
     * (quem busca um membro acha a conta dele; é a única porta para ele nesta lista).
     */
    private function buscar(Builder $query, string $busca): void
    {
        if (($termos = $this->termos($busca)) !== null) {
            $query->where(fn (Builder $q) => $q->where('nome', 'ilike', $termos[0])
                ->orWhereHas('owner', fn ($u) => $this->casarPessoa($u, ...$termos))
                ->orWhereHas('members.user', fn ($u) => $this->casarPessoa($u, ...$termos)));
        }
    }

    /**
     * `ilike` do texto e, quando há dígito, também o documento sem pontuação ("529.982.247-25" acha
     * o CPF gravado "52998224725"). Os dois lados são normalizados: CPF antigo pode ter máscara.
     *
     * @return array{0: string, 1: string|null}|null
     */
    private function termos(string $busca): ?array
    {
        $busca = trim($busca);
        if ($busca === '') {
            return null;
        }
        $documento = preg_replace('/[^0-9A-Za-z]/', '', $busca);

        return ['%'.addcslashes($busca, '%_\\').'%', preg_match('/\d/', $documento) ? '%'.$documento.'%' : null];
    }

    /** Um grupo só entre parênteses: nome, sobrenome, e-mail, CNPJ e, com dígito, CPF e CNPJ sem máscara. */
    private function casarPessoa($query, string $like, ?string $documento)
    {
        return $query->where(function ($u) use ($like, $documento) {
            $u->where('name', 'ilike', $like)->orWhere('sobrenome', 'ilike', $like)
                ->orWhere('email', 'ilike', $like)->orWhere('cnpj', 'ilike', $like);
            if ($documento !== null) {
                foreach (['cpf', 'cnpj'] as $coluna) {
                    $u->orWhereRaw("regexp_replace(coalesce({$coluna}, ''), '[^0-9A-Za-z]', '', 'g') ilike ?", [$documento]);
                }
            }
        });
    }

    /**
     * SQL de um recorte sobre `accounts` (cada um olha o DONO da conta), ou null para `todas` e chave
     * desconhecida. "Agora" vai do PHP, em UTC, como as colunas.
     *
     * Pagante: assinatura ativa de plano com preço, ou acordo com mensalidade (o plano
     * `personalizado` tem preço zero e a mensalidade mora no acordo; comparar como jsonb não quebra
     * com valor que não seja número).
     *
     * @return array{0: string, 1: list<mixed>}|null
     */
    private function recorte(string $segmento): ?array
    {
        $ativa = AccountSubscription::STATUS_ATIVA;
        $agora = now()->utc()->toDateTimeString();
        $assinaturaAtiva = 'select 1 from account_subscriptions s where s.user_id = accounts.owner_user_id and s.status = ?';
        $emTrial = 'select 1 from users dono where dono.id = accounts.owner_user_id and dono.trial_expires_at > ?';

        return match ($segmento) {
            'pagantes' => ['(exists (select 1 from account_subscriptions s join subscription_plans p on p.id = s.subscription_plan_id'
                .' where s.user_id = accounts.owner_user_id and s.status = ? and (p.preco_mensal_centavos > 0'
                ." or p.preco_anual_centavos > 0 or (s.acordo_personalizado -> 'mensalidade_centavos') > '0'::jsonb)))", [$ativa]],
            'trial' => ["(exists ({$emTrial}))", [$agora]],
            'gratuito' => ["(not exists ({$assinaturaAtiva}) and not exists ({$emTrial}))", [$ativa, $agora]],
            'api' => ['(accounts.api_liberada_em is not null)', []],
            'bloqueadas' => ['(exists (select 1 from users dono where dono.id = accounts.owner_user_id and dono.bloqueado_em is not null))', []],
            // Acordo encerrado vira assinatura cancelada e guarda o JSON: só o ativo conta.
            'acordo' => ['(exists (select 1 from account_subscriptions s where s.user_id = accounts.owner_user_id and s.status = ? and s.acordo_personalizado is not null))', [$ativa]],
            default => null,
        };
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
            'ficha' => route('app.admin.cliente', $titular->id),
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
            'ficha' => route('app.admin.cliente', $id),
            'trilha' => '/app/admin/consultas?user='.$id.'&escopo=pessoa',
        ];
    }
}
