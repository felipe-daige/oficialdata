{{-- Lado escuro das telas de conta (só no computador): o que a pessoa encontra depois de entrar. --}}
@php use App\Support\Ficha\MarcaFicha; @endphp
<aside class="fi-tela__lado">
    <a class="fi-marca" href="{{ MarcaFicha::url('/') }}" aria-label="{{ MarcaFicha::NOME }}, início">
        @include('ficha.partials.icone', ['nome' => 'marca', 'classe' => 'fi-marca__icone', 'traco' => '1.5'])
        <span class="fi-marca__nome">{{ MarcaFicha::NOME }}<small>{{ MarcaFicha::ASSINATURA }}</small></span>
    </a>
    <div>
        <h2>Seus pedidos e suas fichas, num lugar só.</h2>
        <p class="fi-hero__apoio">Acompanhe cada pedido, baixe o PDF quando ficar pronto e use o crédito do seu plano.</p>
        <figure class="fi-exemplo" aria-label="Exemplo da lista de pedidos">
            <div class="fi-exemplo__folha">
                <figcaption class="fi-exemplo__topo"><strong>Meus pedidos</strong><span>Exemplo</span></figcaption>
                <ul class="fi-tela__pedidos">
                    <li class="fi-tom--verde"><span><strong>Posso comprar?</strong>Matrícula 48.213, São Paulo</span><em>Pronta</em></li>
                    <li class="fi-tom--info"><span><strong>Quais imóveis essa pessoa tem?</strong>Busca em SP e MG</span><em>Em produção</em></li>
                    <li class="fi-tom--amarelo"><span><strong>Pronto para anunciar</strong>Matrícula 17.902, Belo Horizonte</span><em>Aguardando Pix</em></li>
                </ul>
            </div>
        </figure>
    </div>
    <p>CNPJ {{ \App\Support\Marca::cnpj() }}</p>
</aside>
