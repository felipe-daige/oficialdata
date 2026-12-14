@extends('ficha.layout', ['area' => 'equipe'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $area = app(AreaFicha::class);
    $nome = fn ($u) => trim(($u?->name ?? '').' '.($u?->sobrenome ?? '')) ?: ($u?->email ?? '');
    $data = fn ($d) => $d?->timezone(AreaFicha::FUSO)->format('d/m/Y');
    $livres = $equipe['assentos'] - $equipe['usados'];
    $dono = $equipe['membros']->first(fn ($m) => $m->isOwner())?->user;
    $maior = max(1, collect($uso)->max('valor') ?? 0);
    $total = collect($uso)->sum('valor');
    $fichas = collect($uso)->sum('fichas');
    $mes = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][now(AreaFicha::FUSO)->month - 1];
@endphp

@section('conteudo')
    <div class="a-cab"><h1>Equipe</h1></div>
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif

    @if ($fichas > 0)
        <p class="a-frase">Em {{ $mes }}, {{ $equipe['membros']->count() > 1 ? 'a equipe pediu' : 'você pediu' }} {{ $fichas }} {{ $fichas === 1 ? 'ficha' : 'fichas' }}, {{ AreaFicha::brl($total) }}.</p>
    @endif

    <ul class="a-pessoas">
        @foreach ($equipe['membros'] as $m)
            @php $u = $uso[$m->user_id] ?? ['valor' => 0, 'fichas' => 0]; @endphp
            <li>
                <span class="a-inicial" aria-hidden="true">{{ $area->iniciais($m->user) }}</span>
                <span><strong>{{ $nome($m->user) }}</strong><span>{{ $m->user?->email }}, {{ $m->isOwner() ? 'dono da conta' : 'desde '.$data($m->entrou_em) }}</span></span>
                <span class="a-uso">
                    @if ($u['fichas'] > 0)
                        <span><strong>{{ AreaFicha::brl($u['valor']) }}</strong> em {{ $u['fichas'] }} {{ $u['fichas'] === 1 ? 'ficha' : 'fichas' }} neste mês</span>
                        <span class="a-barra a-barra--g" aria-hidden="true"><span style="width: {{ (int) round($u['valor'] / $maior * 100) }}%"></span></span>
                    @else
                        <span>Nenhuma ficha neste mês</span>
                    @endif
                </span>
                @if ($equipe['dono'] && ! $m->isOwner())
                    <form method="POST" action="{{ MarcaFicha::url('/app/equipe/membros/'.$m->id.'/remover') }}">@csrf<button class="a-link" type="submit" aria-label="Remover {{ $nome($m->user) }} da equipe">Remover</button></form>
                @else
                    <span></span>
                @endif
            </li>
        @endforeach
        @foreach ($equipe['convites'] as $c)
            <li data-espera="true">
                <span class="a-inicial" aria-hidden="true">?</span>
                <span><strong>{{ $c->email }}</strong><span>Convite enviado, vale até {{ $data($c->expira_em) }}</span></span>
                <span class="a-uso"><span>Ainda não entrou</span></span>
                @if ($equipe['dono'])
                    <form method="POST" action="{{ MarcaFicha::url('/app/equipe/convites/'.$c->id.'/cancelar') }}">@csrf<button class="a-link" type="submit" aria-label="Cancelar o convite de {{ $c->email }}">Cancelar</button></form>
                @else
                    <span></span>
                @endif
            </li>
        @endforeach
    </ul>

    @if (! $equipe['dono'])
        <div class="a-vagas"><div><h2>Quem convida é o dono da conta</h2><p>{{ $nome($dono) }} ({{ $dono?->email }}) convida e remove pessoas da equipe.</p></div></div>
    @elseif ($equipe['assentos'] <= 1)
        <div class="a-vagas">
            <div>
                <h2>Seu plano tem 1 usuário, você</h2>
                <p>@if ($planosComEquipe->isNotEmpty())Para pôr a equipe: {{ $planosComEquipe->map(fn ($p) => $p['nome'].' com '.$p['assentos'].' usuários')->join(', ', ' ou ') }}.@endif</p>
            </div>
            <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/planos') }}">Ver os planos</a>
        </div>
    @elseif ($livres <= 0)
        <div class="a-vagas">
            <div><h2>Os {{ $equipe['assentos'] }} usuários do plano estão em uso</h2><p>{{ $equipe['usados'] }} de {{ $equipe['assentos'] }} usuários, contando os convites. Para chamar mais gente, remova alguém ou troque de plano.</p></div>
            <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/planos') }}">Ver os planos</a>
        </div>
    @else
        <div class="a-vagas a-vagas--convite">
            <div>
                <h2>Chamar alguém</h2>
                <p><strong>{{ $equipe['usados'] }} de {{ $equipe['assentos'] }} usuários</strong> do plano em uso. A pessoa recebe um link, cria a senha e entra. O convite vale por {{ \App\Services\Ficha\EquipeFicha::DIAS_CONVITE }} dias e ocupa um usuário até ser aceito ou cancelado.</p>
                <form class="a-convidar" method="POST" action="{{ MarcaFicha::url('/app/equipe/convidar') }}">
                    @csrf
                    <label class="a-campo">E-mail de quem vai entrar<input type="email" name="email" data-mascara="email" value="{{ old('email') }}" autocomplete="off" required></label>
                    <button class="a-btn" type="submit">Enviar convite</button>
                </form>
                @error('email')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
            </div>
        </div>
    @endif
    <p class="a-fina">Todos da equipe pedem com o crédito e o saldo da conta e veem os pedidos uns dos outros.</p>
@endsection
