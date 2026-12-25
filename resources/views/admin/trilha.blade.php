@extends('admin.layout')

@section('titulo', 'Consultas')

@push('estilos')
    @vite('resources/css/app.css')
@endpush

@section('conteudo')
    <a class="ac" href="{{ route('app.admin.consultas') }}">Voltar às consultas</a>
@endsection

@push('gavetas')
    {{ view('admin.consultas-trilha.index', $dados) }}
@endpush
