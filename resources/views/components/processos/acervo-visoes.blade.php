@props(['modo' => 'clientes', 'filtros' => [], 'total' => 0, 'unidade' => 'processos'])
{{-- Cada visão leva `modo` EXPLÍCITO: o default depende de `alvo` (com parte é por cliente), e o
     `acervo-hibrido.js` acrescenta `alvo` nestes links ao abrir uma parte — "Por pasta" sem modo
     cairia na visão por cliente. --}}

<link rel="stylesheet" href="{{ asset('css/processos-acervo-visoes.css') }}?v={{ filemtime(public_path('css/processos-acervo-visoes.css')) }}">
<div {{ $attributes->class(['acervo-navegacao']) }}>
    <div class="acervo-navegacao__opcoes">
        <span class="acervo-navegacao__titulo">Acervo</span>
        <div class="acervo-visoes" role="group" aria-label="Como listar o acervo" data-acervo-visoes>
            @foreach(['pastas' => 'Por pasta', 'clientes' => 'Por cliente', 'lista' => 'Por processo'] as $valor => $rotulo)
                <a href="{{ route('app.processos.acervo', array_filter(array_replace(
                    \Illuminate\Support\Arr::only($filtros, ['area', 'busca', 'filtro', 'grau', 'tribunal', 'alvo', 'pasta', 'ordem', 'recencia']),
                    ['modo' => $valor]
                ), fn ($valor) => $valor !== '' && $valor !== null)) }}"
                   data-link data-no-active class="acervo-visao"
                   aria-current="{{ $modo === $valor ? 'true' : 'false' }}">{{ $rotulo }}</a>
            @endforeach
        </div>
    </div>
    <span class="acervo-navegacao__total">{{ $total }} {{ $unidade }}</span>
</div>
