{{-- Marca da imobiliária (plano pago da Ficha): uma linha antes da autenticidade, que continua sendo da Ficha. --}}
@if(($marcaPdf ?? null)?->cliente)
<p style="font-size:9pt; color:#526175; margin:6mm 0 0; page-break-inside:avoid;"><strong style="color:#0B1F33;">Preparado para você por {{ $marcaPdf->cliente['nome'] }}.</strong>@if($marcaPdf->cliente['contato']) {!! \App\Support\Reports\MarcaCliente::contatoHtml($marcaPdf->cliente['contato']) !!}@endif</p>
@endif
