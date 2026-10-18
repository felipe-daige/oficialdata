<table class="sec sec-resultado"><tr>
<td class="sec-n-td"><span class="sec-n">{{ str_pad((string) $numero, 2, '0', STR_PAD_LEFT) }}</span></td>
<td class="sec-t">{{ $titulo }}</td>
<td class="resultado-selo"><span class="chip" style="{{ match ($resultadoCor) { 'verde' => 'background-color:#e6f1ef;color:#22564f;border-color:#b6d5cc;', 'vermelho' => 'background-color:#fdeeed;color:#a11d16;border-color:#eba59f;', default => 'background-color:#f6eedc;color:#76581b;border-color:#e7d7b3;' } }}">{{ $resultadoRotulo }}</span></td>
</tr></table>
