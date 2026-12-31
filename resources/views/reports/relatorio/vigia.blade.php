{{-- Vigia até a escritura (Ficha do Imóvel): relatório final do acompanhamento, com a matrícula juntada depois.
     Acompanhamento, não parecer: sem semáforo. Nunca CPF/CNPJ do vendedor nos avisos. --}}
@php
    $parciais = collect($rodadas)->filter(fn ($r) => $r['nao_conferidas'] !== []);
@endphp
@extends('reports.relatorio.layout')
@section('titulo', 'Vigia até a escritura')
@section('rodape_hash', $hashDoc)
@section('rodape_doc_tipo', 'rel')

@push('estilos')
@include('reports.relatorio._editorial-estilos')
<style>
.aviso-vigia { background-color: #e8f0fb; border-left: 3pt solid #1e4679; padding: 4mm; margin: 4mm 0 6mm; color: #12305a; page-break-inside: avoid; }
.aviso-vigia p { margin: 0; }
</style>
@endpush
@section('fecho')
@include('reports.relatorio._editorial-fecho', ['hashEditorial' => $hashDoc])
@endsection
@section('rodape_identidade')
Matrícula {{ $imovel['matricula'] ?? '-' }} · Pedido #{{ ($marcaPdf ?? null)?->pedido ?? $pedido->id }}
@endsection
@section('conteudo')
@include('reports.relatorio._editorial-abertura', ['edicao' => 'VIGIA ATÉ A ESCRITURA', 'nomeAbertura' => 'Matrícula '.($imovel['matricula'] ?? '-'),
    'documentoAbertura' => ($imovel['cartorio'] ?? '-').'º Registro de Imóveis · '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''),
    'abrangenciaAbertura' => 'De '.($inicioEm ?? '-').' até a escritura em '.($escrituraEm ?: '-')])

<div class="aviso-vigia"><p>{{ $aviso }}@if($vendedores !== []) Vendedor(es) acompanhado(s): {{ implode(', ', $vendedores) }}.@endif</p></div>
@if($encerradoEm)
<p class="nota">Acompanhamento encerrado em {{ $encerradoEm }}, antes da véspera.</p>
@endif

@include('reports.relatorio._secao', ['numero' => 1, 'titulo' => 'Avisos'])
@if($alertas === [])
<p>Nenhuma novidade desde a primeira consulta.</p>
@else
<table class="table"><thead><tr><th style="width:18%">Data</th><th>Aviso</th></tr></thead><tbody>
@foreach($alertas as $a)
    <tr><td>{{ $a['data'] ?? '-' }}</td><td>{{ $a['texto'] }}</td></tr>
@endforeach
</tbody></table>
@endif

@include('reports.relatorio._secao', ['numero' => 2, 'titulo' => 'Matrícula'])
<p>{{ $matricula['texto'] }}</p>

@include('reports.relatorio._secao', ['numero' => 3, 'titulo' => 'Consultas feitas'])
<table class="table"><thead><tr><th style="width:18%">Data</th><th style="width:26%">Consulta</th><th class="center" style="width:16%">Situação</th><th>Não conferido</th></tr></thead><tbody>
@foreach($rodadas as $r)
    <tr><td>{{ $r['data'] ?? '-' }}</td><td>{{ $r['rotulo'] }}</td>
        <td class="center"><span class="badge" style="background-color: {{ $r['situacao'] === 'Completa' ? '#047857' : '#d97706' }}">{{ $r['situacao'] }}</span></td>
        <td>{{ $r['nao_conferidas'] === [] ? '-' : implode(', ', $r['nao_conferidas']) }}</td></tr>
@endforeach
</tbody></table>
@if($parciais->isNotEmpty())
<p class="nota">Consulta parcial: a fonte não respondeu naquele dia e foi repetida. O que não respondeu não foi conferido e não entra como "nada novo".</p>
@endif
<p class="nota">Processos: busca por CPF ou CNPJ no TJ do estado do imóvel e na Justiça Federal da região. Protestos: consulta nacional, não é certidão do tabelionato.</p>

@php $secaoVigia = 3; @endphp
@if(($acompanhados ?? []) !== [] || ($pessoasFora ?? []) !== [])
@include('reports.relatorio._secao', ['numero' => ++$secaoVigia, 'titulo' => 'Pessoas da matrícula'])
@if($acompanhados !== [])
<p>Também acompanhamos, no começo e na véspera, quem a matrícula mostra como dono ou cônjuge: {{ implode('; ', $acompanhados) }}.</p>
@endif
@foreach($pessoasFora as $f)
    @php
        $quemFora = $f['nome'].(filled($f['vinculo'] ?? null) ? ', '.$f['vinculo'] : '');
    @endphp
    <p class="nota">{{ $quemFora }}: {{ $f['motivo_texto'] }}.</p>
@endforeach
@endif
@if(($processosOnus ?? []) !== [])
@include('reports.relatorio._secao', ['numero' => ++$secaoVigia, 'titulo' => 'Processos dos ônus'])
@include('reports.relatorio._processos-onus', ['processosOnus' => $processosOnus])
@endif
@endsection
