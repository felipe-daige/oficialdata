<?php

namespace App\Services\Ficha;

use App\Models\AccountMember;
use App\Models\AccountSubscription;
use App\Models\AdminActionLog;
use App\Models\FichaPedido;
use App\Models\SaldoTransacao;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\AdminAcaoService;
use App\Services\SaldoService;
use App\Support\Documento;
use App\Support\FonteSensivel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminClientesFicha
{
    public const FILTROS = [
        '' => 'Todos',
        'plano' => 'Com plano',
        'saldo' => 'Com saldo',
        'sem-pedido' => 'Sem pedido',
        'bloqueados' => 'Bloqueados',
    ];

    public const ACOES = [
        'credito' => 'Dar crédito',
        'senha' => 'Mandar link de senha',
        'bloquear' => 'Bloquear',
        'desbloquear' => 'Desbloquear',
        'liberar-localizacao' => 'Liberar localizar pessoas',
        'retirar-localizacao' => 'Retirar localizar pessoas',
        'nota' => 'Nota',
    ];

    /** O que a liberação abre na conta do cliente: contatos e endereços, localização completa e CPF pelo nome (18/12/2026). */
    public const LOCALIZACAO = ['investigativa_cpf', 'busca_cpf_por_nome'];

    public function __construct(
        private AdminAcaoService $auditoria,
        private AssinaturaFicha $assinaturas,
        private SaldoService $saldo,
        private LoginFicha $login,
    ) {}

    public function listar(array $parametros): array
    {
        $busca = is_string($parametros['busca'] ?? null) ? mb_substr(trim($parametros['busca']), 0, 190) : '';
        $filtro = is_string($parametros['filtro'] ?? null) && isset(self::FILTROS[$parametros['filtro']]) ? $parametros['filtro'] : '';
        $pedidos = FichaPedido::whereColumn('ficha_pedidos.user_id', 'users.id');
        $clientes = User::query()->select('users.*')->where('origem_cadastro', CompradorFicha::ORIGEM)
            ->whereDoesntHave('accountMembership', fn (Builder $q) => $q->where('papel', '!=', AccountMember::PAPEL_OWNER)
                ->whereHas('account.owner', fn (Builder $q) => $q->where('origem_cadastro', CompradorFicha::ORIGEM)))
            ->addSelect([
                'pedidos_total' => (clone $pedidos)->selectRaw('count(*)'),
                'pago_total' => (clone $pedidos)->vendas()->selectRaw('coalesce(sum(greatest(valor - devolvido, 0)), 0)'),
            ])
            ->with([
                'subscription.plan',
                'ownedAccount.members' => fn ($q) => $q->where('papel', '!=', AccountMember::PAPEL_OWNER)->orderBy('entrou_em')->orderBy('id'),
                'ownedAccount.members.user' => fn ($q) => $q->where('origem_cadastro', CompradorFicha::ORIGEM),
            ]);

        if ($busca !== '') {
            $clientes->where(function (Builder $q) use ($busca) {
                $q->where(fn (Builder $q) => $this->buscar($q, $busca))
                    ->orWhereHas('ownedAccount.members', fn (Builder $q) => $q->where('papel', '!=', AccountMember::PAPEL_OWNER)
                        ->whereHas('user', fn (Builder $q) => $this->buscar($q->where('origem_cadastro', CompradorFicha::ORIGEM), $busca)));
            });
        }

        match ($filtro) {
            'plano' => $clientes->whereHas('subscription', fn (Builder $q) => $q->where('status', AccountSubscription::STATUS_ATIVA)
                ->where(fn (Builder $q) => $q->whereNull('cancela_em')->orWhere('cancela_em', '>', now()))
                ->whereHas('plan', fn (Builder $q) => $q->where('capabilities->categoria', SubscriptionPlan::CATEGORIA_FICHA))),
            'saldo' => $clientes->where('credits', '>', 0),
            'sem-pedido' => $clientes->whereNotExists($pedidos->selectRaw('1')->toBase()),
            'bloqueados' => $clientes->where(fn (Builder $q) => $q->whereNotNull('bloqueado_em')
                ->orWhereHas('ownedAccount.members.user', fn (Builder $q) => $q->where('origem_cadastro', CompradorFicha::ORIGEM)->whereNotNull('bloqueado_em'))),
            default => null,
        };

        $clientes = $clientes->latest('created_at')->latest('id')->paginate(25)
            ->appends(array_filter(compact('busca', 'filtro'), fn ($v) => $v !== ''));
        $ids = $clientes->getCollection()->modelKeys();
        $totaisAutores = FichaPedido::whereIn('user_id', $ids)->whereNotNull('autor_user_id')
            ->selectRaw('user_id, autor_user_id, count(*) as total')->groupBy('user_id', 'autor_user_id')->get()
            ->keyBy(fn (FichaPedido $p) => $p->user_id.':'.$p->autor_user_id);

        return compact('clientes', 'busca', 'filtro', 'totaisAutores');
    }

    private function buscar(Builder $q, string $busca): void
    {
        $trecho = '%'.addcslashes($busca, '\\%_').'%';
        $documento = Documento::normalizar($busca);
        $q->where(function (Builder $q) use ($trecho, $documento) {
            $q->whereRaw("concat_ws(' ', name, sobrenome) ilike ?", [$trecho])->orWhere('email', 'ilike', $trecho);
            if (strlen($documento) === 11) {
                $q->orWhereRaw(Documento::sqlChave('cpf').' = ?', [$documento]);
            }
            if (strlen($documento) === 14) {
                $q->orWhereRaw(Documento::sqlChave('cnpj').' = ?', [$documento]);
            }
        });
    }

    public function detalhe(User $cliente, User $admin): array
    {
        $cliente->load('accountMembership.account.owner');
        $dono = $cliente->accountOwner();
        $contaFicha = $dono->origem_cadastro === CompradorFicha::ORIGEM;
        $conta = $contaFicha ? $dono->ownedAccount()->first() : null;
        $equipe = $conta?->members()->where('papel', '!=', AccountMember::PAPEL_OWNER)
            ->whereHas('user', fn (Builder $q) => $q->where('origem_cadastro', CompradorFicha::ORIGEM))
            ->with('user')->orderBy('entrou_em')->orderBy('id')->get() ?? collect();

        return [
            'cliente' => $cliente,
            'dono' => $contaFicha ? $dono : null,
            'plano' => $contaFicha ? $this->assinaturas->resumo($dono) : null,
            'saldoTotal' => $contaFicha ? $this->saldo->getBalance($dono) : null,
            'equipe' => $equipe,
            'convites' => $conta?->activeInvitations()->count() ?? 0,
            'pedidos' => FichaPedido::where('user_id', $contaFicha ? $dono->id : $cliente->id)
                ->with('user:id,email')->latest('id')->paginate(25, pageName: 'pedidos')->appends(request()->only('acoes')),
            'extrato' => SaldoTransacao::where('user_id', $contaFicha ? $dono->id : $cliente->id)
                ->latest()->latest('id')->limit(50)->get(),
            'historico' => AdminActionLog::where('target_user_id', $cliente->id)
                ->with('admin:id,name')->latest('created_at')->latest('id')->paginate(25, pageName: 'acoes')->appends(request()->only('pedidos')),
            'acoes' => $this->acoes($admin, $cliente),
        ];
    }

    private function acoes(User $admin, User $cliente): array
    {
        $bloqueado = $cliente->bloqueado_em !== null;
        // A liberação é da conta: só aparece na ficha do titular, e a equipe herda.
        $titular = $cliente->accountOwner()->is($cliente) && $cliente->ownedAccount()->exists();
        $liberada = array_diff(self::LOCALIZACAO, array_keys(FonteSensivel::mapaDe($cliente))) === [];

        return array_intersect_key(self::ACOES, array_filter([
            'credito' => $cliente->accountOwner()->is($cliente),
            'senha' => $this->login->podeEntrar($cliente),
            'bloquear' => ! $bloqueado && ! $cliente->is_admin && ! $cliente->is($admin),
            'desbloquear' => $bloqueado,
            'liberar-localizacao' => $titular && ! $liberada,
            'retirar-localizacao' => $titular && $liberada,
            'nota' => true,
        ]));
    }

    public function agir(User $admin, User $cliente, string $acao, array $dados): string
    {
        if ($acao === 'senha') {
            $this->exigirAcao($admin, $cliente->refresh(), $acao);
            $enviado = $this->login->enviar($cliente, LoginFicha::SENHA);
            $this->auditoria->registrar($admin, $cliente, 'ficha_cliente_senha', '', ['enviado' => $enviado]);

            return $enviado ? 'Link de senha enviado.' : 'Limite de links atingido. Tente novamente mais tarde.';
        }

        $motivo = AdminPedidosFicha::mascarar($dados['motivo']);
        DB::transaction(function () use ($admin, $cliente, $acao, $dados, $motivo) {
            $alvo = User::where('origem_cadastro', CompradorFicha::ORIGEM)->lockForUpdate()->findOrFail($cliente->id);
            $this->exigirAcao($admin, $alvo, $acao);

            match ($acao) {
                'credito' => $this->auditoria->creditar($admin, $alvo, (float) $dados['valor'], $motivo),
                'bloquear' => $this->auditoria->bloquear($admin, $alvo, $motivo),
                'desbloquear' => $this->auditoria->desbloquear($admin, $alvo, $motivo),
                'liberar-localizacao' => $this->auditoria->definirFontesSensiveis($admin, $alvo,
                    array_merge(array_keys(FonteSensivel::mapaDe($alvo)), self::LOCALIZACAO), $motivo),
                'retirar-localizacao' => $this->auditoria->definirFontesSensiveis($admin, $alvo,
                    array_values(array_diff(array_keys(FonteSensivel::mapaDe($alvo)), self::LOCALIZACAO)), $motivo),
                'nota' => $this->auditoria->registrar($admin, $alvo, 'ficha_cliente_nota', $motivo),
            };
        });

        return match ($acao) {
            'credito' => 'Crédito adicionado ao saldo.',
            'bloquear' => 'Acesso do cliente bloqueado.',
            'desbloquear' => 'Acesso do cliente desbloqueado.',
            'liberar-localizacao' => 'Cliente liberado para localizar pessoas.',
            'retirar-localizacao' => 'Liberação de localizar pessoas retirada.',
            'nota' => 'Nota registrada.',
        };
    }

    private function exigirAcao(User $admin, User $cliente, string $acao): void
    {
        if (! isset($this->acoes($admin, $cliente)[$acao])) {
            throw ValidationException::withMessages(['acao' => 'Esta ação não está disponível para este cliente.']);
        }
    }

    public static function nome(User $cliente): string
    {
        return trim($cliente->name.' '.$cliente->sobrenome) ?: $cliente->email;
    }

    public static function origem(User $cliente): string
    {
        $origem = (array) $cliente->origem_utm;
        $utms = array_filter(
            array_map(fn ($chave) => is_string($origem[$chave] ?? null) ? trim($origem[$chave]) : '', ['utm_source', 'utm_medium', 'utm_campaign']),
            fn (string $parte) => $parte !== '',
        );

        return $utms !== []
            ? AdminPedidosFicha::mascarar(implode(' / ', $utms))
            : (($origem['cadastro'] ?? null) === CompradorFicha::CADASTRO_GOOGLE ? 'Google (login)' : '-');
    }
}
