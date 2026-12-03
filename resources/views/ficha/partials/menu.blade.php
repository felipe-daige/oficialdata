@php use App\Support\Ficha\MarcaFicha; @endphp
<a href="{{ MarcaFicha::url('/') }}#fichas">Nossas fichas</a>
<a href="{{ MarcaFicha::url('/certidoes') }}">Documentos avulsos</a>
<a href="{{ MarcaFicha::url('/') }}#como-funciona">Como funciona</a>
@if (config('app.ficha_compra'))
    <a href="{{ MarcaFicha::url('/planos') }}">Planos</a>
@endif
