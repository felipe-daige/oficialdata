@extends('reports.layout')

@section('titulo', 'Dossiê — '.($participante->razao_social ?: $participante->documento))
@section('rodape_hash', \App\Support\PdfReport::hashDocumento('part', $participante->id, $participante->documento))
@section('meta')
    <div><x-documento-pdf :valor="$participante->documento" /></div>
@endsection

@section('capa')
    @include('reports.dossie._capa', ['alvo' => $participante, 'score' => $score ?? [], 'papel' => 'PARTICIPANTE'])
@endsection

@push('estilos')
    @include('reports.dossie._estilos')
@endpush

@section('conteudo')
    @include('reports.dossie._bloco')
@endsection
