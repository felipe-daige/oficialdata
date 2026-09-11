@if($pg['total_pages'] > 1)
    <nav class="acervo-paginacao" aria-label="Páginas dos processos deste cliente">
        @if($pg['page'] > 1)
            <a class="acervo-botao" data-grupo-pagina href="{{ route('app.processos.grupo', array_merge($grupoFiltros, ['page' => $pg['page'] - 1])) }}">← Anterior</a>
        @else
            <span class="acervo-botao" aria-disabled="true">← Anterior</span>
        @endif
        <form method="GET" action="{{ route('app.processos.grupo') }}" data-grupo-ir-pagina>
            @foreach($grupoFiltros as $chave => $valor)
                <input type="hidden" name="{{ $chave }}" value="{{ $valor }}">
            @endforeach
            <label>Página <input aria-label="Número da página" type="number" name="page" min="1" max="{{ $pg['total_pages'] }}" value="{{ $pg['page'] }}"> de {{ $pg['total_pages'] }}</label>
            <button class="acervo-botao" type="submit">Ir</button>
        </form>
        @if($pg['page'] < $pg['total_pages'])
            <a class="acervo-botao" data-grupo-pagina href="{{ route('app.processos.grupo', array_merge($grupoFiltros, ['page' => $pg['page'] + 1])) }}">Próxima →</a>
        @else
            <span class="acervo-botao" aria-disabled="true">Próxima →</span>
        @endif
    </nav>
@endif
