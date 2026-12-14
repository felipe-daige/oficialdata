@foreach (['relatorios' => 'false', 'pedido' => 'true'] as $desenho => $aberto)
    <template data-esqueleto="{{ $desenho }}">
        <header class="a-cab a-cab--linha">
            <h1>Meus relatórios</h1>
        </header>
        <div class="esq-pagina a-fichario" data-aberto="{{ $aberto }}" aria-hidden="true">
            <div class="a-lista">
                <div class="a-filtros-relatorios">
                    <span class="a-busca esq esq-btn"></span>
                    <div class="a-abas esq-abas">
                        @for ($i = 0; $i < 3; $i++)
                            <span class="esq esq-selo"></span>
                        @endfor
                    </div>
                </div>
                <section>
                    <div class="a-lista__grupo esq esq-rot"></div>
                    <ul>
                        @for ($i = 0; $i < 5; $i++)
                            <li>
                                <div class="a-item" @if ($i === 0) aria-current="true" @endif>
                                    <span class="esq esq-ico"></span>
                                    <div class="a-item__texto esq-pilha">
                                        <span class="esq esq-linha esq-longa"></span>
                                        <span class="esq esq-linha esq-metade"></span>
                                    </div>
                                    <div class="a-item__lado">
                                        <span class="esq esq-selo"></span>
                                        <span class="esq esq-linha esq-metade"></span>
                                    </div>
                                </div>
                            </li>
                        @endfor
                    </ul>
                </section>
            </div>
            <div class="a-detalhe">
                <span class="a-voltar esq esq-linha"></span>
                @include('ficha.partials.esqueleto-ficha')
            </div>
        </div>
    </template>
@endforeach

<template data-esqueleto="pedidos">
    <header class="a-cab a-cab--linha">
        <h1>Meus pedidos</h1>
        <span class="a-busca esq esq-btn" aria-hidden="true"></span>
    </header>
    <div class="esq-pagina a-historico" aria-hidden="true">
        <div class="a-abas esq-abas">
            @for ($i = 0; $i < 3; $i++)
                <span class="esq esq-selo"></span>
            @endfor
        </div>
        @foreach ([4, 3] as $linhas)
            <section class="a-mes">
                <div class="esq-mes">
                    <span class="esq esq-rot"></span>
                    <span class="esq esq-linha esq-data"></span>
                </div>
                <ul>
                    @for ($i = 0; $i < $linhas; $i++)
                        <li>
                            <div class="a-hist">
                                <span class="a-item__icone esq esq-ico"></span>
                                <div class="a-item__texto esq-pilha">
                                    <span class="esq esq-linha esq-media"></span>
                                    <span class="esq esq-linha esq-metade"></span>
                                </div>
                                <span class="a-hist__selo esq esq-selo"></span>
                                <span class="a-hist__data esq esq-linha esq-data"></span>
                                <span class="a-hist__valor esq esq-linha esq-data"></span>
                                <span class="a-hist__seta esq esq-linha"></span>
                            </div>
                        </li>
                    @endfor
                </ul>
            </section>
        @endforeach
    </div>
</template>

<template data-esqueleto="certidoes">
    <header class="a-cab a-cab--linha esq-cab-docs">
        <h1>Certidões e pesquisas</h1>
        <div class="a-docs-abas esq-abas" aria-hidden="true">
            @for ($i = 0; $i < 3; $i++)
                <span class="esq esq-selo"></span>
            @endfor
        </div>
    </header>
    <div class="esq-pagina a-docs-tela" aria-hidden="true">
        <div class="a-doc-catalogo">
            <ul class="a-docs">
                @for ($i = 0; $i < 9; $i++)
                    <li>
                        <div class="a-doc-tile">
                            <span class="esq esq-ico"></span>
                            <span class="esq esq-linha esq-longa"></span>
                            <span class="esq esq-linha esq-metade"></span>
                        </div>
                    </li>
                @endfor
            </ul>
            <div class="a-doc-detalhe">
                <section class="a-doc-resumo">
                    <span class="esq esq-ico esq-emblema"></span>
                    <span class="esq esq-tit esq-longa"></span>
                    <span class="esq esq-selo"></span>
                    <div class="esq-pilha">
                        <span class="esq esq-linha esq-metade"></span>
                        <span class="esq esq-linha esq-media"></span>
                        <span class="esq esq-linha esq-longa"></span>
                    </div>
                    <div class="a-doc-condicoes esq-condicoes">
                        <span class="esq esq-chip"></span>
                        <span class="esq esq-chip"></span>
                    </div>
                    <span class="esq esq-linha esq-longa"></span>
                    <span class="esq esq-btn"></span>
                </section>
            </div>
        </div>
    </div>
</template>

<template data-esqueleto="plano">
    <header class="a-cab a-cab--linha">
        <h1>Plano e crédito</h1>
    </header>
    <div class="esq-pagina" aria-hidden="true">
        <div class="a-sem-plano">
            <div class="a-sem-plano__faixa esq-plano-faixa">
                <div class="a-plano-hero__principal">
                    <span class="esq esq-rot"></span>
                    <span class="esq esq-tit"></span>
                </div>
                <div class="esq-abas a-abas">
                    <span class="esq esq-selo"></span>
                    <span class="esq esq-selo"></span>
                    <span class="esq esq-selo"></span>
                </div>
            </div>
            <ul class="a-planos-area">
                @for ($i = 0; $i < 4; $i++)
                    <li>
                        <span class="esq esq-linha esq-metade"></span>
                        <span class="esq esq-tit"></span>
                        <span class="esq esq-plano-credito"></span>
                        <span class="esq esq-linha esq-media"></span>
                        <span class="esq esq-linha esq-metade"></span>
                        <span class="esq esq-btn"></span>
                    </li>
                @endfor
            </ul>
        </div>
        <div class="a-plano-linha">
            <div class="a-saldo-cartao">
                <span class="esq esq-ico"></span>
                <div class="esq-pilha">
                    <span class="esq esq-rot"></span>
                    <span class="esq esq-tit"></span>
                    <span class="esq esq-linha esq-metade"></span>
                </div>
            </div>
        </div>
    </div>
</template>

<template data-esqueleto="generico">
    <div class="esq-pagina esq-formulario" aria-hidden="true">
        <span class="esq esq-tit"></span>
        <span class="esq esq-linha esq-longa"></span>
        <span class="esq esq-linha esq-media"></span>
        @for ($i = 0; $i < 3; $i++)
            <span class="esq esq-rot"></span>
            <span class="esq esq-btn"></span>
        @endfor
        <span class="esq esq-formulario-caixa"></span>
    </div>
</template>

<template data-esqueleto="ficha">
    @include('ficha.partials.esqueleto-ficha')
</template>
