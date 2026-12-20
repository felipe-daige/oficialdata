@extends('autenticado.investigacao._painel-estudio', ['titulo' => 'Planos e preços', 'descricao' => 'Compare as mensalidades e o que cada plano inclui.'])

@section('acao')
    <a class="primary" id="add" href="{{ route('app.planos') }}">Assinatura</a>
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
                        <li>{{ $beneficio }}</li>
                    @endforeach
                </ul>
                <a class="secondary" href="{{ route('app.planos') }}">{{ $oferta['is_atual'] ? 'Gerenciar plano' : 'Ver condições' }}</a>
            </article>
        @endforeach
    </div>
@endsection
