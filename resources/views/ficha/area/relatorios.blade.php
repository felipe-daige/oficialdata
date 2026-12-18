{{-- Relatórios da conta (17/12/2026, desenho aprovado pelo Felipe): um card por relatório, todos do mesmo tamanho, com a situação
     do cliente, a miniatura do resultado, o que confere, os órgãos e o preço. O card inteiro abre o pedido na gaveta. --}}
@extends('ficha.layout', ['area' => 'relatorios'])
@php
    use App\Support\Ficha\MarcaFicha;
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <div class="vt-tela">
        <header class="a-cab vt-cab">
            <div>
                <h1>Relatórios</h1>
                <p>Consultamos vários órgãos de uma vez e explicamos o resultado.</p>
            </div>
            @include('ficha.partials.ja-tenho')
        </header>
        <ul class="rl-cards">
            @foreach ($relatorios as $r)
                <li class="rl-card" @unless ($r['disponivel']) data-em-breve @endunless>
                    <div class="rl-card__palco">
                        <p>{{ $r['situacao'] }}</p>
                        @include('ficha.partials.cena-relatorio', ['slug' => $r['slug'], 'icone' => $r['icone']])
                    </div>
                    <div class="rl-card__corpo">
                        <div class="rl-card__nome">
                            <h2>{{ $r['nome'] }}</h2>
                            <p>{{ $r['frase'] }}</p>
                        </div>
                        @if ($r['confere'])
                            <ul class="rl-card__confere" aria-label="O que confere">
                                @foreach ($r['confere'] as [$icone, $item])<li>@include('ficha.partials.icone', ['nome' => $icone]){{ $item }}</li>@endforeach
                            </ul>
                        @endif
                        @if ($r['logos'])
                            <div class="rl-card__orgaos"><span class="a-sr">Consulta direto em</span>@include('ficha.partials.orgaos', ['logos' => $r['logos'], 'tam' => 'p', 'juntos' => false, 'descrever' => true])@if ($r['mais'] > 0)<b>+{{ $r['mais'] }}</b>@endif</div>
                        @endif
                        <div class="rl-card__pe">
                            @if ($r['disponivel'])
                                <p>@if ($r['valor'])<strong>{{ $r['valor'] }}</strong>@endif<span>{{ $r['apoio'] }}</span></p>
                                {{-- O link cobre o card; o nome, o apoio e o ícone são os da gaveta (js/ficha-painel.js). --}}
                                <a class="a-btn rl-card__pedir" href="{{ $r['url'] }}" data-relatorio data-titulo="{{ $r['nome'] }}" data-apoio="{{ $r['frase'] }}"><span data-selo hidden>@include('ficha.partials.icone', ['nome' => $r['icone']])</span>Pedir<span class="a-sr"> {{ $r['nome'] }}</span></a>
                            @else
                                <p class="rl-card__breve">Em breve</p>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        {{-- O que consultamos no CPF ou CNPJ de cada pessoa, antes de pedir. --}}
        <details class="vt-confere">
            <summary>@include('ficha.partials.icone', ['nome' => 'info'])O que cada relatório confere em cada pessoa</summary>
            <div class="vt-confere__grade">
                @foreach ($relatorios as $r)
                    @continue(! $r['disponivel'])
                    <div>
                        <h3>{{ $r['nome'] }}</h3>
                        @include('ficha.partials.consultas-pessoa', ['slug' => $r['slug'], 'compacto' => true])
                    </div>
                @endforeach
            </div>
        </details>
        @if ($aPartirDe)
            <a class="vt-ponte" href="{{ MarcaFicha::url('/app/consultas') }}">
                @include('ficha.partials.icone', ['nome' => 'documento'])
                <span><strong>Precisa de um documento só?</strong><span>Matrícula, certidões, processos e protestos, a partir de {{ $aPartirDe }}.</span></span>
                <b>Ver consultas</b>
            </a>
        @endif
    </div>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar aos relatórios'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-miniatura-compra.js') }}?v={{ filemtime(public_path('js/ficha-miniatura-compra.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
@endpush
