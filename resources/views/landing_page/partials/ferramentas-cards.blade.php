<div class="od-product-catalog">
    @foreach(\App\Support\Landing\FerramentasPublicas::all() as $slugFerramenta => $ferramenta)
        @if(($exceto ?? null) !== $slugFerramenta)
            <a class="od-product-tile" href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugFerramenta]) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">{!! $ferramenta['icone'] !!}</svg>
                <h3>{{ $ferramenta['nome'] }}</h3><p>{{ $ferramenta['resumo'] }}</p><span>Conhecer a ferramenta ↗</span>
            </a>
        @endif
    @endforeach
</div>

