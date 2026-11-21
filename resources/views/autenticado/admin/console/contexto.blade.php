<div class="ac-split-title"><span class="ac-note">{{ $contexto['tipo'] === 'conta' ? 'Conta selecionada' : 'Pessoa selecionada' }}</span><button data-admin-button="icon" class="ac-btn ac-close" data-ac-close aria-label="Fechar contexto">×</button></div>
<button data-admin-button="secondary" class="ac-btn ac-mobile-back" data-ac-close>← Voltar à lista</button>
<h2 tabindex="-1" data-ac-focus>{{ $contexto['titulo'] }}</h2>
@if($contexto['tipo'] === 'conta')
<p class="ac-note">Responsável: {{ $contexto['titular']->name }} {{ $contexto['titular']->sobrenome }}</p>
@endif
@php($identificacao = $contexto['tipo'] === 'conta' ? $contexto['titular'] : $contexto['pessoa'])
<section class="ac-detail-section"><h3>{{ $contexto['tipo'] === 'conta' ? 'Contato e identificação do responsável' : 'Contato e identificação' }}</h3>
<dl class="ac-contact">
    <dt>E-mail</dt><dd style="overflow-wrap: anywhere">{{ $identificacao->email ?: 'Não informado' }}</dd>
    <dt>Telefone</dt><dd>{{ $identificacao->telefone ? \App\Support\TelefoneBr::formatar($identificacao->telefone) : 'Não informado' }}</dd>
    <dt>CPF</dt><dd>{{ $identificacao->cpf ? \App\Support\Documento::formatar($identificacao->cpf) : 'Não informado' }}</dd>
    <dt>Cadastro da pessoa</dt><dd>{{ $identificacao->created_at ? \App\Support\HoraBr::de($identificacao->created_at) : 'Não informado' }}</dd>
</dl></section>
@if($contexto['tipo'] === 'conta')
<section class="ac-detail-section"><h3>Plano e saldo</h3><dl><dt>Plano efetivo</dt><dd>{{ $contexto['plano'] }}</dd><dt>Saldo da conta</dt><dd>{{ $contexto['saldo'] === null ? 'Conta interna · fora dos indicadores' : \App\Support\Dinheiro::brl($contexto['saldo']) }}</dd></dl></section>
<section class="ac-detail-section"><h3>Uso nos últimos 30 dias</h3><dl class="ac-usage"><div><dt>Consultas e verificações</dt><dd>{{ $contexto['pedidos'] + $contexto['varreduras'] }}</dd></div><div><dt>Débitos do saldo</dt><dd>{{ \App\Support\Dinheiro::brl($contexto['consumo']) }}</dd></div></dl></section>
@include('autenticado.admin.console.uso', ['uso' => $contexto['uso']])
<p class="ac-note">Uso em 30 dias, incluindo registros gratuitos. Itens criados ou pedidos não são somados às consultas e verificações.</p>
<section class="ac-detail-section"><h3>Equipe · {{ $contexto['pessoas']->count() }}</h3>
<ul>@foreach($contexto['pessoas'] as $p)<li><a class="ac-link" href="/app/admin/usuarios?aba=pessoas&pessoa={{ $p['id'] }}" data-link>{{ $p['nome'] }}</a> <small>{{ $p['papel'] }}</small></li>@endforeach</ul>
<p class="ac-note">Titular e membros utilizam o saldo da conta. {{ $contexto['assentos'] }} assentos ocupados, incluindo convites pendentes; {{ $contexto['inclusos'] }} inclusos.</p></section>

@else
<dl><dt>Vínculo atual</dt><dd>{{ $contexto['vinculo']?->account?->nome ?? 'Sem vínculo' }} · {{ $contexto['vinculo']?->papel ?? 'Sem papel' }}</dd><dt>Conta própria</dt><dd>{{ $contexto['propria']?->nome ?? 'Não possui' }}</dd><dt>Débitos atribuídos a esta pessoa em 30 dias</dt><dd>{{ \App\Support\Dinheiro::brl($contexto['consumo']) }}</dd></dl>
<p class="ac-note">Autoria registrada no movimento. Histórico sem autor não é atribuído por suposição. O saldo pertence à conta.</p>
@endif
<dl><dt>Última atividade registrada</dt><dd>{{ $contexto['ultima'] ? \App\Support\HoraBr::de($contexto['ultima']) : 'Sem atividade registrada' }}</dd></dl>
<div class="ac-actions"><a data-admin-button="primary" class="ac-btn ac-primary" href="{{ $contexto['ficha'] }}" data-link>Abrir ficha completa</a><a data-admin-button="secondary" class="ac-btn" href="{{ $contexto['trilha'] }}" data-link>{{ $contexto['tipo'] === 'conta' ? 'Ver trilha da conta' : 'Ver trilha da pessoa' }}</a></div>
