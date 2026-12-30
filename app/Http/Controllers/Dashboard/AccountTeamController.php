<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\RespondeAjax;
use App\Http\Controllers\Concerns\SetsDownloadToken;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AccountActivityLog;
use App\Models\AccountInvitation;
use App\Models\AccountMember;
use App\Models\SaldoTransacao;
use App\Models\User;
use App\Notifications\AccountInvitationNotification;
use App\Services\Accounts\AccountService;
use App\Services\Accounts\CotaMembroService;
use App\Support\AccountContext;
use App\Support\TrilhaConta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class AccountTeamController extends Controller
{
    use RespondeAjax;
    use SetsDownloadToken;

    /** Dias de trilha exibidos por padrão nas telas de equipe. */
    private const JANELA_PADRAO_DIAS = 30;

    public function __construct(
        private AccountService $accounts,
        private CotaMembroService $cotas = new CotaMembroService,
        private \App\Services\Subscription\AddonService $addons = new \App\Services\Subscription\AddonService,
    ) {}

    /** Números do add-on de assento pra tela/modal (preço, extras atuais, pró-rata, saldo). */
    private function assentoAddonInfo(AccountContext $context, Account $account): array
    {
        // Só o dono compra add-on — sem ownership não vale consultar assinatura/saldo.
        if (! $context->isOwner()) {
            return ['is_owner' => false, 'tem_assinatura' => false, 'extras' => 0, 'preco_mensal' => 0.0, 'fracao' => 1.0, 'saldo' => 0.0];
        }

        $owner = $account->owner;
        $sub = $owner->subscription()
            ->where('status', \App\Models\AccountSubscription::STATUS_ATIVA)
            ->first();

        return [
            'is_owner' => true,
            'tem_assinatura' => (bool) $sub,
            'extras' => $sub ? (int) $sub->assentos_extras : 0,
            'preco_mensal' => $this->addons->precoAssentoReais($owner),
            'fracao' => $sub ? $this->addons->fracaoRestante($sub) : 1.0,
            'saldo' => app(\App\Services\SaldoService::class)->getBalance($owner),
        ];
    }

    /**
     * Contratar/reduzir assentos extras (add-on recorrente cobrado do saldo). Owner-only:
     * é uma ação de cobrança. Sucesso → redireciona pra billing (/app/saldo, débito visível).
     */
    public function assentos(Request $request)
    {
        $context = app(AccountContext::class);
        abort_unless($context->isOwner(), 403);

        $data = $request->validate([
            'assentos_extras' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        try {
            $this->addons->definirAssentosExtras($context->owner(), (int) $data['assentos_extras']);
        } catch (RuntimeException $e) {
            return redirect()->route('app.equipe.index')->withErrors(['assentos_extras' => $e->getMessage()]);
        }

        return redirect()->route('app.saldo')->with('status', 'Assentos atualizados. O ajuste aparece no histórico de saldo.');
    }

    public function index(Request $request)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $account = $context->account();
        $estudio = $request->boolean('estudio');
        if ($estudio) {
            app(EstudioController::class)->conta();
        }
        $members = $account->members()
            ->when($estudio, fn ($q) => $q->select(['id', 'user_id', 'papel']))
            ->with($estudio ? 'user:id,name,sobrenome,email' : 'user')
            ->orderBy('id')->get();
        $invitations = $account->invitations()
            ->when($estudio, fn ($q) => $q->select(['id', 'email', 'papel', 'expira_em']))
            ->whereNull('aceito_em')
            ->whereNull('revogado_em')
            ->where('expira_em', '>', now())
            ->latest()
            ->get();

        $roles = $this->availableRoles($context);
        if ($estudio) {
            return response()->view('autenticado.investigacao.equipe', [
                'members' => $members,
                'invitations' => $invitations,
                'roles' => ['owner' => 'Titular', 'admin' => 'Gestor', 'operador' => 'Operador', 'leitura' => 'Só Leitura'],
                'papeis' => array_keys($roles),
                'padroes' => collect(array_keys($roles))->mapWithKeys(fn ($role) => [$role => AccountMember::permissoesPadrao($role)])->all(),
                'vagas' => ['usadas' => $this->accounts->seatsUsed($account), 'total' => $this->accounts->seatsIncluded($account)],
            ])->header('Cache-Control', 'private, no-store');
        }

        $data = [
            'account' => $account,
            'members' => $members,
            'invitations' => $invitations,
            'seatsIncluded' => $this->accounts->seatsIncluded($account),
            'seatsUsed' => $this->accounts->seatsUsed($account),
            'assentoAddon' => $this->assentoAddonInfo($context, $account),
            'roles' => $roles,
            'rolePresets' => collect(array_keys($roles))
                ->mapWithKeys(fn (string $role) => [$role => AccountMember::permissoesPadrao($role)])
                ->all(),
            'modules' => $this->moduleLabels(),
            'context' => $context,
            // Retrato de USO por pessoa (cota, gasto e última atividade) e a fatia recente da
            // trilha. É o que transforma a tela de "lista de logins" em painel de equipe.
            'usoPorMembro' => $this->usoPorMembro($members, $account->id),
            'caixaDaConta' => app(\App\Services\SaldoService::class)->getBalance($context->owner()),
            'trilhaRecente' => AccountActivityLog::daConta($account->id)
                ->with('ator')
                ->latest('created_at')
                ->limit(8)
                ->get(),
            'janelaDias' => self::JANELA_PADRAO_DIAS,
        ];

        $view = 'autenticado.equipe.index';
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    /** O Estúdio pede JSON e atualiza a gaveta; a tela antiga volta com o aviso. */
    private function feito(Request $request, string $mensagem)
    {
        return $request->expectsJson() ? response()->json(['mensagem' => $mensagem]) : back()->with('status', $mensagem);
    }

    /** @param array<string, string> $erros */
    private function recusado(Request $request, array $erros)
    {
        return $request->expectsJson() ? throw \Illuminate\Validation\ValidationException::withMessages($erros) : back()->withErrors($erros);
    }

    /** Uma pessoa da equipe na gaveta do Estúdio: papel, acesso, limite e atividade dos últimos 30 dias. */
    private function pessoaDoEstudio(AccountContext $context, AccountMember $membership, $eventos, bool $podeGerenciar)
    {
        app(EstudioController::class)->conta();

        return response()->json([
            'id' => $membership->id, 'usuario' => $membership->user_id,
            'nome' => trim($membership->user->name.' '.$membership->user->sobrenome), 'email' => $membership->user->email,
            'papel' => $membership->papel, 'eu' => $membership->user_id === $context->actor()->id,
            'permissoes' => collect(AccountMember::MODULOS)->mapWithKeys(fn ($m) => [$m => $membership->permits($m)]),
            'pode_gerir' => $podeGerenciar,
            'limite' => $context->isOwner() && ! $membership->isOwner() ? $this->cotas->resumo($membership) : null,
            'atividade' => [
                'itens' => $eventos->map(fn ($e) => [
                    'verbo' => TrilhaConta::verbo($e->acao), 'objeto' => TrilhaConta::objeto($e), 'grupo' => TrilhaConta::grupo($e->acao),
                    'valor' => TrilhaConta::valor($e), 'credito' => $e->acao === TrilhaConta::CREDITO, 'quando' => $e->created_at?->toIso8601String(),
                ])->values(),
                'pagina' => $eventos->currentPage(), 'paginas' => $eventos->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function invite(Request $request)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $data = $this->validateMemberData($request, $context, invite: true);
        $email = mb_strtolower(trim($data['email']));
        $account = $context->account();

        $existingUser = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($existingUser?->accountMembership()->exists()) {
            return $this->recusado($request, ['email' => 'Este e-mail já pertence a uma conta OficialData.']);
        }

        if ($account->members()->whereHas('user', fn ($q) => $q->whereRaw('lower(email) = ?', [$email]))->exists()) {
            return $this->recusado($request, ['email' => 'Esta pessoa já faz parte da equipe.']);
        }

        $rawToken = Str::random(64);
        $permissions = $this->normalizedPermissions($data['papel'], $data['permissoes'] ?? []);

        try {
            DB::transaction(function () use ($account, $context, $email, $data, $permissions, $rawToken, $request) {
                // Serializa convites/aceites da conta para não ultrapassar os assentos em
                // requisições concorrentes. Um reenvio substitui o convite anterior sem
                // consumir um segundo assento.
                $lockedAccount = Account::lockForUpdate()->findOrFail($account->id);
                $this->accounts->revokePendingInvitationsForEmail($lockedAccount, $email);
                $this->accounts->assertHasSeat($lockedAccount);

                $invitation = AccountInvitation::create([
                    'account_id' => $lockedAccount->id,
                    'email' => $email,
                    'papel' => $data['papel'],
                    'permissoes' => $permissions,
                    'token_hash' => hash('sha256', $rawToken),
                    'convidado_por' => $context->actor()->id,
                    'expira_em' => now()->addDays(7),
                ]);

                $this->accounts->log($lockedAccount, $context->actor(), 'convite_criado', $invitation, [
                    'email' => $email,
                    'papel' => $data['papel'],
                ], $request->ip());
            });
        } catch (RuntimeException $e) {
            return $this->recusado($request, ['email' => $e->getMessage()]);
        }

        Notification::route('mail', $email)->notify(
            new AccountInvitationNotification($account, $context->actor(), $rawToken)
        );

        return $this->feito($request, 'Convite enviado para '.$email.'.');
    }

    public function update(Request $request, int $member)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $membership = $context->account()->members()->with('user')->findOrFail($member);
        abort_if($membership->isOwner(), 422, 'O papel do dono não pode ser alterado.');
        abort_if($membership->user_id === $context->actor()->id, 422, 'Você não pode alterar seu próprio papel.');
        abort_if(! $context->isOwner() && $membership->papel === AccountMember::PAPEL_ADMIN, 403);

        $data = $this->validateMemberData($request, $context);
        $membership->update([
            'papel' => $data['papel'],
            'permissoes' => $this->normalizedPermissions($data['papel'], $data['permissoes'] ?? []),
        ]);

        $this->accounts->log($context->account(), $context->actor(), 'membro_atualizado', $membership, [
            'papel' => $data['papel'],
        ], $request->ip());

        return $this->feito($request, 'Permissões de '.$membership->user->name.' atualizadas.');
    }

    public function remove(Request $request, int $member)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $membership = $context->account()->members()->with('user')->findOrFail($member);
        abort_if($membership->isOwner(), 422, 'O dono não pode ser removido da conta.');
        abort_if($membership->user_id === $context->actor()->id, 422, 'Você não pode remover seu próprio acesso.');
        abort_if(! $context->isOwner() && $membership->papel === AccountMember::PAPEL_ADMIN, 403);

        $name = $membership->user->name;
        $this->accounts->log($context->account(), $context->actor(), 'membro_removido', $membership, [
            'user_id' => $membership->user_id,
        ], $request->ip());
        $membership->delete();

        return $this->feito($request, $name.' foi removido da conta.');
    }

    public function revokeInvitation(Request $request, int $invitation)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $invite = $context->account()->invitations()->findOrFail($invitation);
        $invite->update(['revogado_em' => now()]);
        $this->accounts->log($context->account(), $context->actor(), 'convite_revogado', $invite, [
            'email' => $invite->email,
        ], $request->ip());

        return $this->feito($request, 'Convite revogado.');
    }

    /**
     * Trilha da conta inteira, filtrável por pessoa, tipo de evento e janela.
     *
     * Fica sob `/app/perfil/equipe/atividade` (rota pessoal — ver routes/web.php) e é gateada
     * por `canManageTeam()`: quem não gere a equipe não audita a equipe.
     */
    public function atividade(Request $request)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $account = $context->account();
        $filtros = $this->filtrosDaTrilha($request);

        $membros = $account->members()->with('user')->orderBy('id')->get();

        $eventos = AccountActivityLog::daConta($account->id)
            ->doAtor($filtros['membro'])
            ->doGrupo($filtros['grupo'])
            ->desde($filtros['desde'])
            ->with('ator')
            ->latest('created_at')
            ->paginate(50)
            ->withQueryString();

        $data = [
            'account' => $account,
            'context' => $context,
            'membros' => $membros,
            'eventos' => $eventos,
            'filtros' => $filtros,
            'resumoGrupos' => $this->resumoPorGrupo($account->id, $filtros),
            'gastoJanela' => $filtros['membro'] !== null
                ? $this->gastoNaJanela($filtros['membro'], $filtros['desde'])
                : $this->gastoDaContaNaJanela($membros->pluck('user_id')->all(), $filtros['desde']),
            'negados' => $this->contarNegados($account->id, $filtros),
        ];

        $view = 'autenticado.equipe.atividade';
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    /** Ficha de uma pessoa: acesso, teto de gasto e a trilha dela. */
    public function membro(Request $request, int $member)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);

        $account = $context->account();
        $membership = $account->members()->with('user')->findOrFail($member);
        $filtros = $this->filtrosDaTrilha($request);

        $eventos = AccountActivityLog::daConta($account->id)
            ->doAtor($membership->user_id)
            ->doGrupo($filtros['grupo'])
            ->desde($filtros['desde'])
            ->with('ator')
            ->latest('created_at')
            ->paginate(40)
            ->withQueryString();

        $podeGerenciar = ! $membership->isOwner()
            && $membership->user_id !== $context->actor()->id
            && ($context->isOwner() || $membership->papel !== AccountMember::PAPEL_ADMIN);
        if ($request->boolean('estudio')) {
            return $this->pessoaDoEstudio($context, $membership, $eventos, $podeGerenciar);
        }

        $data = [
            'account' => $account,
            'context' => $context,
            'membership' => $membership,
            'eventos' => $eventos,
            'filtros' => $filtros,
            'cota' => $this->cotas->resumo($membership),
            'gastoJanela' => $this->gastoNaJanela($membership->user_id, $filtros['desde']),
            'negados' => $this->contarNegados($account->id, array_replace($filtros, ['membro' => $membership->user_id])),
            'caixaDaConta' => app(\App\Services\SaldoService::class)->getBalance($context->owner()),
            'roles' => $this->availableRoles($context),
            'rolePresets' => collect(array_keys($this->availableRoles($context)))
                ->mapWithKeys(fn (string $role) => [$role => AccountMember::permissoesPadrao($role)])
                ->all(),
            'modules' => $this->moduleLabels(),
            'podeGerenciar' => $podeGerenciar,
            // `array_replace` e não `+`: o operador de união preserva a chave da ESQUERDA, e
            // `membro` já existe em $filtros (null) — a contagem sairia da conta inteira.
            'resumoGrupos' => $this->resumoPorGrupo($account->id, array_replace($filtros, ['membro' => $membership->user_id])),
        ];

        $view = 'autenticado.equipe.membro';
        if ($this->isAjaxRequest($request)) {
            return response(view($view, $data)->render())->header('Content-Type', 'text/html');
        }

        return view('autenticado.layouts.app', array_merge(['initialView' => $view], $data));
    }

    /**
     * Repassar / devolver / liberar o teto de gasto de um membro.
     *
     * Owner-only: é decisão de DINHEIRO, e cobrança pertence ao dono em toda a plataforma
     * (`EnforceAccountAccess::isBillingRoute`). Administrador gere acesso, não caixa — senão
     * um admin liberaria para si mesmo o saldo que o dono paga.
     */
    public function cota(Request $request, int $member)
    {
        $context = app(AccountContext::class);
        abort_unless($context->isOwner(), 403, 'Somente o dono da conta define teto de gasto.');

        $membership = $context->account()->members()->with('user')->findOrFail($member);
        abort_if($membership->isOwner(), 422, 'O dono não tem teto: o caixa é dele.');

        $data = $request->validate([
            'sem_teto' => ['nullable', 'boolean'],
            'cota_reais' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
        ]);

        $semTeto = (bool) ($data['sem_teto'] ?? false);
        $nova = $semTeto ? null : (float) ($data['cota_reais'] ?? 0);

        // Teto abaixo do que a pessoa JÁ gastou seria dívida retroativa: o dinheiro saiu, o
        // trabalho foi entregue. O piso é o consumo — reduzir daí para baixo é zerar o
        // disponível, e para isso existe o valor exato do consumido.
        if ($nova !== null) {
            $consumido = $this->cotas->consumido($membership);
            if ($nova < $consumido) {
                return $this->recusado($request, [
                    'cota_reais' => 'Esta pessoa já consumiu R$ '.number_format($consumido, 2, ',', '.')
                        .'. O teto não pode ficar abaixo disso, use este valor para zerar o disponível.',
                ]);
            }
        }

        $this->cotas->definir($membership, $nova, $context->actor(), $request->ip());

        return $this->feito($request, $semTeto
            ? $membership->user->name.' volta a usar o caixa da conta sem teto.'
            : 'Teto de '.$membership->user->name.' definido em R$ '.number_format((float) $nova, 2, ',', '.').'.');
    }

    /**
     * Baixa a trilha filtrada em PDF, CSV ou XLSX.
     *
     * MESMA query da tela — os filtros vêm da query string, então o arquivo é exatamente o que
     * a pessoa está vendo, e não um recorte paralelo que precisaria ser explicado. Filtrar por
     * pessoa é `?membro=<user_id>`, o mesmo parâmetro do seletor.
     *
     * Os três formatos saem do MESMO `TrilhaExportBuilder`: um export de auditoria que muda de
     * conteúdo conforme a extensão é um export em que ninguém confia. O que o PDF corta são as
     * colunas técnicas e o volume (ver `TrilhaExportBuilder::pdf`), porque ele é a peça de
     * entrega — a planilha continua sendo o arquivo de trabalho.
     *
     * ⚠️ **O download entra na própria trilha.** O `RegistrarAtividadeConta` classifica pelo
     * `Content-Disposition`, então exportar a auditoria fica registrado na auditoria — que é o
     * comportamento certo: quem tira cópia do registro de todo mundo também responde por isso.
     */
    public function exportar(Request $request, string $formato)
    {
        $context = app(AccountContext::class);
        abort_unless($context->canManageTeam(), 403);
        abort_unless(in_array($formato, ['pdf', 'csv', 'xlsx'], true), 404);

        $account = $context->account();
        $filtros = $this->filtrosDaTrilha($request);

        $query = AccountActivityLog::daConta($account->id)
            ->doAtor($filtros['membro'])
            ->doGrupo($filtros['grupo'])
            ->desde($filtros['desde']);

        // O nome sai do MEMBERSHIP, não de `users` solto: `filtrosDaTrilha` já derrubou id de
        // fora da conta, e resolver por aqui mantém a garantia perto do uso.
        $pessoa = $filtros['membro'] === null
            ? null
            : $this->nomeDoMembro($filtros['membro']);

        $base = 'trilha-'.Str::slug($account->nome).'-'.$filtros['janela'].'d'
            .($pessoa !== null ? '-'.Str::slug($pessoa) : '')
            .'-'.now()->format('Ymd-Hi');

        $builder = new \App\Services\Accounts\Export\TrilhaExportBuilder;

        $resposta = match ($formato) {
            'csv' => $builder->csv($query, $base.'.csv'),
            'pdf' => $builder->pdf($query, $base.'.pdf', $account->nome, $filtros, $pessoa,
                trim($context->actor()->name.' '.$context->actor()->sobrenome)),
            default => $builder->xlsx($query, $base.'.xlsx', $account->nome, $filtros, $pessoa),
        };

        return $this->comTokenDownload($resposta, $request);
    }

    /**
     * Filtros compartilhados pelas duas telas de trilha. `janela` em dias porque a pergunta
     * real é "o que andou acontecendo", não "entre tais datas" — e um período aberto numa
     * tabela que cresce por página vista é varredura garantida.
     *
     * @return array{membro: int|null, grupo: string|null, janela: int, desde: \Illuminate\Support\Carbon}
     */
    private function filtrosDaTrilha(Request $request): array
    {
        $janela = (int) $request->query('janela', (string) self::JANELA_PADRAO_DIAS);
        if (! in_array($janela, [1, 7, 30, 90], true)) {
            $janela = self::JANELA_PADRAO_DIAS;
        }

        $grupo = $request->query('grupo');
        if (! is_string($grupo) || ! array_key_exists($grupo, TrilhaConta::GRUPOS)) {
            $grupo = null;
        }

        // ⚠️ `membro` é id de USUÁRIO vindo da query string, e precisa ser conferido contra a
        // conta AQUI, não só nas queries. As linhas da trilha já são escopadas por
        // `daConta()`, então id de fora devolve lista vazia — mas o nome dessa pessoa ia parar
        // no filename do export e no cabeçalho do PDF/XLSX, o que transforma o parâmetro num
        // oráculo de "que nome tem o usuário 731?" para qualquer admin de qualquer conta.
        // Id que não é da conta vira `null` (= toda a equipe), nunca 404: 404 confirmaria
        // quais ids existem, que é metade da mesma resposta.
        $membro = $request->query('membro');
        $membro = is_numeric($membro) ? (int) $membro : null;

        if ($membro !== null && ! $this->ehMembroDaConta($membro)) {
            $membro = null;
        }

        return [
            'membro' => $membro,
            'grupo' => $grupo,
            'janela' => $janela,
            'desde' => now()->subDays($janela)->startOfDay(),
        ];
    }

    /** O id de usuário pertence à conta em contexto? */
    private function ehMembroDaConta(int $userId): bool
    {
        return app(AccountContext::class)->account()
            ->members()
            ->where('user_id', $userId)
            ->exists();
    }

    /** Nome de exibição de um membro da conta (já validado por `ehMembroDaConta`). */
    private function nomeDoMembro(int $userId): ?string
    {
        $membership = app(AccountContext::class)->account()
            ->members()
            ->with('user')
            ->where('user_id', $userId)
            ->first();

        if ($membership?->user === null) {
            return null;
        }

        return trim($membership->user->name.' '.$membership->user->sobrenome) ?: null;
    }

    /**
     * Contagem por grupo na janela — alimenta os chips de filtro com o número ao lado. Uma
     * query só, agregada no banco: contar em PHP exigiria trazer a trilha inteira.
     *
     * @param  array{membro: int|null, grupo: string|null, janela: int, desde: \Illuminate\Support\Carbon}  $filtros
     * @return array<string, int>
     */
    private function resumoPorGrupo(int $accountId, array $filtros): array
    {
        $linhas = AccountActivityLog::daConta($accountId)
            ->doAtor($filtros['membro'])
            ->desde($filtros['desde'])
            ->selectRaw('acao, count(*) as total')
            ->groupBy('acao')
            ->pluck('total', 'acao');

        $resumo = array_fill_keys(array_keys(TrilhaConta::GRUPOS), 0);
        foreach ($linhas as $acao => $total) {
            $resumo[TrilhaConta::grupo((string) $acao)] += (int) $total;
        }

        return $resumo;
    }

    /**
     * Uso por pessoa para a lista da tela de equipe: teto, consumo, última vez que apareceu e
     * quanto queimou na janela padrão.
     *
     * Duas queries agregadas para a equipe inteira (trilha e ledger), nunca uma por membro —
     * a lista tem tantas linhas quantos assentos, e N+1 aqui vira N+1 em toda visita. O
     * `resumo()` da cota só toca o banco para quem TEM teto (ver `CotaMembroService::resumo`),
     * então no caso comum — ninguém com cota — o custo continua sendo as duas.
     *
     * @param  \Illuminate\Support\Collection<int, AccountMember>  $members
     * @return array<int, array<string, mixed>>
     */
    private function usoPorMembro($members, int $accountId): array
    {
        $ids = $members->pluck('user_id')->all();
        $desde = now()->subDays(self::JANELA_PADRAO_DIAS);

        $ultimas = AccountActivityLog::daConta($accountId)
            ->whereIn('actor_user_id', $ids)
            ->selectRaw('actor_user_id, max(created_at) as ultima, count(*) as eventos')
            ->groupBy('actor_user_id')
            ->get()
            ->keyBy('actor_user_id');

        $gastos = SaldoTransacao::whereIn('actor_user_id', $ids)
            ->where('created_at', '>=', $desde)
            ->selectRaw('actor_user_id, sum(amount) as total')
            ->groupBy('actor_user_id')
            ->pluck('total', 'actor_user_id');

        $uso = [];
        foreach ($members as $membership) {
            $linha = $ultimas->get($membership->user_id);
            $uso[$membership->id] = [
                'ultima' => $linha?->ultima ? \Illuminate\Support\Carbon::parse($linha->ultima) : null,
                'eventos' => (int) ($linha->eventos ?? 0),
                'gasto' => round(max(0, -1 * (float) ($gastos[$membership->user_id] ?? 0)), 2),
                'cota' => $membership->isOwner() ? null : $this->cotas->resumo($membership),
            ];
        }

        return $uso;
    }

    /**
     * 403 na janela — a métrica que diz "tem gente batendo em porta fechada", e que se resolve
     * liberando módulo em Equipe. Conta no BANCO, e não na página exibida: a lista é paginada,
     * e um número que muda ao virar a página não é métrica, é ruído.
     *
     * @param  array{membro: int|null, grupo: string|null, janela: int, desde: \Illuminate\Support\Carbon}  $filtros
     */
    private function contarNegados(int $accountId, array $filtros): int
    {
        return AccountActivityLog::daConta($accountId)
            ->doAtor($filtros['membro'])
            ->desde($filtros['desde'])
            ->where('acao', TrilhaConta::NEGADO)
            ->count();
    }

    /** @param list<int> $userIds */
    private function gastoDaContaNaJanela(array $userIds, \DateTimeInterface $desde): float
    {
        $total = SaldoTransacao::whereIn('actor_user_id', $userIds)
            ->where('created_at', '>=', $desde)
            ->sum('amount');

        return round(max(0, -1 * (float) $total), 2);
    }

    private function gastoNaJanela(int $userId, \DateTimeInterface $desde): float
    {
        $total = SaldoTransacao::where('actor_user_id', $userId)
            ->where('created_at', '>=', $desde)
            ->sum('amount');

        return round(max(0, -1 * (float) $total), 2);
    }

    private function validateMemberData(Request $request, AccountContext $context, bool $invite = false): array
    {
        $rules = [
            'papel' => ['required', Rule::in(array_keys($this->availableRoles($context)))],
            'permissoes' => ['nullable', 'array'],
            'permissoes.*' => ['nullable', 'boolean'],
        ];
        if ($invite) {
            $rules['email'] = ['required', 'email', 'max:255'];
        }

        return $request->validate($rules);
    }

    /** @return array<string,string> */
    private function availableRoles(AccountContext $context): array
    {
        $roles = [
            AccountMember::PAPEL_ADMIN => 'Administrador',
            AccountMember::PAPEL_OPERADOR => 'Operador',
            AccountMember::PAPEL_LEITURA => 'Somente leitura',
        ];

        if (! $context->isOwner()) {
            unset($roles[AccountMember::PAPEL_ADMIN]);
        }

        return $roles;
    }

    /** @param array<string,mixed> $input @return array<string,bool> */
    private function normalizedPermissions(string $role, array $input): array
    {
        if ($role === AccountMember::PAPEL_ADMIN) {
            return AccountMember::permissoesPadrao($role);
        }

        return collect(AccountMember::MODULOS)
            ->mapWithKeys(fn ($module) => [$module => (bool) ($input[$module] ?? false)])
            ->all();
    }

    /** @return array<string,string> */
    private function moduleLabels(): array
    {
        return [
            'painel' => 'Painel e alertas',
            'clientes' => 'Clientes e participantes',
            'documentos' => 'Arquivos',
            'consultas' => 'Consultas, score e monitoramento',
            'processos' => 'Processos, prazos e cálculos judiciais',
            'tarefas' => 'Tarefas e conversas da equipe',
        ];
    }
}
