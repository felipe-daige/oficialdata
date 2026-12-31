{{-- Kit da escritura (Ficha do Imóvel): capa com o checklist e os documentos juntados depois dela.
     Reúne documentos, não analisa risco. Protestos é consulta à base nacional, não certidão. --}}
@php
    $confRotulo = ['confere' => 'Confere', 'nao_confere' => 'Não confere', 'nao_verificavel' => 'Não verificável'];
    $confHex = ['confere' => '#047857', 'nao_confere' => '#b91c1c', 'nao_verificavel' => '#d97706'];
    $emitidos = count(array_filter($documentos, fn ($d) => $d['emitida']));
    $temProtestos = collect($documentos)->contains('chave', 'protestos');
@endphp
@extends('reports.relatorio.layout')
@section('titulo', 'Kit da escritura')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')

@push('estilos')
@include('reports.relatorio._editorial-estilos')
<style>
.aviso-kit { background-color: #e8f0fb; border-left: 3pt solid #1e4679; padding: 4mm; margin: 4mm 0 6mm; color: #12305a; page-break-inside: avoid; }
.aviso-kit p { margin: 0; }
</style>
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('rodape_identidade')
Matrícula {{ $imovel['matricula'] ?? '-' }} · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endsection
@section('conteudo')
@include('reports.relatorio._editorial-abertura', ['edicao' => 'KIT DA ESCRITURA', 'nomeAbertura' => 'Matrícula '.($imovel['matricula'] ?? '-'),
    'documentoAbertura' => ($imovel['cartorio'] ?? '-').'º Registro de Imóveis · '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''),
    'abrangenciaAbertura' => $emitidos.' de '.count($documentos).' documentos emitidos'])

<div class="aviso-kit"><p>{{ $aviso }} Os documentos estão juntados depois desta página, na ordem da lista.</p></div>

@include('reports.relatorio._secao', ['numero' => 1, 'titulo' => 'Documentos para a escritura'])
<table class="table"><thead><tr><th style="width:34%">Documento</th><th style="width:24%">Órgão</th><th style="width:20%">Em nome de</th><th class="center" style="width:22%">Situação</th></tr></thead><tbody>
@foreach($documentos as $d)
    <tr><td>{{ $d['documento'] }}@if($d['emissao'])<div class="nota">Emitida em {{ $d['emissao'] }}</div>@endif</td>
        <td>{{ $d['orgao'] }}</td>
        <td>{{ $d['pessoa'] ?? 'Imóvel' }}@if(filled($d['vinculo'] ?? null))<div class="nota">{{ $d['vinculo'] }}, achado na matrícula</div>@endif</td>
        <td class="center"><span class="badge" style="background-color: {{ $d['emitida'] ? '#047857' : '#d97706' }}">{{ $d['emitida'] ? 'Emitida' : 'Não emitida' }}</span>
            <div class="nota">{{ $d['resultado'] }}</div>@if($d['orientacao'])<div class="nota">{{ $d['orientacao'] }}</div>@endif</td></tr>
@endforeach
</tbody></table>
@if($temProtestos)
<p class="nota">A consulta nacional de protestos não é certidão do tabelionato de protestos. Se o tabelião pedir a certidão, peça no tabelionato da cidade de quem vende.</p>
@endif
@if(($pessoasFora ?? []) !== [])
<h3>Ficaram de fora</h3>
@foreach($pessoasFora as $f)
    @php
        $quemFora = $f['nome'].(filled($f['documento'] ?? null) ? ' ('.(\App\Support\Documento::formatar((string) $f['documento']) ?? $f['documento']).')' : '').(filled($f['vinculo'] ?? null) ? ', '.$f['vinculo'] : '');
    @endphp
    <p class="nota">{{ $quemFora }}: {{ $f['motivo_texto'] }}.</p>
@endforeach
@endif
@php $secao = 1; @endphp
@if(($processosOnus ?? []) !== [])
@include('reports.relatorio._secao', ['numero' => ++$secao, 'titulo' => 'Processos dos ônus'])
@include('reports.relatorio._processos-onus', ['processosOnus' => $processosOnus])
@endif

@if(! empty($conferencia['vendedores']))
@include('reports.relatorio._secao', ['numero' => ++$secao, 'titulo' => 'Vendedor e matrícula'])
<table class="table"><thead><tr><th style="width:44%">Vendedor informado</th><th style="width:26%">Documento</th><th class="center" style="width:30%">Na matrícula</th></tr></thead><tbody>
@foreach((array) $conferencia['vendedores'] as $v)
    <tr><td>{{ $v['nome'] ?: '-' }}</td><td><x-documento-pdf :valor="$v['documento']" /></td>
        <td class="center"><span class="badge" style="background-color: {{ $confHex[$v['resultado']] ?? '#6b7280' }}">{{ $confRotulo[$v['resultado']] ?? $v['resultado'] }}</span>
        @if(($v['resultado'] ?? '') === 'nao_confere')<div class="nota">O nome ou o documento não bate com o proprietário na matrícula. Confira antes de assinar.</div>@endif</td></tr>
@endforeach
</tbody></table>
@foreach((array) ($conferencia['nao_informados'] ?? []) as $dono)
    <p class="nota">{{ $dono['nome'] }} (<x-documento-pdf :valor="$dono['documento']" />) consta como dono na matrícula e não foi informado como vendedor. A venda exige a assinatura de todos os donos.@if(in_array($dono['documento'] ?? null, $consultadosMatricula ?? [], true)) Juntamos as certidões dele nesta pasta.@endif</p>
@endforeach
@endif
@endsection
