{{-- Uma linha de nota no bloco "Maiores notas" do panorama fiscal. Espera $n com
     modelo/numero/serie/data/chave/valor. title da <tr> (no include) = chave quando houver. --}}
@php($modelos = ['55' => 'NF-e', '65' => 'NFC-e', '57' => 'CT-e', '67' => 'CT-e OS', '59' => 'SAT', '01' => 'NF', '1B' => 'NF'])
@php($modeloLabel = $modelos[$n['modelo'] ?? ''] ?? ('Mod ' . ($n['modelo'] ?? '-')))
<td class="pl-3 pr-2 py-1.5 text-center whitespace-nowrap align-top">
    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-sm font-semibold text-white" style="background-color: #475569">{{ $modeloLabel }}</span>
</td>
<td class="pr-2 py-1.5 font-mono tabular-nums text-gray-700 whitespace-nowrap align-top">{{ $n['numero'] ?? '-' }}@if(!empty($n['serie']))/{{ $n['serie'] }}@endif
@if(!empty($n['cfop']))<span class="block text-sm text-gray-500 font-sans">CFOP {{ $n['cfop'] }}</span>@endif</td>
<td class="pr-2 py-1.5 text-gray-600 whitespace-nowrap align-top">{{ !empty($n['data']) ? \Carbon\Carbon::parse($n['data'])->format('d/m/Y') : '-' }}</td>
<td class="pr-3 py-1.5 text-right font-mono tabular-nums text-gray-900 whitespace-nowrap align-top">R$&nbsp;{{ number_format((float) ($n['valor'] ?? 0), 2, ',', '.') }}</td>
