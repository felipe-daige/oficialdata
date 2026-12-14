@extends('ficha.layout', ['area' => 'pedidos'])
@php
    // Meus pedidos (desenho de 10/12/2026; era "Histórico de pedidos", em /app/historico, até 13/12/2026): os pedidos por mês, a situação com cor e o valor de cada um. Busca e abas
    // filtram a página aberta (js/ficha-area.js); as páginas seguem por "Mais antigos".
    $porMes = collect($pedidos->items())->groupBy('mes');
    $situacoes = ['prontas' => 'Prontos', 'producao' => 'Em produção', 'espera' => 'Falta pagar', 'encerradas' => 'Encerrados'];
    $temGrupo = collect($pedidos->items())->pluck('grupo')->unique()->all();
@endphp

@section('conteudo')
    <header class="a-cab a-cab--linha">
        <h1>Meus pedidos</h1>
        @unless ($pedidos->isEmpty())
            <label class="a-busca" data-js hidden><span class="a-sr">Buscar nos pedidos</span>@include('ficha.partials.icone', ['nome' => 'lupa'])<input id="a-hist-busca" type="search" placeholder="Matrícula, cidade ou ficha" autocomplete="off"></label>
        @endunless
    </header>
    <div class="a-historico" id="a-historico">
        @if ($pedidos->isEmpty())
            <p class="a-vazio-linha">@include('ficha.partials.icone', ['nome' => 'lista']){{ $pedidos->currentPage() === 1 ? 'Nenhum pedido na conta ainda.' : 'Nenhum pedido nesta página.' }}</p>
        @else
            <div class="a-abas" role="group" aria-label="Situação" data-js hidden>
                <button type="button" aria-pressed="true" data-aba="todos">Todos</button>
                @foreach ($situacoes as $chave => $nome)
                    @if (in_array($chave, $temGrupo, true))<button type="button" aria-pressed="false" data-aba="{{ $chave }}">{{ $nome }}</button>@endif
                @endforeach
            </div>
            @foreach ($porMes as $mes => $lista)
                <section class="a-mes" data-mes>
                    <h2>{{ $mes }} <span data-conta>{{ $lista->count() }} {{ $lista->count() === 1 ? 'pedido' : 'pedidos' }}</span></h2>
                    <ul>
                        @foreach ($lista as $pedido)
                            <li data-grupo="{{ $pedido['grupo'] }}" data-busca="{{ mb_strtolower($pedido['titulo'].' '.$pedido['cidade'].' '.$pedido['ficha'].' '.$pedido['id']) }}">
                                <a class="a-hist" href="{{ $pedido['link'] }}">
                                    <span class="a-item__icone">@include('ficha.partials.icone', ['nome' => $pedido['icone']])</span>
                                    <span class="a-item__texto"><strong>{{ $pedido['titulo'] ?: $pedido['ficha'] }}</strong><span>@if ($pedido['cidade']){{ $pedido['cidade'] }} · @endif{{ $pedido['ficha'] }}</span></span>
                                    <span class="a-hist__selo"><span class="a-selo a-tom-{{ $pedido['tom'] }}" title="{{ $pedido['nota'] }}">{{ $pedido['selo'] }}</span></span>
                                    <span class="a-hist__data">{{ $pedido['pedidoEm'] }}</span>
                                    <strong class="a-hist__valor">{{ $pedido['total'] }}</strong>
                                    <span class="a-hist__seta" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'seta'])</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <p class="a-nada" hidden>Nenhum pedido assim nesta página.</p>
        @endif
        @if ($pedidos->previousPageUrl() || $pedidos->nextPageUrl())
            <nav class="a-paginas" aria-label="Páginas do histórico">
                @if ($pedidos->previousPageUrl())<a class="a-btn a-btn--linha" rel="prev" href="{{ $pedidos->previousPageUrl() }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Mais recentes</a>@endif
                @if ($pedidos->nextPageUrl())<a class="a-btn a-btn--linha" rel="next" href="{{ $pedidos->nextPageUrl() }}">Mais antigos @include('ficha.partials.icone', ['nome' => 'seta'])</a>@endif
            </nav>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ \App\Support\Ficha\MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
