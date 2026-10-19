<div class="ac-split-title"><span class="ac-note">{{ $contexto['tipo'] === 'conta' ? 'Conta selecionada' : 'Pessoa selecionada' }}</span><button data-admin-button="icon" class="ac-btn ac-close" data-ac-close aria-label="Fechar contexto">×</button></div>
<button data-admin-button="secondary" class="ac-btn ac-mobile-back" data-ac-close>← Voltar à lista</button>
<h2 tabindex="-1" data-ac-focus>{{ $contexto['titulo'] }}</h2>
@if($contexto['tipo'] === 'conta')
<p class="ac-note">Responsável: {{ $contexto['titular']->name }} {{ $contexto['titular']->sobrenome }}</p>
<dl><dt>Plano efetivo</dt><dd>{{ $contexto['plano'] }}</dd><dt>Saldo da conta</dt><dd>{{ $contexto['saldo'] === null ? 'Conta interna · fora dos indicadores' : \App\Support\Dinheiro::brl($contexto['saldo']) }}</dd></dl>
<h3>Pessoas da conta · {{ $contexto['pessoas']->count() }}</h3>
<ul>@foreach($contexto['pessoas'] as $p)<li><a class="ac-link" href="/app/admin/usuarios?aba=pessoas&pessoa={{ $p['id'] }}" data-link>{{ $p['nome'] }}</a> <small>{{ $p['papel'] }}</small></li>@endforeach</ul>
<p class="ac-note">Titular e membros utilizam o saldo da conta. {{ $contexto['assentos'] }} assentos ocupados, incluindo convites pendentes; {{ $contexto['inclusos'] }} inclusos.</p>
<dl><dt>Pedidos de consulta em 30 dias</dt><dd>{{ $contexto['pedidos'] }}</dd><dt>Débitos do saldo em 30 dias</dt><dd>{{ \App\Support\Dinheiro::brl($contexto['consumo']) }}</dd></dl>
@else
<p>{{ $contexto['pessoa']->email }}</p>
<dl><dt>Vínculo atual</dt><dd>{{ $contexto['vinculo']?->account?->nome ?? 'Sem vínculo' }} · {{ $contexto['vinculo']?->papel ?? 'Sem papel' }}</dd><dt>Conta própria</dt><dd>{{ $contexto['propria']?->nome ?? 'Não possui' }}</dd><dt>Débitos atribuídos a esta pessoa em 30 dias</dt><dd>{{ \App\Support\Dinheiro::brl($contexto['consumo']) }}</dd></dl>
<p class="ac-note">Autoria registrada no movimento. Histórico sem autor não é atribuído por suposição. O saldo pertence à conta.</p>
@endif
<dl><dt>Última atividade registrada</dt><dd>{{ $contexto['ultima'] ? \App\Support\HoraBr::de($contexto['ultima']) : 'Sem atividade registrada' }}</dd></dl>
<div class="ac-actions"><a data-admin-button="primary" class="ac-btn ac-primary" href="{{ $contexto['ficha'] }}" data-link>Abrir ficha completa</a><a data-admin-button="secondary" class="ac-btn" href="{{ $contexto['trilha'] }}" data-link>{{ $contexto['tipo'] === 'conta' ? 'Ver trilha da conta' : 'Ver trilha da pessoa' }}</a></div>
