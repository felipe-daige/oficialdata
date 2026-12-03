@extends('ficha.layout')

@php
    use App\Support\Ficha\MarcaFicha;
    $venda = (bool) config('app.ficha_compra');
    // Textos da LP v1 (Felipe, 02/12/2026). Cor e ícone por ficha à venda; as outras entram na lista "em breve".
    $cartoes = [
        'posso-comprar' => ['menta', 'casa', 'Para quem vai comprar', 'Antes de dar o sinal, entenda o imóvel e o que merece atenção na negociação.'],
        'pronto-para-anunciar' => ['ceu', 'chave', 'Para quem vai vender', 'Descubra pendências que podem dificultar a venda, antes de colocar o imóvel no mercado.'],
        'imoveis-da-pessoa' => ['pessego', 'lupa', 'Para quem precisa localizar', 'Encontre vínculos de um CPF ou CNPJ com imóveis nos estados que você escolher.'],
        'kit-da-escritura' => ['menta', 'casa', 'Para quem vai comprar', 'Documentos reunidos para a etapa de formalização da venda.'],
        'posso-alugar' => ['ceu', 'chave', 'Para quem vai alugar', 'Informações para avaliar inquilino e fiador antes de uma locação.'],
        'vigia-ate-a-escritura' => ['pessego', 'olho', 'Para quem vai comprar', 'Acompanhamento do período entre a negociação e a assinatura.'],
    ];
    [$abertas, $emBreve] = collect($produtos)->partition('disponivel');
@endphp

