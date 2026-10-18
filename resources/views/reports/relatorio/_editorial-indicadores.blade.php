@php $indicadoresLargos = collect($indicadores)->contains(fn ($item) => mb_strlen((string) $item['valor']) > 18); @endphp
<table class="indicadores-editoriais"><tr>
@foreach($indicadores as $indicador)
<td style="width:{{ $indicadoresLargos ? 100 : ($indicador['largura'] ?? (100 / count($indicadores))) }}%;">
    <div class="indicador-valor{{ mb_strlen((string) $indicador['valor']) > 10 ? ' indicador-longo' : '' }}">{{ $indicador['valor'] }}</div>
    <p>{{ $indicador['rotulo'] }}</p>
    <span class="indicador-etiqueta" style="background-color:#edf1f5;color:#465970;">{{ $indicador['nota'] }}</span>
</td>
@if($indicadoresLargos && !$loop->last)</tr><tr>@endif
@endforeach
</tr></table>
