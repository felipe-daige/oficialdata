{{-- Lado escuro das telas de conta (só no computador): título forte e uma imagem grande. --}}
@php use App\Support\Ficha\MarcaFicha; @endphp
<aside class="fi-tela__lado">
    <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
        @include('ficha.partials.logo')
        <small class="fi-marca__assina">{{ MarcaFicha::ASSINATURA }}</small>
    </a>
    <div>
        <h2>Seus pedidos e suas fichas, num lugar só.</h2>
        <p class="fi-hero__apoio">Acompanhe cada pedido, baixe o PDF quando ficar pronto e use o crédito do seu plano.</p>
        {{-- Imagem grande no lugar do exemplo de pedidos (revisão do Vinícius, 10/12/2026: "imagem forte"). --}}
        <img class="fi-tela__imagem" src="{{ MarcaFicha::url('images/ficha/conta.webp') }}?v={{ filemtime(public_path('images/ficha/conta.webp')) }}" alt="" width="440" height="440">
    </div>
    <p>CNPJ {{ \App\Support\Marca::cnpj() }}</p>
</aside>
