@php
    use App\Support\Ficha\MarcaFicha;
@endphp
<ul class="rl-cards">
    @foreach ($relatorios as $r)
        <li class="rl-card" @unless ($r['disponivel']) data-em-breve @endunless>
            <div class="rl-card__palco">
                <p>{{ $r['situacao'] }}</p>
                @include('ficha.partials.cena-relatorio', ['slug' => $r['slug'], 'icone' => $r['icone']])
            </div>
            <div class="rl-card__corpo">
                <div class="rl-card__nome">
                    @if ($publico)
                        <h3><a href="{{ MarcaFicha::url('/produtos/'.$r['slug']) }}">{{ $r['nome'] }}</a></h3>
                    @else
                        <h2>{{ $r['nome'] }}</h2>
                    @endif
                    <p>{{ $r['frase'] }}</p>
                </div>
                @if ($r['confere'])
                    <ul class="rl-card__confere" aria-label="O que confere">
                        @foreach ($r['confere'] as [$icone, $item])<li>@include('ficha.partials.icone', ['nome' => $icone]){{ $item }}</li>@endforeach
                    </ul>
                @endif
                @if ($r['logos'])
                    <div class="rl-card__orgaos"><span class="fi-sr">Consulta direto em</span>@include('ficha.partials.orgaos', ['logos' => $r['logos'], 'tam' => 'p', 'juntos' => false, 'descrever' => true])@if ($r['mais'] > 0)<b>+{{ $r['mais'] }}</b>@endif</div>
                @endif
                <div class="rl-card__pe">
                    @if ($publico)
                        <a class="fi-link" href="{{ MarcaFicha::url('/produtos/'.$r['slug']) }}">Ver detalhes<span class="fi-sr"> de {{ $r['nome'] }}</span></a>
                        @if (! $r['disponivel'])
                            <p class="rl-card__breve">Em breve</p>
                        @elseif ($venda)
                            <a class="fi-botao" href="{{ MarcaFicha::url('/produtos/'.$r['slug'].'/pedir') }}">Pedir<span class="fi-sr"> {{ $r['nome'] }}</span></a>
                        @endif
                    @elseif ($r['disponivel'])
                        <p>@if ($r['valor'])<strong>{{ $r['valor'] }}</strong>@endif<span>{{ $r['apoio'] }}</span></p>
                        {{-- O link cobre o card; o nome, o apoio e o ícone são os da gaveta (js/ficha-painel.js). --}}
                        <a class="a-btn rl-card__pedir" href="{{ $r['url'] }}" data-relatorio data-titulo="{{ $r['nome'] }}" data-apoio="{{ $r['frase'] }}"><span data-selo hidden>@include('ficha.partials.icone', ['nome' => $r['icone']])</span>Pedir<span class="fi-sr"> {{ $r['nome'] }}</span></a>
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
            @continue(! $publico && ! $r['disponivel'])
            <div>
                <h3>{{ $r['nome'] }}</h3>
                @include('ficha.partials.consultas-pessoa', ['slug' => $r['slug'], 'compacto' => true])
            </div>
        @endforeach
    </div>
</details>

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-miniaturas.js') }}?v={{ filemtime(public_path('js/ficha-miniaturas.js')) }}" defer></script>
@endpush
