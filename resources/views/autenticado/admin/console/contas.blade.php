<div class="min-h-screen bg-gray-100"><div class="admin-page ac w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8" data-ac-page>
<header class="ac-header" data-admin-intro><div><h1 class="sr-only" data-admin-title>Contas e pessoas</h1></div><a data-admin-button="secondary" class="ac-btn" href="/app/admin/usuarios/novo" data-link>Cadastrar pessoa</a></header>
<div class="ac-stats"><div class="ac-card"><strong>{{ $resumo['contas'] }}</strong> contas</div><div class="ac-card"><strong>{{ $resumo['pessoas'] }}</strong> pessoas</div><div class="ac-card"><strong>{{ $resumo['equipes'] }}</strong> contas com equipe</div></div>
@include('autenticado.admin.partials.nav', ['tab' => $aba === 'pessoas' ? 'pessoas' : 'usuarios'])
<div class="ac-grid" data-ac-grid data-selected="{{ $contexto ? 'true' : 'false' }}"><section class="ac-card ac-list" aria-label="Lista de {{ $aba }}">
<form class="ac-filter" method="get"><input type="hidden" name="aba" value="{{ $aba }}"><label>Buscar<input name="q" value="{{ $q }}" placeholder="Nome, responsável ou documento"></label><label>Ordenação<select name="ordenar">@foreach(['created_at'=>'Mais recentes', 'nome'=>'Nome', 'credits'=>'Saldo'] as $k=>$r)<option value="{{ $k }}" @selected($ordenar===$k)>{{ $r }}</option>@endforeach</select></label><label>Estado<select name="status"><option value="">Todos</option><option value="ativa" @selected(request('status')==='ativa')>Ativa</option><option value="bloqueada" @selected(request('status')==='bloqueada')>Bloqueada</option></select></label><label>Plano contratado<select name="plano"><option value="">Todos</option>@foreach($planos as $p)<option value="{{ $p->id }}" @selected(request('plano')==$p->id)>{{ $p->nome }}</option>@endforeach</select></label><button data-admin-button="secondary" class="ac-btn" type="submit">Filtrar</button></form>
<table class="ac-table ac-accounts-table"><thead><tr><th>{{ $aba === 'contas' ? 'Conta / responsável' : 'Pessoa / vínculo' }}</th><th>Pessoas</th><th>Plano</th><th>Saldo</th></tr></thead><tbody>
@if($aba === 'contas')
@forelse($contas as $c)<tr><td><a class="ac-link" data-ac-select="conta" data-id="{{ $c->id }}" href="{{ request()->fullUrlWithQuery(['conta'=>$c->id, 'pessoa'=>null]) }}">{{ $c->nome }}</a><small>{{ $c->owner->name }} {{ $c->owner->sobrenome }} · responsável</small><small>{{ $c->owner->bloqueado_em ? 'Bloqueada' : 'Ativa' }}</small><small>Sensíveis {{ count($c->fontes_sensiveis_liberadas ?? []) ?: '—' }}</small></td><td data-label="Pessoas">{{ max(1,$c->members_count) }}</td><td data-label="Plano">{{ $c->plano_console }}</td><td data-label="Saldo">{{ $c->owner->is_admin ? 'Conta interna' : \App\Support\Dinheiro::brl($c->owner->credits) }}</td></tr>@empty<tr><td colspan="4" class="ac-empty">Nenhuma conta encontrada.</td></tr>@endforelse
@php($pagina=$contas)
@else
@forelse($usuarios as $u)<tr><td><a class="ac-link" data-ac-select="pessoa" data-id="{{ $u->id }}" href="{{ request()->fullUrlWithQuery(['pessoa'=>$u->id, 'conta'=>null]) }}">{{ $u->name }} {{ $u->sobrenome }}</a><small>{{ $u->email }}</small><small>{{ filled($u->telefone) ? \App\Support\TelefoneBr::formatar($u->telefone) : 'Sem telefone' }}</small>
@if($u->created_at)
@php($criadaEm = \Carbon\CarbonImmutable::parse($u->created_at, 'UTC')->locale('pt_BR'))
<small><time datetime="{{ $criadaEm->toIso8601String() }}">Conta criada {{ $criadaEm->diffForHumans() }}</time></small>
<small>{{ \App\Support\HoraBr::de($criadaEm, 'd/m/Y H:i') }}</small>
@endif
@if($u->bloqueado_em)<small class="ac-bloqueada">Bloqueada desde {{ \App\Support\HoraBr::de($u->bloqueado_em, 'd/m/Y') }}</small>@else<small>Ativa</small>@endif @if($u->conta_owner_bloqueado_em && (int) $u->conta_owner_id !== (int) $u->id)<small class="ac-bloqueada">Responsável da conta bloqueado</small>@endif<small>Sensíveis {{ (int) $u->sensiveis_liberadas ?: '—' }}</small><small>{{ $u->conta_papel ?? 'Sem vínculo' }} · {{ $u->conta_owner_nome ?? 'Sem responsável' }}</small></td><td data-label="Pessoas">—</td><td data-label="Plano">{{ $u->plano_da_conta ?? 'Sem plano' }}</td><td data-label="Saldo">
@if($u->is_admin || ($u->conta_owner_is_admin ?? false))
Conta interna
@else
{{ \App\Support\Dinheiro::brl($u->conta_owner_credits ?? $u->credits) }}
@if($u->conta_owner_id && (int) $u->conta_owner_id !== (int) $u->id)<small>Compartilhado com a conta</small>@endif
@endif
</td></tr>@empty<tr><td colspan="4" class="ac-empty">Nenhuma pessoa encontrada.</td></tr>@endforelse
@php($pagina=$usuarios)
@endif
</tbody></table>
<div class="ac-pagination"><span>{{ $pagina->total() }} {{ $aba }}</span>@if($pagina->previousPageUrl())<a data-admin-button="secondary" class="ac-btn" href="{{ $pagina->appends(request()->except('page'))->previousPageUrl() }}" data-link>Anterior</a>@endif<span>Página {{ $pagina->currentPage() }}</span>@if($pagina->hasMorePages())<a data-admin-button="secondary" class="ac-btn" href="{{ $pagina->appends(request()->except('page'))->nextPageUrl() }}" data-link>Próxima</a>@endif</div>
<p class="ac-note">Selecione uma linha para ver os detalhes.</p></section>
<aside class="ac-card ac-context" data-ac-context aria-label="Contexto selecionado" @if(!$contexto) hidden @endif>@if($contexto)@include('autenticado.admin.console.contexto')@endif</aside>
</div></div></div>