@section('conteudo')
    <section class="fi-hero">
        <div class="fi-largura fi-hero__grade">
            <div>
                <p class="fi-sobre fi-hero__sobre">Consulta imobiliária online</p>
                <h1>Confira um imóvel antes de fechar negócio.</h1>
                <p class="fi-hero__apoio">Matrícula, processos, protestos e dívidas do vendedor, e IPTU onde atendido, reunidos em um relatório claro.</p>
                <form class="fi-busca" method="GET" action="{{ MarcaFicha::url('/') }}">
                    <label for="ficha-escolha">O que você quer conferir?</label>
                    <div class="fi-busca__caixa">
                        @include('ficha.partials.icone', ['nome' => 'lupa', 'classe' => 'fi-busca__lupa'])
                        <select id="ficha-escolha" name="ficha">
                            @foreach ($abertas as $p)
                                <option value="{{ $p['slug'] }}">{{ $p['nome'] }}</option>
                            @endforeach
                        </select>
                        <button type="submit">Consultar<span class="fi-busca__seta">@include('ficha.partials.icone', ['nome' => 'seta', 'traco' => '2'])</span></button>
                    </div>
                </form>
                <p class="fi-hero__links">
                    <a href="#fichas">Ver tipos de ficha</a>
                    <a href="{{ MarcaFicha::url('/certidoes') }}">Ver documentos avulsos</a>
                </p>
            </div>

            <figure class="fi-exemplo" aria-label="Exemplo ilustrativo de uma ficha">
                <figcaption class="fi-exemplo__topo"><span>{{ MarcaFicha::NOME }}</span><span>Exemplo ilustrativo</span></figcaption>
                <div class="fi-exemplo__corpo">
                    <p class="fi-exemplo__titulo">Posso comprar?</p>
                    <p class="fi-exemplo__apoio">Imóvel e vendedor, na mesma ficha.</p>
                    <div class="fi-exemplo__barra" aria-hidden="true"><span class="ok"></span><span class="atencao"></span><span class="analise"></span></div>
                    <ul class="fi-exemplo__itens">
                        <li><span class="fi-exemplo__icone ok">@include('ficha.partials.icone', ['nome' => 'certo-circulo'])</span><span><strong>Matrícula do imóvel</strong>Leitura e explicação da matrícula</span><em class="ok">Conferido</em></li>
                        <li><span class="fi-exemplo__icone atencao">@include('ficha.partials.icone', ['nome' => 'alerta'])</span><span><strong>Situação do vendedor</strong>Processos, protestos e dívidas</span><em class="atencao">Atenção</em></li>
                        <li><span class="fi-exemplo__icone analise">@include('ficha.partials.icone', ['nome' => 'relogio'])</span><span><strong>IPTU</strong>Nas cidades atendidas</span><em class="analise">Em análise</em></li>
                    </ul>
                </div>
                <p class="fi-exemplo__pe">@include('ficha.partials.icone', ['nome' => 'documento', 'traco' => '1.5'])<span><strong>Informação que vira decisão.</strong>Relatório em PDF, com os pontos de atenção explicados</span></p>
            </figure>
        </div>
    </section>

    <ul class="fi-largura fi-garantias">
        <li>@include('ficha.partials.icone', ['nome' => 'documento'])Relatório em PDF</li>
        <li>@include('ficha.partials.icone', ['nome' => 'dinheiro'])Valor exibido antes do Pix</li>
        <li>@include('ficha.partials.icone', ['nome' => 'lista'])Acompanhe em Meus pedidos</li>
    </ul>

    <section class="fi-secao" id="fichas" aria-labelledby="titulo-fichas">
        <div class="fi-largura">
            <p class="fi-sobre">Cada situação, uma ficha</p>
            <h2 id="titulo-fichas">Em que momento você está?</h2>
            <p class="fi-secao__apoio">Escolha pelo que você precisa resolver. A gente organiza as informações.</p>
            <ul class="fi-cartoes">
                @foreach ($abertas as $p)
                    @php([$cor, $icone, $momento, $texto] = $cartoes[$p['slug']])
                    <li class="fi-cartao fi-cartao--{{ $cor }}">
                        <span class="fi-cartao__icone">@include('ficha.partials.icone', ['nome' => $icone, 'traco' => '1.5'])</span>
                        <p class="fi-sobre">{{ $momento }}</p>
                        <h3><a href="{{ MarcaFicha::url('/produtos/'.$p['slug']) }}">{{ $p['nome'] }}</a></h3>
                        <p>{{ $texto }}</p>
                        <p class="fi-cartao__pe" aria-hidden="true">Conhecer esta ficha @include('ficha.partials.icone', ['nome' => 'seta', 'traco' => '2'])</p>
                    </li>
                @endforeach
            </ul>
            @unless ($venda)
                <p class="fi-secao__nota">Conheça as fichas. Os pedidos ainda não estão abertos.</p>
            @endunless
        </div>
    </section>

    <section class="fi-secao fi-secao--menta" aria-labelledby="titulo-avulsas">
        <div class="fi-largura fi-dupla">
            <div>
                <p class="fi-sobre">Documentos avulsos</p>
                <h2 id="titulo-avulsas">Já sabe qual documento precisa?</h2>
                <p class="fi-secao__apoio">Vá direto ao documento, sem contratar uma ficha. Para entregar ao banco, ao cartório ou a quem pediu.</p>
                <a class="fi-botao" href="{{ MarcaFicha::url('/certidoes') }}">Encontrar meu documento</a>
            </div>
            <div>
                <ul class="fi-linhas">
                    @foreach ($certidoes as $certidao)
                        <li><a href="{{ MarcaFicha::url('/certidoes') }}">@include('ficha.partials.icone', ['nome' => 'documento'])<strong>{{ $certidao['nome'] }}</strong>@include('ficha.partials.icone', ['nome' => 'seta', 'classe' => 'fi-linhas__seta'])</a></li>
                    @endforeach
                </ul>
                <p class="fi-secao__nota">Disponibilidade conforme o cartório e a cobertura da cidade.</p>
            </div>
        </div>
    </section>

    <section class="fi-secao" id="como-funciona" aria-labelledby="titulo-como">
        <div class="fi-largura">
            <p class="fi-sobre">Do pedido ao resultado</p>
            <h2 id="titulo-como">Um caminho simples, sem surpresas.</h2>
            <ol class="fi-passos">
                <li><h3>Escolha o que precisa</h3><p>Confira o que está incluído e informe os dados do imóvel ou da pessoa pesquisada.</p></li>
                <li><h3>Confira o valor e pague por Pix</h3><p>Você conhece o valor antes do pagamento, com a taxa do cartório separada.</p></li>
                <li><h3>Acompanhe e receba</h3><p>Acesse seus pedidos pelo link enviado ao e-mail e receba sua ficha em PDF.</p></li>
            </ol>
        </div>
    </section>

    @if ($venda && $planos->isNotEmpty())
        <section class="fi-secao fi-secao--menta" id="planos" aria-labelledby="titulo-planos">
            <div class="fi-largura">
                <p class="fi-sobre">Planos</p>
                <h2 id="titulo-planos">Para quem confere imóvel todo mês.</h2>
                <p class="fi-secao__apoio">Você paga a mensalidade e recebe mais do que isso em crédito para os relatórios, com desconto em todo pedido. A taxa do cartório é sempre à parte.</p>
                <ul class="fi-fichas fi-fichas--planos fi-planos-inicio">
                    @foreach ($planos as $plano)
                        <li class="fi-ficha fi-plano">
                            @include('ficha.partials.plano', ['plano' => $plano, 'nivel' => 'h3'])
                            <a class="fi-botao" href="{{ MarcaFicha::url('/planos?plano='.$plano->codigo) }}">Assinar</a>
                        </li>
                    @endforeach
                </ul>
                <p class="fi-secao__nota">Sem fidelidade. O crédito que sobra passa para o mês seguinte. <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">Como funciona o plano</a></p>
            </div>
        </section>
    @endif

    @if ($emBreve->isNotEmpty())
        <section class="fi-secao" aria-labelledby="titulo-breve">
            <div class="fi-largura fi-dupla">
                <div>
                    <p class="fi-sobre">Estamos preparando</p>
                    <h2 id="titulo-breve">Outros passos também merecem uma ficha.</h2>
                    <p class="fi-secao__apoio">Novas soluções para a locação, a escritura e tudo o que acontece no caminho.</p>
                </div>
                <ul class="fi-linhas">
                    @foreach ($emBreve as $p)
                        <li><a href="{{ MarcaFicha::url('/produtos/'.$p['slug']) }}">@include('ficha.partials.icone', ['nome' => $cartoes[$p['slug']][1]])<span><strong>{{ $p['nome'] }}</strong>{{ $cartoes[$p['slug']][3] }}</span><span class="fi-selo fi-selo--neutro">Em breve</span></a></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    @unless ($venda)
        <section class="fi-chamada" aria-labelledby="titulo-pro">
            <div class="fi-largura fi-chamada__linha">
                @include('ficha.partials.icone', ['nome' => 'predio', 'traco' => '1.5'])
                <div>
                    <h2 id="titulo-pro">Conta profissional, em breve</h2>
                    <p>Uma proposta para imobiliárias e profissionais que fazem consultas com frequência.</p>
                </div>
            </div>
        </section>
    @endunless
@endsection
