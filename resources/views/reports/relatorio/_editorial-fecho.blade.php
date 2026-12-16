@php $urlEditorial = \App\Support\Documento\Conferencia::url('rel', $hashEditorial, ficha: (bool) ($marcaPdf ?? null)?->ficha); @endphp
@if(($comprovantesOficiais ?? 0) > 0)
<p class="nota" style="margin-top:6mm;">{{ $comprovantesOficiais === 1 ? 'O documento que o órgão consultado emitiu está nas últimas páginas.' : 'Os '.$comprovantesOficiais.' documentos que os órgãos consultados emitiram estão nas últimas páginas.' }}</p>
@endif
@if(($marcaPdf ?? null)?->ficha)
<p class="nota" style="margin-top:6mm;">{{ $marcaPdf->nome }}. {{ \App\Support\Ficha\MarcaFicha::ASSINATURA }}. Confira a autenticidade no endereço abaixo.@unless($marcaPdf->cliente) Dúvidas: {{ \App\Support\Ficha\MarcaFicha::emailContato() }}.@endunless</p>
@endif
<table class="fecho-editorial"><tr>
<td style="width:82%;"><strong>Autenticidade</strong><br><a href="{{ $urlEditorial }}">{{ preg_replace('#^https?://#', '', $urlEditorial) }}</a></td>
<td style="width:18%;text-align:right;"><img src="{{ \App\Support\QrCode::pngDataUri($urlEditorial, 4, 4, ($marcaPdf ?? null)?->ficha ? \App\Support\Ficha\MarcaFicha::TINTA : null) }}" width="60" height="60" alt="QR de conferência"></td>
</tr></table>
