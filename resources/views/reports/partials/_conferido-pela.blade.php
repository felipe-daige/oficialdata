{{-- "Conferido pela" + logo da Ficha, no canto direito do cabeçalho com a marca da imobiliária. Tabela própria: o `.hd img`
     desce a imagem e dá margem à direita (feito para o símbolo da OficialData), o que entortava o conjunto. --}}
<table style="width:100%; border-collapse:collapse;"><tr>
<td style="text-align:right; vertical-align:middle; padding:0 6px 0 0; font-size:8.5pt; line-height:1; color:#526175;">Conferido pela</td>
<td style="width:83px; vertical-align:middle; padding:0; line-height:0; font-size:0;"><img src="{{ $marcaPdf->simbolo }}" alt="{{ $marcaPdf->nome }}" width="83" height="20" style="width:83px; height:20px; margin:0; vertical-align:top;"></td>
</tr></table>
