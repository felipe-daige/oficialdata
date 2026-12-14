@if ($paginador->hasPages())
    <nav class="a-admin-paginacao" aria-label="{{ $rotulo }}">
        @if ($paginador->previousPageUrl())<a class="a-link" rel="prev" href="{{ $paginador->previousPageUrl() }}">Anterior</a>@endif
        <span>Página {{ $paginador->currentPage() }} de {{ $paginador->lastPage() }}</span>
        @if ($paginador->nextPageUrl())<a class="a-link" rel="next" href="{{ $paginador->nextPageUrl() }}">Próxima</a>@endif
    </nav>
@endif
