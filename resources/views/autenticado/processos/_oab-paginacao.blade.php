{{-- Rodapé de paginação das listas de /app/oab. `data-oab-pagina` faz o oab.js trocar só a lista
     (sem recarregar a tela nem voltar ao topo); sem JS o link abre a página normalmente. --}}
@if($pag->lastPage() > 1)
    <nav class="oab-paginacao" aria-label="Paginação de {{ $rotulo }}">
        @if($pag->onFirstPage())
            <span class="oab-pag-botao" aria-disabled="true">‹ Anterior</span>
        @else
            <a href="{{ $link($pag->currentPage() - 1) }}" data-oab-pagina class="oab-pag-botao">‹ Anterior</a>
        @endif
        <span class="oab-pag-posicao">Página {{ $pag->currentPage() }} de {{ $pag->lastPage() }}<span class="oab-pag-total"> · {{ number_format($pag->total(), 0, ',', '.') }} {{ $rotulo }}</span></span>
        @if($pag->hasMorePages())
            <a href="{{ $link($pag->currentPage() + 1) }}" data-oab-pagina class="oab-pag-botao">Próxima ›</a>
        @else
            <span class="oab-pag-botao" aria-disabled="true">Próxima ›</span>
        @endif
    </nav>
@endif
