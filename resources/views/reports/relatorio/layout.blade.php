{{-- Identidade do Essencial para os relatórios vendáveis. Capa, miolo e paginação por ParecerPdf. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>@yield('titulo')</title>
<style>
@include('reports.relatorio._parecer-estilos')
/* Os dados específicos fluem entre páginas; apenas cartões e linhas curtas ficam juntos. */
body { font-size: 11pt; }
p { margin-bottom: 3mm; line-height: 1.6; }
h3 { font-family: 'InterSemi'; font-weight: normal; font-size: 11pt; margin: 5mm 0 2mm; page-break-after: avoid; }
.sec { margin-top: 8mm; }
.table { table-layout: fixed; margin: 3mm 0 5mm; }
.table th { text-align: left; font-family: 'InterSemi'; font-weight: normal; font-size:10pt; color: #5f6b7c; padding: 0 2mm 2mm 0; border-bottom: 1pt solid #0f1a29; }
.table td { padding: 2.2mm 2mm 2.2mm 0; border-bottom: 0.5pt solid #e8ebf0; vertical-align: top; font-size: 10pt; word-wrap: break-word; }
.table tr { page-break-inside: avoid; }
.table .mono { font-size:10pt; }
.right { text-align: right; }
.table th.right { text-align: right; }
.box { border-left: 2pt solid #061122; background-color: #f3f5f8; padding: 4mm; margin: 4mm 0; }
.box p:last-child { margin-bottom: 0; }
.box h3 { margin-top: 0; font-family: 'InterXB'; font-size: 17pt; }
.badge[style*='#d97706'], .badge[style*='#9ca3af'] { color: #0f1a29; }
.badge { display: inline-block; font-family: 'InterSemi'; font-size: 9pt; padding: 0.5mm 2mm; color: #fff; }
.pdf-documento { font-family: 'Inter'; white-space: nowrap; }
.nota { font-size: 9pt; }
</style>
@stack('estilos')
</head>
<body>
@yield('capa')
<div style="height:0; font-size:0; line-height:0;">&nbsp;</div>
<table class="hd"><tr>
<td style="padding-bottom:2.5mm;">@include('reports.partials._marca-cabecalho', ['semTitulo' => true, 'titulo' => trim($__env->yieldContent('titulo'))])</td>
<td class="r" style="font-size:9pt; padding-bottom:2.5mm;">@if(($marcaPdf ?? null)?->cliente)<span style="font-size:8pt; color:#526175;">Conferido pela</span> <img src="{{ $marcaPdf->simbolo }}" alt="{{ $marcaPdf->nome }}" width="66" height="16" style="width:66px; height:16px; vertical-align:middle;"><br>@endif @hasSection('cabecalho_direita')@yield('cabecalho_direita')@else Protocolo <span class="mono">{{ $hashDoc }}</span>@endif</td>
</tr></table>
<div class="ft">@hasSection('rodape_identidade')
@yield('rodape_identidade')
@else
<b>{{ $nome ?: 'Nome não identificado' }}</b> · {{ $pedido->tipo_pessoa === 'PF' ? 'CPF' : 'CNPJ' }} <x-documento-pdf :valor="$pedido->documento" />
@endif</div>
@if(!empty($marcaDagua))
@include('reports.partials._marca-dagua')
@endif
@hasSection('cobertura_no_conteudo')
@else
@include('reports.relatorio._cobertura-entregue')
@endif
@yield('conteudo')
@hasSection('rodape_nota')
<p class="nota" style="margin-top:6mm;">@yield('rodape_nota')</p>
@endif
@include('reports.partials._marca-cliente-fecho')
@hasSection('fecho')
@yield('fecho')
@else
@include('reports.partials._fecho', ['conferenciaUrl' => \App\Support\Documento\Conferencia::url('rel', $hashDoc)])
@endif
</body>
</html>
