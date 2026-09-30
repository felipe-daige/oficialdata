{{-- Barra de paginação das listas de /app/oab — em cima (`topo`) e embaixo (`base`) da lista.
     O clique é `onclick` inline (padrão do projeto: o SPA não recarrega um .js já carregado, e o
     interceptor novo ficava inerte até o F5 — o link virava navegação comum e a tela voltava ao
     topo). `window.paginarOab` troca só a lista e mantém a barra clicada no mesmo ponto da tela.
     Sem JS o link abre a página normalmente. --}}
@if($pag->lastPage() > 1)
    <nav class="oab-paginacao" data-posicao="{{ $posicao }}" aria-label="Paginação de {{ $rotulo }}">
        @if($pag->onFirstPage())
            <span class="oab-pag-botao" aria-disabled="true">‹ Anterior</span>
        @else
            <a href="{{ $link($pag->currentPage() - 1) }}" data-oab-pagina class="oab-pag-botao"
               onclick="return window.paginarOab ? window.paginarOab(this, event) : true">‹ Anterior</a>
        @endif
        <span class="oab-pag-posicao">Página {{ $pag->currentPage() }} de {{ $pag->lastPage() }}<span class="oab-pag-total"> · {{ number_format($pag->total(), 0, ',', '.') }} {{ $rotulo }}</span></span>
        @if($pag->hasMorePages())
            <a href="{{ $link($pag->currentPage() + 1) }}" data-oab-pagina class="oab-pag-botao"
               onclick="return window.paginarOab ? window.paginarOab(this, event) : true">Próxima ›</a>
        @else
            <span class="oab-pag-botao" aria-disabled="true">Próxima ›</span>
        @endif
    </nav>
@endif
