@php $urlEditorial = \App\Support\Documento\Conferencia::url('rel', $hashEditorial); @endphp
<table class="fecho-editorial"><tr>
<td style="width:82%;"><strong>Autenticidade</strong><br><a href="{{ $urlEditorial }}">{{ preg_replace('#^https?://#', '', $urlEditorial) }}</a></td>
<td style="width:18%;text-align:right;"><img src="{{ \App\Support\QrCode::pngDataUri($urlEditorial, 4, 4) }}" width="60" height="60" alt="QR de conferência"></td>
</tr></table>
