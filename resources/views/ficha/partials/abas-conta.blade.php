@php use App\Support\Ficha\MarcaFicha; @endphp
<nav class="fi-conta__abas" aria-label="Minha conta">
    <a href="{{ MarcaFicha::url('/conta/pedidos') }}" @if ($aba === 'pedidos') aria-current="page" @endif>Meus pedidos</a>
    <a href="{{ MarcaFicha::url('/conta/plano') }}" @if ($aba === 'plano') aria-current="page" @endif>Meu plano</a>
    <a href="{{ MarcaFicha::url('/conta/equipe') }}" @if ($aba === 'equipe') aria-current="page" @endif>Equipe</a>
    @if (app(\App\Services\Ficha\LoginFicha::class)->admin(auth()->user()))
        <a href="{{ MarcaFicha::url('/conta/admin/pedidos') }}" @if ($aba === 'admin') aria-current="page" @endif>Todos os pedidos</a>
    @endif
</nav>
