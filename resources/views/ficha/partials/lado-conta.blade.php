{{-- Lado escuro das telas de conta (só no computador): título forte e a ficha desenhada subindo da base
     (13/12/2026, no lugar da imagem 3D da pasta). --}}
@php
    use App\Support\Ficha\MarcaFicha;
    // Logado (trocar a senha, convite), a marca leva à área: o site ele não vê (13/12/2026).
    $fiLogado = app(\App\Services\Ficha\LoginFicha::class)->podeEntrar(auth()->user());
@endphp
<aside class="fi-tela__lado">
    <a class="fi-marca" href="{{ MarcaFicha::url($fiLogado ? '/app/relatorios' : '/') }}" aria-label="{{ MarcaFicha::NOME }}, {{ $fiLogado ? 'minha conta' : 'início' }}">
        @include('ficha.partials.logo')
        <small class="fi-marca__assina">{{ MarcaFicha::ASSINATURA }}</small>
    </a>
    <div>
        <h2>Seus pedidos e suas fichas, num lugar só.</h2>
        <p class="fi-hero__apoio">Acompanhe cada pedido, baixe o PDF quando ficar pronto e use o crédito do seu plano.</p>
        <p class="fi-tela__cnpj">CNPJ {{ \App\Support\Marca::cnpj() }}</p>
    </div>
    <div class="fi-tela__palco">@include('ficha.partials.folha-pilha')</div>
</aside>
