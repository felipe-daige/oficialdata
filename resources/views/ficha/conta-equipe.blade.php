@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    $nome = fn ($u) => trim(($u?->name ?? '').' '.($u?->sobrenome ?? '')) ?: ($u?->email ?? '');
    $data = fn ($d) => $d?->timezone('America/Sao_Paulo')->format('d/m/Y');
    $livres = $equipe['assentos'] - $equipe['usados'];
    $dono = $equipe['membros']->first(fn ($m) => $m->isOwner())?->user;
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <div class="fi-conta__topo">
                <h1>Equipe</h1>
                <form method="POST" action="{{ MarcaFicha::url('/sair') }}">@csrf<button class="fi-link fi-conta__sair" type="submit">Sair</button></form>
            </div>
            <p class="fi-produto__pergunta">{{ auth()->user()->email }}</p>
            @include('ficha.partials.abas-conta', ['aba' => 'equipe'])
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            @if (session('status'))<p class="fi-form__aviso" role="status">{{ session('status') }}</p>@endif

            @if ($equipe['assentos'] > 1 || $equipe['membros']->count() > 1)
                <p class="fi-equipe__vagas"><strong>{{ $equipe['usados'] }} de {{ $equipe['assentos'] }} usuários</strong> do plano em uso.</p>
                <p class="fi-form__ajuda">Todos da equipe pedem relatórios com o crédito e o saldo da conta e veem os pedidos uns dos outros.</p>
            @endif

            <ul class="fi-equipe">
                @foreach ($equipe['membros'] as $m)
                    <li>
                        <span class="fi-equipe__quem"><strong>{{ $nome($m->user) }}</strong><span>{{ $m->user?->email }}</span></span>
                        <span class="fi-equipe__papel">{{ $m->isOwner() ? 'Dono da conta' : 'Desde '.$data($m->entrou_em) }}</span>
                        @if ($equipe['dono'] && ! $m->isOwner())
                            <form method="POST" action="{{ MarcaFicha::url('/conta/equipe/membros/'.$m->id.'/remover') }}">
                                @csrf
                                <button class="fi-botao fi-botao--discreto" type="submit" aria-label="Remover {{ $nome($m->user) }} da equipe">Remover</button>
                            </form>
                        @endif
                    </li>
                @endforeach
                @foreach ($equipe['convites'] as $c)
                    <li>
                        <span class="fi-equipe__quem"><strong>{{ $c->email }}</strong><span>Convite enviado, vale até {{ $data($c->expira_em) }}</span></span>
                        <span class="fi-equipe__papel">Aguardando</span>
                        @if ($equipe['dono'])
                            <form method="POST" action="{{ MarcaFicha::url('/conta/equipe/convites/'.$c->id.'/cancelar') }}">
                                @csrf
                                <button class="fi-botao fi-botao--discreto" type="submit" aria-label="Cancelar o convite de {{ $c->email }}">Cancelar</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if (! $equipe['dono'])
                <p>Quem convida e remove pessoas é o dono da conta, {{ $nome($dono) }} ({{ $dono?->email }}).</p>
            @elseif ($livres <= 0 && $equipe['membros']->count() > 1)
                <p>Os usuários do plano estão em uso. Remova alguém ou <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">troque de plano</a>.</p>
            @elseif ($equipe['assentos'] <= 1)
                <p>Seu plano tem 1 usuário, você.
                    @if ($planosComEquipe->isNotEmpty())
                        Para pôr a equipe: {{ $planosComEquipe->map(fn ($p) => $p['nome'].' com '.$p['assentos'].' usuários')->join(', ', ' ou ') }}.
                    @endif
                    <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">Ver os planos</a></p>
            @elseif ($livres <= 0)
                <p>Os usuários do plano estão em uso. Remova alguém ou <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">troque de plano</a>.</p>
            @else
                <form class="fi-form fi-equipe__convite" method="POST" action="{{ MarcaFicha::url('/conta/equipe/convidar') }}">
                    @csrf
                    <label>E-mail de quem vai entrar<input type="email" name="email" value="{{ old('email') }}" autocomplete="off" required></label>
                    @error('email')<p class="fi-form__erro" role="alert">{{ $message }}</p>@enderror
                    <button class="fi-botao" type="submit">Enviar convite</button>
                    <p class="fi-form__ajuda">A pessoa recebe um link, cria a senha e entra. O convite vale por {{ \App\Services\Ficha\EquipeFicha::DIAS_CONVITE }} dias e ocupa um usuário até ser aceito ou cancelado.</p>
                </form>
            @endif
        </div>
    </section>
@endsection
