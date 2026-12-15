@extends('ficha.layout')

@php
    use App\Support\Ficha\CoberturaFicha;
    use App\Support\Ficha\EscolhaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    use App\Support\Ficha\TopoFicha;
    $venda = (bool) config('app.ficha_compra');
    $brl = fn (float $v) => PrecosVitrine::brl($v);
    // Início com menos texto (desenho aprovado no canvas, 10/12/2026): imagem, ícone e movimento no lugar de frase.
    $escolha = EscolhaFicha::porGrupo($produtos);
    $bens = collect($produtos)->firstWhere('slug', EscolhaFicha::BENS);
    $estadosMatricula = count(CoberturaFicha::de('matricula')['atende']);
@endphp

@section('conteudo')
    {{-- Primeira dobra: no computador, topo e "Feito para" cabem juntos na janela (CSS em .fi-dobra). --}}
    <div class="fi-dobra">
    {{-- Topo: as 4 folhas passam no palco (CSS puro, 5,5 s cada); com movimento reduzido fica a primeira, parada. --}}
    <section class="fi-abre" id="topo">
        <div class="fi-largura fi-abre__grade">
            {{-- Slogan (Felipe, 09/12/2026): "puxar a ficha" é como o corretor já fala, e repete o nome da marca. --}}
            <h1>Antes de captar, vender ou alugar, <span class="fi-abre__grifo">puxe a ficha</span>.</h1>
            <ul class="fi-sinais" aria-label="Cada item da ficha sai com um sinal">
                <li class="fi-sinal fi-sinal--verde fi-tom--verde">Sem trava</li>
                <li class="fi-sinal fi-sinal--amarelo fi-tom--amarelo">Atenção</li>
                <li class="fi-sinal fi-sinal--vermelho fi-tom--vermelho">Alerta</li>
            </ul>
            <div class="fi-palco" aria-hidden="true">
                <div class="fi-palco__abas">
                    @foreach (TopoFicha::folhas() as $i => $folhaTopo)
                        <span style="--i: {{ $i }}">{{ $folhaTopo['aba'] }}</span>
                    @endforeach
                </div>
                <div class="fi-palco__pilha">
                    @foreach (TopoFicha::folhas() as $i => $folhaTopo)
                        <div class="fi-palco__folha" style="--i: {{ $i }}">
                            <p class="fi-palco__cab"><strong>{{ MarcaFicha::NOME }}</strong><span>PDF</span></p>
                            <span class="fi-palco__barra"><span></span></span>
                            <div class="fi-palco__corpo">
                                <p class="fi-palco__titulo">{{ $folhaTopo['titulo'] }}</p>
                                <p class="fi-palco__meta fi-datilo">{{ $folhaTopo['meta'] }}</p>
                                <ul>
                                    @foreach ($folhaTopo['linhas'] as $j => [$tomLinha, $nomeLinha, $achado])
                                        <li class="fi-tom--{{ $tomLinha }}" style="--j: {{ $j }}">
                                            <span class="fi-palco__sinal"><i class="fi-palco__gira"></i>@include('ficha.partials.icone', ['nome' => EscolhaFicha::ICONE_TOM[$tomLinha], 'traco' => '2'])</span>
                                            <strong>{{ $nomeLinha }}</strong>
                                            <span class="fi-palco__achado"><i class="fi-palco__brilho"></i><em>{{ $achado }}</em></span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                            <p class="fi-palco__carimbo fi-tom--{{ $folhaTopo['tom'] }} fi-datilo"><strong>{{ $folhaTopo['carimbo'] }}</strong>03/12/2026</p>
                        </div>
                    @endforeach
                </div>
                <p class="fi-palco__pronto">@include('ficha.partials.icone', ['nome' => 'certo', 'traco' => '2.6'])PDF pronto</p>
            </div>
            <div class="fi-abre__acoes">
                @if ($venda)
                    <a class="fi-botao fi-abre__principal" href="#fichas">Puxar uma ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @else
                    <a class="fi-botao fi-abre__principal" href="#fichas">Ver as fichas @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @endif
                <a class="fi-abre__secundario" href="#como">Ver como funciona</a>
            </div>
            <ul class="fi-abre__selos">
                @foreach ([['predio', 'Direto do cartório'], ['mapa', $estadosMatricula.' estados'], ['recibo', 'Pix, sem mensalidade']] as [$iconeSelo, $textoSelo])
                    <li><span>@include('ficha.partials.icone', ['nome' => $iconeSelo])</span>{{ $textoSelo }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="fi-para" aria-labelledby="titulo-para">
        <div class="fi-largura fi-para__grade">
            <div>
                <p class="fi-rotulo">Feito para</p>
                <h2 id="titulo-para">Quem fecha negócio de imóvel.</h2>
            </div>
            <ul class="fi-para__lista">
                @foreach (TopoFicha::publicos() as $publico)
                    <li><a href="{{ $publico['href'] }}"><span class="fi-para__foto"><img src="{{ MarcaFicha::url('images/ficha/publicos/'.$publico['imagem'].'.webp') }}?v={{ filemtime(public_path('images/ficha/publicos/'.$publico['imagem'].'.webp')) }}" alt="" width="56" height="56" loading="lazy" decoding="async"></span><strong>{{ $publico['nome'] }}</strong></a></li>
                @endforeach
            </ul>
        </div>
    </section>
    </div>

    {{-- As fichas em cartões: o que cada uma confere em ícones. A folha de exemplo ficou no topo. --}}
    <section class="fi-secao fi-escolhas" id="fichas" aria-labelledby="titulo-fichas">
        <div class="fi-largura">
            <p class="fi-rotulo">Fichas</p>
            <h2 id="titulo-fichas">O que você vai fazer?</h2>
            <div class="fi-cartoes">
                @foreach ($escolha['antes'] ?? [] as $slug => $p)
                    <article class="fi-cartao">
                        <p class="fi-cartao__cab"><span class="fi-cartao__icone">@include('ficha.partials.icone', ['nome' => $p['icone']])</span>{{ $p['rotulo'] }}</p>
                        <div class="fi-cartao__corpo">
                            <h3><a href="{{ MarcaFicha::url('/produtos/'.$slug) }}">{{ $p['nome'] }}</a>@unless ($p['disponivel']) <span class="fi-selo fi-selo--neutro">Em breve</span>@endunless</h3>
                            <ul class="fi-cartao__confere" aria-label="O que a ficha confere">
                                @foreach ($p['confere'] as [$iconeConfere, $rotuloConfere])
                                    <li>@include('ficha.partials.icone', ['nome' => $iconeConfere]){{ $rotuloConfere }}</li>
                                @endforeach
                            </ul>
                            @include('ficha.partials.consultas-pessoa', ['slug' => $slug, 'compacto' => true])
                            @include('ficha.partials.orgaos-faixa', ['slug' => $slug])
                            @if ($venda && $p['disponivel'])
                                <a class="fi-botao fi-cartao__botao" href="{{ MarcaFicha::url('/produtos/'.$slug.'/pedir') }}">Pedir esta ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                            @else
                                <a class="fi-botao fi-botao--linha fi-cartao__botao" href="{{ MarcaFicha::url('/produtos/'.$slug) }}">Ver a ficha</a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <div class="fi-depois">
                @if (! empty($escolha['depois']))
                    <p class="fi-depois__rotulo">{{ EscolhaFicha::GRUPOS['depois'] }}</p>
                    <ul class="fi-depois__lista">
                        @foreach ($escolha['depois'] as $slug => $p)
                            <li><a href="{{ MarcaFicha::url('/produtos/'.$slug) }}">@include('ficha.partials.icone', ['nome' => $p['icone']]){{ $p['nome'] }}@unless ($p['disponivel'])<span class="fi-selo fi-selo--neutro">Em breve</span>@endunless</a></li>
                        @endforeach
                    </ul>
                @endif
                @if ($bens)
                    <a class="fi-depois__bens" href="{{ MarcaFicha::url('/produtos/'.EscolhaFicha::BENS) }}">@include('ficha.partials.icone', ['nome' => 'lupa'])<strong>{{ $bens['nome'] }}</strong>@include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @endif
            </div>
        </div>
    </section>

    <section class="fi-adiar fi-secao fi-secao--menta" id="documentos" aria-labelledby="titulo-documentos">
        <div class="fi-largura">
            <div class="fi-secao__cab">
                <div>
                    <p class="fi-rotulo">Consultas avulsas</p>
                    <h2 id="titulo-documentos">Precisa só de um documento?</h2>
                </div>
                <ul class="fi-etiquetas">
                    <li>@include('ficha.partials.icone', ['nome' => 'recibo'])Preço antes do Pix</li>
                    <li>@include('ficha.partials.icone', ['nome' => 'cartao'])Assinante paga menos</li>
                </ul>
            </div>
            @include('ficha.partials.catalogo-avulsas')
        </div>
    </section>

    {{-- Como funciona: cada passo é um desenho da tela, com título curto e uma linha. --}}
    <section class="fi-adiar fi-secao" id="como" aria-labelledby="titulo-como">
        <div class="fi-largura">
            <div class="fi-secao__cab">
                <div>
                    <p class="fi-rotulo">Como funciona</p>
                    <h2 id="titulo-como">Da matrícula ao PDF, em 3 passos.</h2>
                </div>
                <p class="fi-breve">@include('ficha.partials.icone', ['nome' => 'enviar'])Em breve: peça pela foto no WhatsApp</p>
            </div>
            <ol class="fi-passos">
                <li>
                    <div class="fi-passos__tela" aria-hidden="true">
                        <div class="fi-passos__opcoes">
                            <span class="fi-passos__opcao fi-passos__opcao--sim">@include('ficha.partials.icone', ['nome' => 'casa'])Comprar @include('ficha.partials.icone', ['nome' => 'certo-circulo'])</span>
                            <span class="fi-passos__opcao">@include('ficha.partials.icone', ['nome' => 'chave'])Captar</span>
                            <span class="fi-passos__opcao">@include('ficha.partials.icone', ['nome' => 'perfil'])Alugar</span>
                        </div>
                    </div>
                    <div class="fi-passos__texto"><span class="fi-passos__num">1</span><h3>Escolha a ficha</h3><p>Preço na hora, sem cadastro</p></div>
                </li>
                <li>
                    <div class="fi-passos__tela" aria-hidden="true">
                        <div class="fi-passos__pagar">
                            <svg class="fi-passos__qr" viewBox="0 0 21 21"><path fill="#092518" d="M0 0h7v7H0zM14 0h7v7h-7zM0 14h7v7H0z"/><path fill="#FFFFFF" d="M1 1h5v5H1zM15 1h5v5h-5zM1 15h5v5H1z"/><path fill="#092518" d="M2 2h3v3H2zM16 2h3v3h-3zM2 16h3v3H2zM8 1h2v2H8zM11 3h2v2h-2zM9 6h1v3H9zM12 8h3v1h-3zM8 10h2v2H8zM16 9h2v2h-2zM19 12h2v1h-2zM11 12h1v4h-1zM14 14h3v2h-3zM9 17h2v2H9zM13 18h3v3h-3zM18 17h3v1h-3zM18 19h1v2h-1zM1 9h3v1H1zM4 11h2v2H4z"/></svg>
                            <p><span>@include('ficha.partials.icone', ['nome' => 'recibo'])Pix</span>ou<span>@include('ficha.partials.icone', ['nome' => 'cartao'])Plano</span></p>
                        </div>
                    </div>
                    <div class="fi-passos__texto"><span class="fi-passos__num">2</span><h3>Pague no Pix ou no plano</h3><p>Assinante usa o crédito do mês</p></div>
                </li>
                <li>
                    <div class="fi-passos__tela" aria-hidden="true">
                        <div class="fi-passos__folha">
                            <p>Posso comprar?</p>
                            <span class="fi-tom--verde">Matrícula</span>
                            <span class="fi-tom--amarelo">Vendedor</span>
                            <span class="fi-tom--verde">Processos</span>
                            <b class="fi-tom--amarelo fi-datilo">Atenção</b>
                        </div>
                    </div>
                    <div class="fi-passos__texto"><span class="fi-passos__num">3</span><h3>Receba o PDF</h3><p>Acompanhe pelo link do pedido</p></div>
                </li>
            </ol>
        </div>
    </section>

    {{-- Mostra em vez de dizer: o texto do cartório, difícil de ler, e a ficha que explica. Dados inventados. --}}
    <section class="fi-adiar fi-secao fi-secao--folha" aria-labelledby="titulo-diferenca">
        <div class="fi-largura fi-traduz">
            <div class="fi-traduz__lado">
                <h2 id="titulo-diferenca">Imóvel e pessoas no mesmo pedido.</h2>
                <ul class="fi-etiquetas fi-etiquetas--coluna">
                    <li>@include('ficha.partials.icone', ['nome' => 'mapa']){{ $estadosMatricula }} estados</li>
                    {{-- Novidades de 15/12/2026: as pessoas da matrícula entram no pedido, e quem já tem o PDF manda para ler. --}}
                    <li>@include('ficha.partials.icone', ['nome' => 'escudo'])Outros donos e cônjuge, conferidos</li>
                    <li>@include('ficha.partials.icone', ['nome' => 'documento'])Sua marca no PDF, no plano</li>
                </ul>
                <a class="fi-link fi-traduz__ja" href="{{ MarcaFicha::url('/documentos/leitura-matricula') }}">Já tem o PDF da matrícula? Envie e receba explicada @include('ficha.partials.icone', ['nome' => 'seta'])</a>
            </div>
            <div class="fi-traduz__par">
                <figure class="fi-traduz__matricula">
                    <figcaption>Matrícula do cartório</figcaption>
                    <div class="fi-datilo">
                        <p><b>R.3/17.902</b> VENDA E COMPRA. Por escritura de 04/03/2015, JOSÉ EXEMPLO DA SILVA adquiriu o imóvel objeto desta matrícula.</p>
                        <p><b>R.4/17.902</b> HIPOTECA em favor de BANCO EXEMPLO S.A., em garantia da dívida contraída pelo proprietário.</p>
                        <p><b>AV.5/17.902</b> CANCELAMENTO da hipoteca registrada sob o R.4, nos termos do instrumento de 11/08/2023.</p>
                    </div>
                </figure>
                <p class="fi-traduz__seta"><span>@include('ficha.partials.icone', ['nome' => 'seta', 'traco' => '2.4'])</span>Explicada</p>
                <div class="fi-traduz__ficha">
                    <p class="fi-traduz__rotulo"><span>ficha</span>Na ficha</p>
                    <ul>
                        @foreach ([['Dono atual', 'Confere'], ['Hipoteca de 2015', 'Cancelada'], ['Ônus hoje', 'Nenhum'], ['Vendedor e cônjuge', 'Nada consta']] as [$itemFicha, $achadoFicha])
                            <li class="fi-tom--verde">@include('ficha.partials.icone', ['nome' => 'certo-circulo', 'traco' => '2'])<strong>{{ $itemFicha }}</strong><em>{{ $achadoFicha }}</em></li>
                        @endforeach
                    </ul>
                </div>
                <p class="fi-traduz__nota">Exemplo ilustrativo, com dados inventados.</p>
            </div>
        </div>
    </section>

    @if ($venda && $planos->isNotEmpty())
        <section class="fi-adiar fi-secao fi-secao--menta" id="planos" aria-labelledby="titulo-planos">
            <div class="fi-largura">
                <div class="fi-secao__cab">
                    <h2 id="titulo-planos">Faz ficha toda semana? Assine.</h2>
                    <ul class="fi-etiquetas">
                        <li>@include('ficha.partials.icone', ['nome' => 'certo-circulo'])Sem fidelidade</li>
                        <li>@include('ficha.partials.icone', ['nome' => 'historico'])Crédito acumula</li>
                        <li>@include('ficha.partials.icone', ['nome' => 'recibo'])Emolumento à parte</li>
                    </ul>
                </div>
                <ul class="fi-assinaturas">
                    @foreach ($planos as $plano)
                        @php
                            $usuarios = (int) $plano->assentos_inclusos;
                            $mensal = $plano->preco_mensal_centavos / 100;
                            $credito = (float) $plano->creditos_inclusos;
                        @endphp
                        <li class="fi-assinatura">
                            <h3>{{ $plano->nome }}</h3>
                            <p class="fi-assinatura__preco"><strong>{{ $brl($mensal) }}</strong><span>/mês</span></p>
                            <p class="fi-assinatura__credito"><span>Crédito @if ($credito > $mensal)<b>+{{ $brl($credito - $mensal) }}</b>@endif</span><strong>{{ $brl($credito) }}</strong></p>
                            <ul>
                                <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ (int) ($plano->capability('margem_avulsa')['valor'] ?? 0) }}% de desconto</li>
                                <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</li>
                            </ul>
                            <a class="fi-botao" href="{{ MarcaFicha::url('/planos?plano='.$plano->codigo) }}" aria-label="Assinar o plano {{ $plano->nome }}">Assinar</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Seis perguntas, cada uma com ícone e resposta desenhada. "Quanto custa" e "WhatsApp" já estão na página. --}}
    <section class="fi-adiar fi-secao" id="perguntas" aria-labelledby="titulo-duvidas">
        <div class="fi-largura fi-duas">
            <h2 id="titulo-duvidas">Perguntas frequentes</h2>
            <div class="fi-duvidas fi-duvidas--icones">
                <details open>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'documento'])</span><span>O que vem numa ficha?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <p>Um PDF com o imóvel e quem assina. Cada item ganha uma cor:</p>
                        <ul class="fi-pilulas">
                            <li class="fi-tom--verde">Sem trava</li>
                            <li class="fi-tom--amarelo">Atenção</li>
                            <li class="fi-tom--vermelho">Alerta</li>
                        </ul>
                    </div>
                </details>
                <details>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'lupa'])</span><span>Preciso do número da matrícula?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <ul class="fi-duvidas__linhas">
                            <li>@include('ficha.partials.icone', ['nome' => 'casa'])<span>Comprar ou anunciar</span><b>Sim</b></li>
                            <li>@include('ficha.partials.icone', ['nome' => 'perfil'])<span>Alugar</span><b>Só o CPF ou CNPJ</b></li>
                        </ul>
                        <p class="fi-duvidas__apoio">O número está na cópia da matrícula.</p>
                    </div>
                </details>
                <details>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'relogio'])</span><span>Quanto tempo leva?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <ul class="fi-duvidas__linhas">
                            <li class="fi-tom--verde">@include('ficha.partials.icone', ['nome' => 'perfil'])<span>Posso alugar?</span><b>Minutos</b></li>
                            <li class="fi-tom--amarelo">@include('ficha.partials.icone', ['nome' => 'livro'])<span>Com matrícula</span><b>Depende do cartório</b></li>
                        </ul>
                        <p class="fi-duvidas__apoio">Você acompanha pelo link do pedido.</p>
                    </div>
                </details>
                <details>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'lupa-lista'])</span><span>De onde vêm os dados?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <ul class="fi-etiquetas">
                            @foreach ([['livro', 'Cartório'], ['balanca', 'Tribunais'], ['recibo', 'Protestos'], ['dinheiro', 'Dívida ativa'], ['predio', 'Prefeituras']] as [$iconeFonte, $nomeFonte])
                                <li>@include('ficha.partials.icone', ['nome' => $iconeFonte]){{ $nomeFonte }}</li>
                            @endforeach
                        </ul>
                    </div>
                </details>
                <details>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'balanca'])</span><span>A ficha substitui um advogado?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <p>Não. Ela mostra o que consta nas fontes oficiais.</p>
                        <p class="fi-duvidas__alerta fi-tom--vermelho">@include('ficha.partials.icone', ['nome' => 'alerta', 'traco' => '2'])Deu alerta? Leve o PDF a um advogado.</p>
                    </div>
                </details>
                <details>
                    <summary><span class="fi-duvidas__icone">@include('ficha.partials.icone', ['nome' => 'enviar'])</span><span>Posso mandar para o meu cliente?</span>@include('ficha.partials.icone', ['nome' => 'mais'])</summary>
                    <div class="fi-duvidas__resposta">
                        <p>Sim. O PDF sai pronto para encaminhar.</p>
                        <p class="fi-duvidas__apoio">@include('ficha.partials.icone', ['nome' => 'documento'])Sua marca no PDF, no plano</p>
                    </div>
                </details>
            </div>
        </div>
    </section>

    <section class="fi-hero fi-final fi-adiar" aria-labelledby="titulo-final">
        <div class="fi-largura fi-final__grade">
            <div class="fi-final__texto">
                <h2 id="titulo-final">Antes da chave, a <span class="fi-final__palavra"><span class="fi-sr">ficha</span>@include('ficha.partials.logo-palavra')</span>.</h2>
                @if ($venda)
                    <ul class="fi-final__selos">
                        <li><a href="{{ MarcaFicha::url('/criar-conta') }}">@include('ficha.partials.icone', ['nome' => 'certo', 'traco' => '2.6'])Conta grátis</a></li>
                        <li>@include('ficha.partials.icone', ['nome' => 'certo', 'traco' => '2.6'])Cadastro sem cartão</li>
                        <li>@include('ficha.partials.icone', ['nome' => 'certo', 'traco' => '2.6'])Sem compromisso</li>
                    </ul>
                    <a class="fi-botao fi-botao--limao" href="#fichas">Puxar uma ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @else
                    <p class="fi-hero__apoio">Os pedidos ainda não estão abertos.</p>
                    <a class="fi-botao fi-botao--limao" href="#fichas">Ver as fichas @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                @endif
            </div>
            <div class="fi-final__palco">@include('ficha.partials.folha-pilha')</div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        // Menu que acompanha a rolagem: acende o item da seção que está na tela. Sem suporte, nada acende.
        (function () {
            if (!('IntersectionObserver' in window)) return;
            var links = document.querySelectorAll('[data-secao]');
            var secoes = ['fichas', 'documentos', 'como', 'planos'].map(function (id) { return document.getElementById(id); }).filter(Boolean);
            var visiveis = {};
            var acender = function () {
                var atual = null;
                secoes.forEach(function (s) { if (!atual && visiveis[s.id]) atual = s.id; });
                links.forEach(function (a) {
                    var ativo = a.getAttribute('data-secao') === atual;
                    a.classList.toggle('fi-nav__ativo', ativo);
                    if (ativo) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current');
                });
            };
            var observador = new IntersectionObserver(function (entradas) {
                entradas.forEach(function (e) { visiveis[e.target.id] = e.isIntersecting; });
                acender();
            }, { rootMargin: '-90px 0px -55% 0px' });
            secoes.forEach(function (s) { observador.observe(s); });
        })();
    </script>
@endpush

