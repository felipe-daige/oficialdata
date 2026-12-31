{{-- PDF da leitura da matrícula por IA (docs/produtos/leitura-matricula.md §2). --}}
@php
    $corResumo = '#1e4679';
    $im = (array) ($dados['imovel'] ?? []);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Leitura da matrícula</title>
<style>
@include('reports.relatorio._parecer-estilos')
@page :first { margin: 26mm 20mm 22mm 20mm; }
body { font-size: 11pt; }
p { margin-bottom: 3mm; line-height: 1.6; }
.table { table-layout: fixed; margin: 3mm 0 6mm; }
.table th { text-align: left; font-family: 'InterSemi'; font-weight: normal; font-size: 10pt; color: #5f6b7c; padding: 0 2mm 2mm 0; border-bottom: 1pt solid #0f1a29; }
.table td { padding: 2.2mm 2mm 2.2mm 0; border-bottom: 0.5pt solid #e8ebf0; vertical-align: top; font-size: 10pt; word-wrap: break-word; }
.table tr { page-break-inside: avoid; }
.table .center { text-align: center; }
.right { text-align: right; }
.badge { display: inline-block; font-family: 'InterSemi'; font-size: 9pt; padding: 0.5mm 2mm; color: #fff; }
.badge[style*='#d97706'] { color: #0f1a29; }
.table .mono { font-size:10pt; }
.pdf-documento { font-family: 'Inter'; white-space: nowrap; }
.ressalva-leitura { background-color: #e8f0fb; border-left: 3pt solid #1e4679; padding: 4mm; margin: 0 0 8mm; color: #12305a; page-break-inside: avoid; }
.ressalva-leitura p { margin: 0; }
.titulo-doc { font-family: 'InterXB'; font-size: 22pt; letter-spacing: -0.6pt; margin-bottom: 1mm; }
.pdf-procedencia { font-size:9pt; color:#475569; margin-bottom:4mm; }
</style>
</head>
<body>
<table class="hd"><tr>
<td style="padding-bottom:2.5mm;">@include('reports.partials._marca-cabecalho', ['titulo' => 'Leitura da matrícula'])</td>
<td class="r" style="font-size:9pt; padding-bottom:2.5mm;">Protocolo <span class="mono">{{ $hashDoc }}</span></td>
</tr></table>
<div class="ft"><b>Matrícula {{ $im['matricula'] ?? '-' }}</b> · {{ $im['cartorio'] ?? '' }} · emitido em {{ $emitidoEm }}</div>

<p class="titulo-doc">Leitura da matrícula{{ filled($im['matricula'] ?? null) ? ' '.$im['matricula'] : '' }}</p>
<p class="mut">{{ $im['cartorio'] ?? 'Cartório não identificado' }} · leitura #{{ $leitura->id }} · emitida em {{ $emitidoEm }}</p>
<p><strong>{{ count($dados['onus_vigentes'] ?? []) }} ônus vigente(s) identificado(s) na leitura.</strong> Confira os atos, alertas e o documento original abaixo.</p>
@include('reports.partials._procedencia', ['fonteResultado' => 'Documento da matrícula arquivado; leitura automática por IA', 'dataResultado' => $emitidoEm, 'procedenciaResultado' => 'Data da leitura, não atualização da certidão; os atos mantêm suas datas no detalhamento'])

@include('reports.matricula._leitura-corpo', ['dados' => $dados, 'alertas' => $alertas, 'visualizacao' => $visualizacao])

<p class="nota" style="margin-top:6mm;">Leitura automática feita por inteligência artificial sobre o documento arquivado pelo cartório. Números de documento, processo e valor só aparecem quando conferidos no trecho do próprio ato.@if($leitura->recusados > 0) {{ $leitura->recusados }} {{ $leitura->recusados === 1 ? 'campo ficou' : 'campos ficaram' }} em branco por não passar nessa conferência.@endif</p>
</body>
</html>
