@props(['lista'])
@if($lista->hasPages())
    <div class="pagination">
        <od-paginacao pagina="{{ $lista->currentPage() }}" total="{{ $lista->lastPage() }}">
            @if($lista->previousPageUrl())<a href="{{ $lista->previousPageUrl() }}" rel="prev">Página anterior</a>@endif
            @if($lista->nextPageUrl())<a href="{{ $lista->nextPageUrl() }}" rel="next">Próxima página</a>@endif
        </od-paginacao>
    </div>
@endif
