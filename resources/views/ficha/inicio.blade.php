@extends('ficha.layout')

@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $venda = (bool) config('app.ficha_compra');
    [$abertas, $emBreve] = collect($produtos)->partition('disponivel');
    // Com o Posso alugar? aberto, a home fala de compra e de locação; fechado, só de compra.
    $aluga = $abertas->contains('slug', 'posso-alugar');
    $brl = fn (float $v) => PrecosVitrine::brl($v);
    $marca = '<span class="fi-catalogo__marca" aria-hidden="true"><svg viewBox="0 0 12 12"><path d="m2.5 6.2 2.2 2.2 4.8-4.8"/></svg></span>';
@endphp

@section('conteudo')
    <section class="fi-hero" id="topo">
        <div class="fi-largura fi-hero__grade">
            <div class="fi-hero__texto">
                @if ($aluga)
                    <h1>Antes de comprar ou alugar, confira o imóvel e quem assina.</h1>
                    <p class="fi-hero__apoio">Matrícula explicada, pendências do vendedor, crédito do inquilino e IPTU onde atendido. Tudo num PDF com sinal verde, amarelo ou vermelho.</p>
                @else
                    <h1>Antes de dar o sinal, confira o imóvel e o vendedor.</h1>
                    <p class="fi-hero__apoio">Matrícula explicada, processos, protestos e dívidas do vendedor, e IPTU onde atendido. Tudo num PDF com sinal verde, amarelo ou vermelho.</p>
                @endif
                <form class="fi-cta" method="GET" action="{{ MarcaFicha::url('/') }}" data-inicio>
                    <fieldset class="fi-cta__modos">
                        <legend class="fi-sr">O que você vai fazer?</legend>
                        @foreach ($abertas as $p)
                            <label><input type="radio" name="ficha" value="{{ $p['slug'] }}" @checked($loop->first)><span>@include('ficha.partials.icone', ['nome' => $paginas[$p['slug']]['escolha'][1]]){{ $paginas[$p['slug']]['escolha'][0] }}</span></label>
                        @endforeach
                    </fieldset>
                    @if ($venda)
                        @php($primeira = $abertas->first()['slug'])
                        {{-- O botão diz o que acontece; o preço vem logo embaixo, nunca dentro do botão. --}}
                        <label class="fi-cta__rotulo" for="uf-topo" data-preco="rotulo-uf">{{ $paginas[$primeira]['rotulo_uf'] }}</label>
                        <div class="fi-cta__linha">
                            <select id="uf-topo" name="uf" data-uf>
                                <option value="">Escolha o estado</option>
                                @foreach ($ufs as $sigla => $nomeUf)<option value="{{ $sigla }}" @selected($sigla === PrecosVitrine::UF_PADRAO)>{{ $nomeUf }}</option>@endforeach
                            </select>
                            <button class="fi-botao fi-botao--cheio" type="submit"><span data-preco="botao">{{ $paginas[$primeira]['acao'] }}</span>@include('ficha.partials.icone', ['nome' => 'seta'])</button>
                        </div>
                        <p class="fi-cta__preco" aria-live="polite"><strong data-preco="cta-total">A partir de {{ $brl($precos[$primeira]['base']) }}</strong><span data-preco="linha">{{ $brl($precos[$primeira]['base']) }} da ficha + taxa do cartório</span></p>
                    @else
                        <button class="fi-botao fi-botao--cheio" type="submit">Conhecer a ficha</button>
                    @endif
                </form>
                <ul class="fi-selos">
                    @foreach ($venda ? ['Preço na hora', 'Sem criar conta', 'Pix só no fim'] : ['Relatório em PDF', 'Valor antes do Pix'] as $selo)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $selo }}</span></li>@endforeach
                </ul>
            </div>
            {{-- Os exemplos ficam empilhados na mesma célula: trocar a escolha não muda a altura. Só CSS. --}}
            <div class="fi-exemplos">
                @foreach ($abertas as $p)
                    <div data-exemplo="{{ $p['slug'] }}">@include('ficha.partials.exemplo', ['e' => $paginas[$p['slug']]['exemplo'], 'nome' => $p['nome']])</div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="fi-secao fi-oferta" id="fichas" aria-labelledby="titulo-fichas">
        <div class="fi-largura">
            <h2 id="titulo-fichas">O que você pode consultar?</h2>
            <p class="fi-secao__apoio">{{ $aluga ? 'Investigue um imóvel, confira o vendedor ou o inquilino, ou peça um documento do registro de imóveis.' : 'Investigue um imóvel, confira o vendedor ou peça um documento do registro de imóveis.' }}</p>
            @unless ($venda)<p class="fi-secao__nota">Os pedidos ainda não estão abertos.</p>@endunless
            @php($emBreveDocs = collect($documentos)->reject(fn ($d) => $d['disponivel']))
            {{-- Mesmo desenho do "Você poderá consultar" da OficialData, nas cores da Ficha. Aqui os itens são links. --}}
            <div class="fi-catalogo">
                <article>
                    <div class="fi-catalogo__cab"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M3 10l9-7 9 7 M5 9v12h14V9 M9 21v-8h6v8"/></svg><h3>{{ $aluga ? 'Relatórios do imóvel e das pessoas' : 'Relatórios do imóvel e do vendedor' }}</h3></div>
                    <p class="fi-catalogo__uso">{{ $aluga ? 'Ideal para quem vai comprar, alugar, vender ou anunciar.' : 'Ideal para quem vai comprar, vender ou anunciar.' }}</p>
                    <ul>@foreach ($abertas as $p)
                        <li>{!! $marca !!}<a class="fi-catalogo__item" href="{{ MarcaFicha::url('/produtos/'.$p['slug']) }}"><span class="fi-catalogo__nome">{{ $p['nome'] }}</span><span>{{ $paginas[$p['slug']]['resumo_card'] }}</span></a></li>
                    @endforeach</ul>
                </article>
                <article>
                    <div class="fi-catalogo__cab"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 3h9l4 4v14H6z M14 3v5h5 M9 12h7 M9 16h5"/></svg><h3>Consultas e certidões avulsas</h3></div>
                    <p class="fi-catalogo__uso">Ideal para quem já sabe qual documento precisa.</p>
                    <ul>@foreach ($documentos as $doc)
                        @if ($doc['disponivel'])
                            <li>{!! $marca !!}<a class="fi-catalogo__item" href="{{ MarcaFicha::url($venda ? '/documentos/'.$doc['slug'].'/pedir' : '/certidoes') }}"><span class="fi-catalogo__nome">{{ $doc['nome'] }}</span></a></li>
                        @endif
                    @endforeach</ul>
                </article>
                @if ($emBreve->isNotEmpty() || $emBreveDocs->isNotEmpty())
                    <article class="fi-catalogo__futuros">
                        <div class="fi-catalogo__cab"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 3a9 9 0 1 1 0 18 9 9 0 0 1 0-18z M12 7v5l3 2"/></svg><h3>Em breve</h3></div>
                        <p class="fi-catalogo__uso">Novos relatórios e documentos a caminho.</p>
                        <ul>@foreach ($emBreve as $p)
                            <li><span class="fi-catalogo__marca" aria-hidden="true"></span><a class="fi-catalogo__item" href="{{ MarcaFicha::url('/produtos/'.$p['slug']) }}"><span class="fi-catalogo__nome">{{ $p['nome'] }}</span><span>{{ $p['pergunta'] }}</span></a></li>
                        @endforeach
                        @foreach ($emBreveDocs as $doc)
                            <li><span class="fi-catalogo__marca" aria-hidden="true"></span><div class="fi-catalogo__item"><span class="fi-catalogo__nome">{{ $doc['nome'] }}</span><span>{{ $doc['descricao'] }}</span></div></li>
                        @endforeach</ul>
                    </article>
                @endif
            </div>
        </div>
    </section>

    <section class="fi-secao fi-secao--folha" id="como-funciona" aria-labelledby="titulo-como">
        <div class="fi-largura fi-duas fi-duas--como">
            <div>
                <h2 id="titulo-como">Do preço ao PDF, em três passos.</h2>
                <ol class="fi-degraus">
                    @if ($aluga)
                        <li><h3>Escolha a ficha e o estado</h3><p>O valor da ficha e a taxa do cartório, quando houver, aparecem na hora, sem cadastro.</p></li>
                        <li><h3>Informe os dados e pague por Pix</h3><p>Na compra, o número da matrícula está na cópia que o vendedor ou a imobiliária tem. Na locação, basta o CPF ou CNPJ do inquilino. O valor exato aparece antes do pagamento.</p></li>
                    @else
                        <li><h3>Escolha a ficha e o estado</h3><p>O valor da ficha e a taxa do cartório aparecem na hora, sem cadastro.</p></li>
                        <li><h3>Informe os dados e pague por Pix</h3><p>O número da matrícula está na cópia que o vendedor ou a imobiliária tem. O valor exato aparece antes do pagamento.</p></li>
                    @endif
                    <li><h3>Receba a ficha em PDF</h3><p>Acompanhe cada etapa pelo link que chega no seu e-mail.</p></li>
                </ol>
            </div>
            <div class="fi-leitura">
                <h3>Como ler o resultado</h3>
                <ul>
                    <li class="fi-tom--verde"><em>Verde</em><span>Nada encontrado que atrapalhe o negócio.</span></li>
                    <li class="fi-tom--amarelo"><em>Amarelo</em><span>Algo para esclarecer ou negociar antes {{ $aluga ? 'de assinar' : 'do sinal' }}.</span></li>
                    <li class="fi-tom--vermelho"><em>Vermelho</em><span>Algo sério. Fale com um advogado antes de seguir.</span></li>
                </ul>
            </div>
        </div>
    </section>

    <section class="fi-secao" aria-labelledby="titulo-publicos">
        <div class="fi-largura">
            <h2 id="titulo-publicos">Para quem a Ficha do Imóvel foi feita?</h2>
            <ul class="fi-publicos">
                @foreach ([
                    ['compradores', 'Quem vai comprar', 'Confira o imóvel e o vendedor antes de dar o sinal.', 'posso-comprar'],
                    ['vendedores', 'Quem vai vender', 'Descubra quais pendências resolver antes de anunciar.', 'pronto-para-anunciar'],
                    /* "Quem vai vender" já leva ao Pronto para anunciar; com a locação aberta, o card dos corretores leva a ela. */
                    $aluga ? ['corretores', 'Corretores e imobiliárias', 'Confira o inquilino e o fiador antes de fechar a locação.', 'posso-alugar']
                        : ['corretores', 'Corretores e imobiliárias', 'Oriente o proprietário sobre o que precisa regularizar para a venda.', 'pronto-para-anunciar'],
                    ['advogados', 'Advogados', 'Pesquise bens por CPF ou CNPJ e localize indícios de imóveis ligados à pessoa ou empresa.', 'imoveis-da-pessoa'],
                ] as [$imagem, $tituloPublico, $texto, $slug])
                    <li><a href="{{ MarcaFicha::url('/produtos/'.$slug) }}">
                        @php($base = MarcaFicha::url('images/ficha/publicos/'.$imagem.'-imovel'))
                        <img src="{{ $base }}-480.webp" srcset="{{ $base }}-480.webp 480w, {{ $base }}-960.webp 960w" sizes="(min-width: 1000px) 25vw, (min-width: 640px) 50vw, 100vw" width="960" height="640" loading="lazy" decoding="async" alt="">
                        <h3>{{ $tituloPublico }}</h3>
                        <p>{{ $texto }}</p>
                    </a></li>
                @endforeach
            </ul>
        </div>
    </section>

    @if ($venda && $planos->isNotEmpty())
        <section class="fi-secao fi-secao--menta" id="planos" aria-labelledby="titulo-planos">
            <div class="fi-largura">
                <h2 id="titulo-planos">Corretor ou imobiliária? Pague por mês e receba mais crédito.</h2>
                <p class="fi-secao__apoio">O crédito do mês paga qualquer ficha, e cada pedido ainda sai com desconto. A taxa do cartório é sempre à parte.</p>
                <table class="fi-tabela">
                    <thead><tr><th scope="col">Plano</th><th scope="col">Por mês</th><th scope="col">Crédito no mês</th><th scope="col">Em todo pedido</th><th scope="col">Equipe</th><th scope="col"><span class="fi-sr">Assinar</span></th></tr></thead>
                    <tbody>
                        @foreach ($planos as $plano)
                            @php($usuarios = (int) $plano->assentos_inclusos)
                            <tr>
                                <th scope="row">{{ $plano->nome }}</th>
                                <td data-rotulo="Por mês">{{ $brl($plano->preco_mensal_centavos / 100) }}</td>
                                <td data-rotulo="Crédito no mês"><strong>{{ $brl((float) $plano->creditos_inclusos) }}</strong></td>
                                <td data-rotulo="Em todo pedido">{{ (int) ($plano->capability('margem_avulsa')['valor'] ?? 0) }}% de desconto</td>
                                <td data-rotulo="Equipe">{{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</td>
                                <td><a class="fi-link" href="{{ MarcaFicha::url('/planos?plano='.$plano->codigo) }}" aria-label="Assinar o plano {{ $plano->nome }}">Assinar</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="fi-secao__nota">Sem fidelidade. O crédito que sobra passa para o mês seguinte. <a class="fi-link" href="{{ MarcaFicha::url('/planos') }}">Como funciona o plano</a></p>
            </div>
        </section>
    @endif

    <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-duvidas">
        <div class="fi-largura fi-duas">
            <h2 id="titulo-duvidas">Dúvidas antes de pedir</h2>
            <div class="fi-duvidas">
                <details open><summary>Preciso criar conta?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>Não. Você informa seu e-mail no pedido e acompanha pelo link que chega nele. Se quiser ver todos os pedidos juntos, crie uma senha depois com o mesmo e-mail.</p></details>
                <details><summary>Por que a taxa do cartório vem separada?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>É o valor cobrado pelo registro de imóveis, fixado por lei em cada estado. Mostramos antes do Pix e repassamos sem margem.</p></details>
                <details><summary>Quanto tempo leva?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>Depende do cartório e das fontes consultadas. Você acompanha pelo link e recebe um e-mail quando a ficha fica pronta.</p></details>
                <details><summary>A ficha serve para a escritura?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>A ficha é para decidir. A matrícula dela não tem fé pública. Para a escritura, o cartório pede a certidão de inteiro teor.</p></details>
                <details><summary>E se o imóvel tiver mais de um dono?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>O pedido confere um vendedor. Se a matrícula mostrar outro dono, a ficha avisa, porque a venda precisa da assinatura de todos.</p></details>
                @if ($aluga)
                    <details><summary>O inquilino precisa autorizar?@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>Sim. No pedido você confirma que o inquilino autorizou a análise para fins de locação. Sem essa confirmação, o pedido não segue.</p></details>
                @endif
            </div>
        </div>
    </section>

    <section class="fi-hero fi-final" aria-labelledby="titulo-final">
        <div class="fi-largura">
            @if ($venda)
                @if ($aluga)
                    <div><h2 id="titulo-final">Vai comprar ou alugar? Confira antes.</h2><p class="fi-hero__apoio">Escolha a ficha, informe os dados e veja o valor. Você só paga se quiser seguir.</p></div>
                    <a class="fi-botao fi-botao--limao" href="#topo">Escolher a ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @else
                    <div><h2 id="titulo-final">Vai dar o sinal? Confira antes.</h2><p class="fi-hero__apoio">Escolha a ficha, informe o imóvel e veja o valor. Você só paga se quiser seguir.</p></div>
                    <a class="fi-botao fi-botao--limao" href="#topo">Conferir um imóvel @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @endif
            @else
                <div><h2 id="titulo-final">Conta profissional, em breve</h2><p class="fi-hero__apoio">Uma proposta para imobiliárias e profissionais que fazem consultas com frequência.</p></div>
            @endif
        </div>
    </section>

    @if ($venda)
        @include('ficha.partials.precos', ['precos' => collect($precos)->map(fn ($v, $slug) => $v + ['acao' => $paginas[$slug]['acao'], 'rotulo_uf' => $paginas[$slug]['rotulo_uf']])->all()])
    @endif
@endsection
