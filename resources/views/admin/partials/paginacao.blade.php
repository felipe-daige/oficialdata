@if ($lista->hasPages())
    <nav class="ln adm-paginas" aria-label="Paginação">
        @if ($lista->previousPageUrl())
            <a class="odBotao" href="{{ $lista->previousPageUrl() }}">Anterior</a>
        @endif
        <span class="rt">Página {{ $lista->currentPage() }} de {{ $lista->lastPage() }}</span>
        @if ($lista->nextPageUrl())
            <a class="odBotao" href="{{ $lista->nextPageUrl() }}">Próxima</a>
        @endif
    </nav>
@endif
