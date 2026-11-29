{{-- Guia das APIs OficialData: o PDF CANÔNICO da API (28/11/2026; substituiu a proposta e o guia de
     cartório). Todas as APIs abertas, por área e por órgão, com a logo oficial de cada órgão. Com
     `$comPrecos = false` sai a cópia sem valores, para o parceiro que revende. Dados de
     `App\Services\Api\GuiaApisPdf`: nenhum número digitado aqui. Texto lido por cliente: sem
     travessão. A execução do cartório não é citada. --}}
@extends('reports.layout')

@php
    $tituloGuia = 'Guia das APIs OficialData';
    $metaCapa = array_filter([
        'Data' => $hoje,
        'Catálogo' => $totalApis.' consultas por API',
        'Origens' => count($orgaos).' órgãos e tribunais',
        'Documentação' => $base.'/docs',
        'Contato' => $email,
    ]);
@endphp

@section('titulo', $tituloGuia)
@section('rodape_emissor', 'OficialData')
@section('rodape_conteudo')
    @include('api_docs.partials.guia._rodape')
@endsection
@section('cabecalho')
    @include('api_docs.partials.guia._cabecalho', ['tituloGuia' => $tituloGuia])
@endsection

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'GUIA DE INTEGRAÇÃO',
        'nome' => 'APIs OficialData',
        'documento' => null,
        'selo' => ['rotulo' => 'CONSULTAS OFICIAIS', 'valor' => $totalApis.' APIs'],
        'meta' => $metaCapa,
    ])
@endsection

@push('estilos')
@include('api_docs.partials.guia._estilos')
@include('api_docs.partials.guia._estilos-catalogo')
@endpush

@section('conteudo')
    @include('api_docs.partials.guia._corpo')

@endsection
