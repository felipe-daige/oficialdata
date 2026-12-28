@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Planos e Preços'])

@section('acao')
    <a class="odBotao principal principalEmbaixo" id="add" href="{{ route('app.planos') }}">Assinatura</a>
@endsection

@section('resumo')
    Plano atual <b>{{ $plano }}</b>
@endsection

@section('painel')
    <div class="studioPlans">
        @foreach($ofertas as $oferta)
            <article @if($oferta['is_atual']) aria-current="true" @endif>
                <h2>{{ $oferta['nome'] }}</h2>
                <p><b>@brl($oferta['preco_mes'])</b> / mês</p>
                <ul>
                    @foreach($oferta['resumo'] as $beneficio)
                        <li>{{ str_replace(' · ', ', ', $beneficio) }}</li>
                    @endforeach
                </ul>
                <a class="odBotao" href="{{ route('app.planos') }}">{{ $oferta['is_atual'] ? 'Gerenciar Plano' : 'Ver Condições' }}</a>
            </article>
        @endforeach
    </div>
@endsection
