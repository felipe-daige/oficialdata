{{-- Apresentação apenas: indicadores e grupos vêm do produto, sem classificar respostas aqui. --}}
<div class="pdf-sintese">
    <h2 class="pdf-sintese-titulo">{{ $tituloSintese }}</h2>
    @if(!empty($indicadoresSintese))
        @include('reports.partials._kpi-strip', ['itens' => $indicadoresSintese])
    @endif
    @if(!empty($textoSintese))<p>{{ $textoSintese }}</p>@endif
    @include('reports.partials._procedencia', [
        'fonteResultado' => $fonteSintese,
        'dataResultado' => $dataSintese ?? null,
        'procedenciaResultado' => $procedenciaSintese ?? null,
    ])
</div>
@foreach(['Apontamentos no recorte' => $apontamentosSintese ?? [], 'Pendências de confirmação' => $pendenciasSintese ?? []] as $grupoSintese => $linhasSintese)
    @if(count($linhasSintese))
        <div class="secao">
            <div class="secao-header">{{ $grupoSintese }}</div>
            <div class="secao-body">
                @foreach($linhasSintese as $linhaSintese)<p class="pdf-sintese-linha">{{ $linhaSintese }}</p>@endforeach
            </div>
        </div>
    @endif
@endforeach
@if(!empty($detalhesSintese))<p class="small muted pdf-referencia">Detalhes: {{ $detalhesSintese }}.</p>@endif
