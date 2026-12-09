@php use App\Support\Ficha\MarcaFicha; @endphp
<a href="{{ MarcaFicha::url('/') }}#fichas">Fichas</a>
<a href="{{ MarcaFicha::url('/') }}#como">Como funciona</a>
@if (config('app.ficha_compra'))
    <a href="{{ MarcaFicha::url('/planos') }}">Planos</a>
@endif
<a href="{{ MarcaFicha::url('/certidoes') }}">Consultas avulsas</a>
