@extends('admin.layout')

@section('titulo', 'Consultas')

@push('estilos')
    @vite('resources/css/app.css')
@endpush

@section('conteudo')
    <a class="odBotao" href="{{ route('app.admin.consultas') }}">Voltar às Consultas</a>
@endsection

@push('gavetas')
    {{ view('admin.consultas-trilha.index', $dados) }}
@endpush
