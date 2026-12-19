<template data-esqueleto="relatorios">
    <header class="a-cab vt-cab"><div><h1>Relatórios</h1><p>Consultamos vários órgãos de uma vez e explicamos o resultado.</p></div></header>
    <div class="esq-pagina vt-tela" aria-hidden="true">
        <div class="rl-cards">
            @for ($i = 0; $i < 6; $i++)
                <div class="rl-card">
                    <div class="rl-card__palco esq-palco"></div>
                    <div class="rl-card__corpo">
                        <span class="esq esq-tit"></span>
                        <span class="esq esq-linha esq-longa"></span>
                        <span class="esq esq-linha esq-media"></span>
                        <span class="esq esq-linha esq-longa"></span>
                        <div class="rl-card__pe"><span class="esq esq-selo"></span><span class="esq esq-btn esq-selo"></span></div>
                    </div>
                </div>
            @endfor
        </div>
    </div>
</template>

<template data-esqueleto="consultas">
    <header class="a-cab vt-cab"><div><h1>Consultas</h1><p>Certidões, matrícula e pesquisas, uma de cada vez.</p></div></header>
    <div class="esq-pagina vt-tela" aria-hidden="true">
        @foreach ([8, 7] as $folhas)
            <section class="cs-grupo">
                <span class="esq esq-rot"></span>
                <ul class="cs-folhas">
                    @for ($i = 0; $i < $folhas; $i++)
                        <li>
                            <div class="cs-folha">
                                <span class="cs-folha__marca esq esq-ico"></span>
                                <span class="cs-folha__texto esq-pilha"><span class="esq esq-linha esq-longa"></span><span class="esq esq-linha esq-media"></span></span>
                                <span class="cs-folha__preco"><span class="esq esq-linha esq-metade"></span></span>
                                <span class="cs-folha__prazo"><span class="esq esq-linha esq-data"></span></span>
                            </div>
                        </li>
                    @endfor
                </ul>
            </section>
        @endforeach
    </div>
</template>

<template data-esqueleto="pedidos">
    <header class="a-cab vt-cab"><div><h1>Meus pedidos</h1><p>Tudo o que a conta já pediu, com a situação de agora.</p></div></header>
    <div class="esq-pagina vt-tela" aria-hidden="true">
        <div class="pd-filtros">
            @for ($i = 0; $i < 4; $i++)
                <span class="esq esq-selo"></span>
            @endfor
        </div>
        <div class="pd-tabela">
            @for ($i = 0; $i < 7; $i++)
                <div class="pd-linha">
                    <span class="pd-linha__pedido"><span class="esq esq-ico"></span><span class="pd-linha__nome esq-pilha"><span class="esq esq-linha esq-longa"></span><span class="esq esq-linha esq-metade"></span></span></span>
                    <span class="pd-linha__alvo"><span class="esq esq-linha esq-longa"></span></span>
                    <span class="pd-linha__onde"><span class="esq esq-linha esq-media"></span></span>
                    <span class="pd-linha__situacao"><span class="esq esq-selo"></span></span>
                    <span class="pd-linha__data"><span class="esq esq-linha esq-data"></span></span>
                </div>
            @endfor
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
            <ul class="fi-assinaturas">
                @for ($i = 0; $i < 4; $i++)
                    <li class="fi-assinatura">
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
