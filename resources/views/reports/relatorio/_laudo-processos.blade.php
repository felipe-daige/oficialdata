{{-- Processos de uma pessoa no laudo da Ficha: o tipo e o valor da ação na primeira linha, número, tribunal e data na
     segunda. Recebe $processos (do relatório) e, no dono anterior, $comVenda para dizer se é de antes da venda. --}}
@php
    $quandoVenda = fn ($antes) => $antes === null ? 'Sem data para comparar com a venda' : ($antes ? 'De antes da venda' : 'De depois da venda');
@endphp
<p class="laudo-processos-t">{{ count($processos) === 1 ? 'Processo encontrado' : 'Processos encontrados' }}</p>
@foreach($processos as $bruto)
@php $pr = \App\Support\Reports\LaudoImovel::processo($bruto); @endphp
<table class="laudo-processo">
    <tr><td><strong>{{ $pr['tipo'] }}</strong></td><td class="laudo-processo-valor">@if($pr['valor'])<strong>{{ $pr['valor'] }}</strong>@endif</td></tr>
    <tr class="laudo-processo-sob"><td>{{ $pr['numero'] }}@if($pr['tribunal']) · {{ $pr['tribunal'] }}@endif @if($pr['desde']) · desde {{ $pr['desde'] }}@endif</td><td class="laudo-processo-valor">{{ $pr['valor'] ? 'Valor da ação' : 'Valor da ação não informado' }}</td></tr>
    @if($comVenda ?? false)<tr class="laudo-processo-sob"><td colspan="2">{{ $quandoVenda($bruto['anterior_transmissao'] ?? null) }}</td></tr>@endif
</table>
@endforeach
