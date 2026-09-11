{{-- Células de uma linha de produto do panorama fiscal (dentro de <tr>).
     Espera: $p (cod_item, descricao, ncm, valor, qtd). --}}
<td class="px-3 py-1.5 text-gray-700 align-top">
    <span title="{{ $p['descricao'] }}">{{ $p['descricao'] }}</span>
    @if(!empty($p['ncm'])) <span class="font-mono text-sm text-gray-500">NCM {{ $p['ncm'] }}</span>@endif
</td>
<td class="px-3 py-1.5 text-right font-mono tabular-nums text-gray-900 whitespace-nowrap align-top">R$&nbsp;{{ number_format($p['valor'], 2, ',', '.') }}</td>
<td class="px-3 py-1.5 text-right font-mono tabular-nums text-gray-500 whitespace-nowrap align-top">×{{ $p['qtd'] }}</td>
