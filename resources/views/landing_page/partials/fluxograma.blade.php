@php
    $catalogo = \App\Support\Landing\FerramentasPublicas::all();
    $destaques = ['consultas' => [0, 1, 2], 'investigacao' => [0, 1], 'calculadoras' => [0, 1, 2], 'monitoramento' => [0, 2]];
@endphp
<div class="od-tool-map" data-flow aria-label="Explore as ferramentas da OficialData">
    <svg class="od-tool-map__mobile-lines" viewBox="0 0 360 240" preserveAspectRatio="none" fill="none" aria-hidden="true">
        <path d="M180 120 C180 78 85 100 85 40 M180 120 C180 78 275 100 275 40 M180 120 C180 162 85 140 85 200 M180 120 C180 162 275 140 275 200" />
    </svg>
    <svg class="od-tool-map__lines" viewBox="0 0 1100 480" preserveAspectRatio="none" fill="none" aria-hidden="true">
        @foreach(['consultas' => 'M550 220 C420 220 450 125 390 125', 'investigacao' => 'M550 220 C420 220 450 280 370 280', 'calculadoras' => 'M550 220 C680 220 650 110 710 110', 'monitoramento' => 'M550 220 C680 220 650 310 720 310'] as $trilha => $path)
            <path class="od-tool-map__track od-tool-map__track--{{ $trilha }}" d="{{ $path }}" />
            <circle class="od-tool-map__pulse od-tool-map__pulse--{{ $trilha }}" r="4" style="offset-path: path('{{ $path }}'); animation-delay: {{ $loop->index * -.65 }}s" />
        @endforeach
    </svg>
    <a class="od-tool-map__hub" href="{{ url('/inicio') }}" aria-label="Conhecer todas as ferramentas da OficialData"><x-brand-lockup size="lg" /><span>Seu escritório conectado</span></a>
    @foreach($destaques as $slugFerramenta => $opcoes)
        @php($ferramenta = $catalogo[$slugFerramenta])
        <div class="od-tool-map__group od-tool-map__group--{{ $slugFerramenta }}" data-flow-side="{{ $loop->iteration <= 2 ? 'left' : 'right' }}">
            <a class="od-tool-map__card" href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugFerramenta]) }}">
                <span class="od-tool-map__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">{!! $ferramenta['icone'] !!}</svg></span>
                <span><strong>{{ $ferramenta['nome'] }}</strong></span><span class="od-tool-map__arrow" aria-hidden="true">↗</span>
            </a>
            <div class="od-tool-map__tags">
                @foreach($opcoes as $indice)
                    @php([$ancora, $rotulo] = $ferramenta['opcoes'][$indice])
                    <a href="{{ route('solucoes.ferramenta', ['ferramenta' => $slugFerramenta]) }}#{{ $ancora }}">{{ $rotulo }}</a>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
