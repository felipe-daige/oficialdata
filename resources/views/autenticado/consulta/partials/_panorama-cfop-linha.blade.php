{{-- Células de uma linha de CFOP (dentro de <tr>). Espera: $c (cfop, descricao, qtd, valor). --}}
@php($cDesc = (string) ($c['descricao'] ?? $c['cfop']))
@php($cDesc = preg_replace('/^\d+\s*[--]\s*/u', '', $cDesc))
<td class="px-3 py-1.5 font-mono tabular-nums text-gray-600 whitespace-nowrap align-top">{{ $c['cfop'] }}</td>
<td class="px-3 py-1.5 text-gray-700 align-top">@if($cDesc !== '' && $cDesc !== (string) $c['cfop']){{ $cDesc }}@endif</td>
<td class="px-3 py-1.5 text-right font-mono tabular-nums text-gray-900 whitespace-nowrap align-top">R$&nbsp;{{ number_format($c['valor'] ?? 0, 2, ',', '.') }}</td>
<td class="px-3 py-1.5 text-right font-mono tabular-nums text-gray-500 whitespace-nowrap align-top">×{{ $c['qtd'] }}</td>
