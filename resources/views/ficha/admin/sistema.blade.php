@extends('ficha.layout')

@php
    $cores = [
        'ok' => ['#D9F4E3', '#18482F'],
        'aviso' => ['#FFF0C2', '#674409'],
        'erro' => ['#FFE0E0', '#792637'],
    ];
@endphp

@section('conteudo')
    <header class="a-cab">
        <h1>Sistema</h1>
    </header>

    <ul class="a-sistema-lista">
        @foreach ($verificacoes as $linha)
            <li class="a-admin-caixa">
                <div class="a-sistema-cab">
                    <h2>{{ $linha['nome'] }}</h2>
                    <span class="a-admin-selo" style="background-color: {{ $cores[$linha['estado']][0] }}; color: {{ $cores[$linha['estado']][1] }}">{{ $linha['selo'] }}</span>
                </div>
                @isset($linha['texto'])
                    <p>{{ $linha['texto'] }}</p>
                @endisset
                @isset($linha['erro'])
                    <p class="a-sistema-erro"><strong>Último erro</strong> {{ $linha['erro'] }}</p>
                @endisset
                @isset($linha['portoes'])
                    <dl class="a-sistema-portoes">
                        @foreach ($linha['portoes'] as $nome => $valor)
                            <div><dt>{{ $nome }}</dt><dd>{{ $valor }}</dd></div>
                        @endforeach
                    </dl>
                @endisset
                <p class="a-fina">Verificado às <time datetime="{{ $linha['verificado']->toIso8601String() }}">{{ $linha['verificado']->format('H:i:s') }}</time></p>
            </li>
        @endforeach
    </ul>
@endsection
