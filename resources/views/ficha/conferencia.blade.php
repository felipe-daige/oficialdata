{{-- Destino do QR no fim do PDF da Ficha (App\Http\Controllers\Ficha\ConferenciaFichaController). Nada sobre o consultado. --}}
@extends('ficha.layout')

@php
    $valido = $r['estado'] === 'valido';
    [$tituloPagina, $texto] = match ($r['estado']) {
        'valido' => ['Documento conferido', 'Este código saiu da Ficha do Imóvel. Veja se ele é igual ao que está no fim do PDF que você recebeu.'],
        'fora' => ['Não conseguimos conferir agora', 'A conferência está fora do ar. Isso não quer dizer que o documento tem problema. Tente de novo em alguns minutos.'],
        default => ['Este código não confere', 'Veja se você digitou o endereço inteiro, como está no fim do PDF. Se estiver igual, o documento não saiu da Ficha do Imóvel.'],
    };
@endphp

@section('conteudo')
    <header class="fi-faixa">
        <div class="fi-largura">
            <p @class(['fi-conferencia__selo', 'fi-conferencia__selo--ok' => $valido])>@include('ficha.partials.icone', ['nome' => $valido ? 'certo-circulo' : 'alerta'])</p>
            <h1>{{ $tituloPagina }}</h1>
            <p class="fi-produto__pergunta">{{ $texto }}</p>
        </div>
    </header>
    <section class="fi-secao">
        <div class="fi-largura fi-largura--texto">
            <dl class="fi-conferencia">
                @if ($valido)
                    <div><dt>Emitido em</dt><dd>{{ $r['emitido_em'] }}</dd></div>
                @endif
                <div><dt>Código</dt><dd>{{ $codigo }}</dd></div>
            </dl>
            @if ($valido)<p>Por segurança, esta página não mostra de quem ou de qual imóvel é o relatório. Confira esses dados no PDF.</p>@endif
            <a class="fi-botao" href="{{ \App\Support\Ficha\MarcaFicha::url('/') }}">Ir para o início</a>
        </div>
    </section>
@endsection
