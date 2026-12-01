@extends('ficha.layout')

@php
    $momento = [
        'posso-comprar' => 'Para quem vai comprar',
        'kit-da-escritura' => 'Para quem vai comprar',
        'posso-alugar' => 'Para quem vai alugar',
        'pronto-para-anunciar' => 'Para quem vai vender',
        'imoveis-da-pessoa' => 'Para inventário, divórcio ou cobrança',
        'vigia-ate-a-escritura' => 'Para quem vai comprar',
    ];
@endphp

@section('conteudo')
    <section class="fi-abertura">
        <div class="fi-largura fi-abertura__grade">
            <div class="fi-abertura__texto">
                <h1>Antes de fechar negócio, puxe a ficha do imóvel.</h1>
                <p class="fi-abertura__apoio">{{ \App\Support\Ficha\MarcaFicha::FRASE }} Tudo explicado em português simples, para quem compra, vende ou aluga.</p>
                <a class="fi-botao" href="#produtos">Ver o que dá para conferir</a>
            </div>

            <figure class="fi-exemplo" aria-label="Exemplo de ficha de um imóvel">
                <figcaption class="fi-exemplo__cabeca">
                    <span class="fi-exemplo__rotulo">Ficha de exemplo</span>
                    <span class="fi-exemplo__imovel">Apartamento em Campinas, SP</span>
                    <span class="fi-exemplo__matricula">Matrícula 12.345, 2º Registro de Imóveis</span>
                </figcaption>
                <dl class="fi-exemplo__linhas">
                    <div><dt>Quem é o dono</dt><dd class="fi-ok">Confere com o vendedor</dd></div>
                    <div><dt>Penhora ou hipoteca</dt><dd class="fi-ok">Nenhuma</dd></div>
                    <div><dt>IPTU</dt><dd class="fi-ok">Em dia</dd></div>
                    <div><dt>Processos do vendedor</dt><dd class="fi-atencao">1 para olhar com calma</dd></div>
                </dl>
                <span class="fi-carimbo" aria-hidden="true">Conferido</span>
            </figure>
        </div>
    </section>

    <section class="fi-secao" id="produtos" aria-labelledby="titulo-produtos">
        <div class="fi-largura">
            <h2 id="titulo-produtos">O que você quer saber?</h2>
            <ul class="fi-fichas">
                @foreach ($produtos as $produto)
                    <li class="fi-ficha">
                        <p class="fi-ficha__momento">{{ $momento[$produto['slug']] ?? '' }}</p>
                        <h3 class="fi-ficha__nome">
                            <a href="{{ \App\Support\Ficha\MarcaFicha::url('/produtos/'.$produto['slug']) }}">{{ $produto['nome'] }}</a>
                        </h3>
                        <p class="fi-ficha__pergunta">{{ $produto['pergunta'] }}</p>
                        @unless ($produto['disponivel'])
                            <span class="fi-selo" style="background-color: #FCEFD6; color: #7A4B0A;">Em breve</span>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="fi-secao fi-secao--avulsas" aria-labelledby="titulo-avulsas">
        <div class="fi-largura">
            <h2 id="titulo-avulsas">Só precisa de um documento?</h2>
            <p class="fi-secao__apoio">Peça a certidão avulsa, sem relatório.</p>
            <ul class="fi-avulsas">
                @foreach ($certidoes as $certidao)
                    <li><strong>{{ $certidao['nome'] }}</strong><span>{{ $certidao['descricao'] }}</span></li>
                @endforeach
            </ul>
            <a class="fi-link" href="{{ \App\Support\Ficha\MarcaFicha::url('/certidoes') }}">Ver as certidões avulsas</a>
        </div>
    </section>
@endsection
