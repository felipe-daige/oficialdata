@php use App\Support\Ficha\MarcaFicha; $inicio = MarcaFicha::url('/'); @endphp
{{-- O menu leva às seções do início, na mesma ordem delas (decisão do Felipe, 09/12/2026); no início, o item da seção na tela acende. --}}
<a href="{{ $inicio }}#fichas" data-secao="fichas">Fichas</a>
<a href="{{ $inicio }}#documentos" data-secao="documentos">Consultas avulsas</a>
<a href="{{ $inicio }}#como" data-secao="como">Como funciona</a>
@if (config('app.ficha_compra'))
    <a href="{{ $inicio }}#planos" data-secao="planos">Planos</a>
@endif
