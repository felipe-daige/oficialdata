@if($laudo ?? false)
<table class="sec sec-laudo"><tr>@isset($icone)<td class="sec-icone"><img src="{{ \App\Support\Reports\IconePdf::uri($icone) }}" alt="" width="18" height="18" style="width: 5mm; height: 5mm;"></td>@endisset<td class="sec-t">{{ $titulo }}</td></tr></table>
@else
<table class="sec"><tr><td class="sec-n-td"><span class="sec-n">{{ sprintf('%02d', $numero) }}</span></td><td class="sec-t">{{ $titulo }}</td></tr></table>
@endif
