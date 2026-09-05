{{--
    Navegação por âncora da página. O estado ativo depois do primeiro link é responsabilidade do
    IntersectionObserver em public/js/solucoes.js — aqui só marca o primeiro para que a barra não
    apareça sem seleção enquanto o JS não roda (ou não existe).

    Parâmetros: $links — lista de [âncora, rótulo].
--}}
<nav class="sol-anchor-nav" aria-label="Navegação das soluções">
    <div class="sol-shell sol-anchor-list">
        @foreach($links as [$ancora, $rotulo])
            <a href="#{{ $ancora }}" class="sol-anchor-link {{ $loop->first ? 'is-active' : '' }}">{{ $rotulo }}</a>
        @endforeach
    </div>
</nav>
