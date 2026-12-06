@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PaginaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $slug = $produto['slug'];
    $vende = $preco !== null;
    $bens = $slug === 'imoveis-da-pessoa';
    // Posso alugar?: sem fiador não há cartório; o fiador soma o preço dele e a matrícula do imóvel que oferece.
    $aluga = $vende && isset($preco['fiador']);
    $linhaAluga = $aluga ? PrecosVitrine::brl($preco['base']).' do inquilino. Com fiador, + '.PrecosVitrine::brl($preco['fiador']).' e a taxa do cartório' : '';
    $pedir = MarcaFicha::url('/produtos/'.$slug.'/pedir');
    $reais = fn (float $v) => 'R$ '.number_format($v, 2, ',', '.');
    $icones = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'info' => 'info', 'livro' => 'livro'];
@endphp

@section('conteudo')
    <section class="fi-hero" @if ($vende) data-ficha="{{ $slug }}" @endif>
        <div class="fi-largura fi-hero__grade">
            <div class="fi-hero__texto">
                <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / <a href="{{ MarcaFicha::url('/') }}#fichas">Nossas fichas</a></p>
                <h1 class="{{ mb_strlen($produto['nome']) > 20 ? '' : 'fi-hero__curto' }}">{{ $produto['nome'] }}</h1>
                <p class="fi-hero__apoio">{{ $pagina['lead'] }}</p>
                @if ($vende)
                    <form class="fi-cta" method="GET" action="{{ $pedir }}">
                        <label class="fi-cta__rotulo" for="uf-topo">{{ $pagina['rotulo_uf'] }}</label>
                        <div class="fi-cta__linha">
                            <select id="uf-topo" name="uf" data-uf>
                                <option value="">Escolha o estado</option>
                                @foreach ($ufs as $sigla => $nomeUf)<option value="{{ $sigla }}" @selected($sigla === PrecosVitrine::UF_PADRAO)>{{ $nomeUf }}</option>@endforeach
                            </select>
                            <button class="fi-botao fi-botao--cheio" type="submit"><span data-preco="botao">{{ $pagina['acao'] }}</span>@include('ficha.partials.icone', ['nome' => 'seta'])</button>
                        </div>
                        <p class="fi-cta__preco" aria-live="polite"><strong data-preco="cta-total">A partir de {{ PrecosVitrine::brl($preco['base']) }}</strong><span data-preco="linha">{{ $aluga ? $linhaAluga : PrecosVitrine::brl($preco['base']).' da ficha + '.($bens ? 'busca e taxa do cartório por estado' : 'taxa do cartório') }}</span>@if ($bens)<a href="#preco">Mais estados?</a>@endif</p>
                    </form>
                    <ul class="fi-selos">
                        @foreach (['Preço na hora', 'Sem criar conta', 'Pix só no fim'] as $selo)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $selo }}</span></li>@endforeach
                    </ul>
                @else
                    <div class="fi-cta">
                        @if ($produto['disponivel'])
                            <p class="fi-cta__breve"><strong>Os pedidos ainda não estão abertos.</strong></p>
                            <p>Quando abrirem, você verá o valor antes de pagar por Pix e receberá a ficha em PDF.</p>
                        @else
                            <p class="fi-cta__breve"><span class="fi-selo fi-selo--neutro">Em breve</span><strong>Esta ficha ainda não pode ser pedida.</strong></p>
                            <p>{{ $pagina['alternativa'][0] }}</p>
                            <a class="fi-botao fi-botao--cheio" href="{{ MarcaFicha::url('/produtos/'.$pagina['alternativa'][2]) }}">{{ $pagina['alternativa'][1] }}</a>
                        @endif
                    </div>
                @endif
            </div>
            @include('ficha.partials.exemplo', ['e' => $pagina['exemplo'], 'nome' => $produto['nome']])
        </div>
    </section>

    <section class="fi-fontes" aria-label="De onde vêm as informações">
        <div class="fi-largura">
            <p>Direto das fontes oficiais</p>
            <ul>@foreach ($pagina['fontes'] as $fonte)<li>@include('ficha.partials.icone', ['nome' => 'escudo']){{ $fonte }}</li>@endforeach</ul>
        </div>
    </section>

    <section class="fi-secao fi-secao--menta" aria-labelledby="titulo-demo">
        <div class="fi-largura">
            @if (isset($pagina['tempo']))
                <h2 id="titulo-demo">Do sinal à escritura</h2>
                <p class="fi-secao__apoio">Quinze dias de exemplo, com um aviso no meio do caminho.</p>
                <ol class="fi-caminho fi-caminho--tempo">
                    @foreach ($pagina['tempo'] as [$dia, $titulo, $texto, $tom])
                        <li class="fi-tom--{{ $tom }}"><span class="fi-caminho__no">@include('ficha.partials.icone', ['nome' => $tom === 'amarelo' ? 'triangulo' : 'certo'])</span><span class="fi-datilo">{{ $dia }}</span><h3>{{ $titulo }}</h3><p>{{ $texto }}</p></li>
                    @endforeach
                </ol>
            @else
                <h2 id="titulo-demo">{{ $pagina['demo']['titulo'] }}</h2>
                <p class="fi-secao__apoio">{{ $pagina['demo']['apoio'] }}</p>
                <div class="fi-traducao">
                    <div class="fi-par fi-par--topo"><p class="fi-par__doc fi-datilo"><span>{{ $pagina['demo']['cabecalho'][0] }}</span><span>{{ $pagina['demo']['cabecalho'][1] }}</span></p><p class="fi-par__titulo">{{ $pagina['demo']['direita'] }}</p></div>
                    <ul>
                        @foreach ($pagina['demo']['linhas'] as [$doc, $tom, $titulo, $texto])
                            <li class="fi-par"><p class="fi-par__doc fi-datilo">{!! PaginaFicha::documento($doc) !!}</p><div class="fi-par__nota fi-tom--{{ $tom }}"><span class="fi-par__icone">@include('ficha.partials.icone', ['nome' => $icones[$tom]])</span><div><h3>{{ $titulo }}</h3><p>{{ $texto }}</p></div></div></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <p class="fi-secao__nota">Exemplo ilustrativo, com dados inventados.</p>
            @unless (isset($pagina['itens']))
                <p class="fi-prazo">@include('ficha.partials.icone', ['nome' => 'relogio'])<span><strong>Prazo.</strong> {{ $produto['prazo'] }}</span></p>
            @endunless
        </div>
    </section>

    @isset($pagina['itens'])
        <section class="fi-secao" aria-labelledby="titulo-vem">
            <div class="fi-largura fi-duas">
                <div>
                    <h2 id="titulo-vem">O que vem na ficha</h2>
                    <p class="fi-prazo">@include('ficha.partials.icone', ['nome' => 'relogio'])<span><strong>Prazo.</strong> {{ $produto['prazo'] }}</span></p>
                </div>
                <dl class="fi-vem">
                    @foreach ($pagina['itens'] as [$item, $texto])<div><dt>{{ $item }}</dt><dd>{{ $texto }}</dd></div>@endforeach
                </dl>
            </div>
        </section>

        @if ($pagina['semaforo'])
            <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-regra">
                <div class="fi-largura">
                    <h2 id="titulo-regra">O carimbo segue uma regra</h2>
                    <p class="fi-secao__apoio">O PDF mostra qual item acendeu cada cor.</p>
                    <ul class="fi-regra">
                        <li class="fi-tom--vermelho"><p class="fi-carimbo"><strong>Vermelho</strong></p><p>Quem vende não é o dono da matrícula. Penhora, arresto, sequestro, indisponibilidade ou cláusula de inalienabilidade. Problema grave do vendedor nas consultas.</p><p class="fi-regra__fazer">Não pague o sinal sem falar com um advogado.</p></li>
                        <li class="fi-tom--amarelo"><p class="fi-carimbo"><strong>Amarelo</strong></p><p>Hipoteca, alienação fiduciária ou usufruto em vigor. Processo contra dono anterior já aberto quando ele vendeu. IPTU com débito. Fonte sem resposta.</p><p class="fi-regra__fazer">Esclareça ou negocie antes de pagar o sinal.</p></li>
                        <li class="fi-tom--verde"><p class="fi-carimbo"><strong>Verde</strong></p><p>Nada disso foi encontrado nas bases consultadas e na leitura da matrícula.</p><p class="fi-regra__fazer">Confira a lista do que pedir ao vendedor.</p></li>
                    </ul>
                </div>
            </section>
        @endif

        <section class="fi-secao fi-secao--folha" id="como" aria-labelledby="titulo-como">
            <div class="fi-largura">
                <h2 id="titulo-como">Como funciona</h2>
                <ol class="fi-caminho">
                    <li><span class="fi-caminho__no">1</span><h3>{{ $pagina['passo1'] }}</h3><p>Tenha em mãos: {{ $pagina['em_maos'] }}</p></li>
                    <li><span class="fi-caminho__no">2</span><h3>Veja o total e pague por Pix</h3><p>A taxa do cartório aparece separada. Não precisa criar conta.</p></li>
                    <li><span class="fi-caminho__no">3</span><h3>Acompanhe pelo link</h3><p>Ele chega no seu e-mail. Avisamos quando a ficha fica pronta.</p></li>
                    <li><span class="fi-caminho__no">4</span><h3>Receba a ficha em PDF</h3><p>{{ $pagina['passo4'] }}</p></li>
                </ol>
            </div>
        </section>
    @endisset

    @if ($vende)
        <section class="fi-hero fi-custa" id="preco" aria-labelledby="titulo-preco">
            <form class="fi-largura fi-custa__grade" method="GET" action="{{ $pedir }}">
                <div>
                    <h2 id="titulo-preco">Quanto custa</h2>
                    <p class="fi-hero__apoio">{{ $aluga ? 'A ficha tem preço fechado. Com fiador, a taxa do cartório da matrícula dele é a que a lei fixa no estado, e aparece separada antes do Pix.' : 'A ficha tem preço fechado. A taxa do cartório é a que a lei fixa em cada estado, e aparece separada antes do Pix.' }}</p>
                    @if ($bens && $preco['ufs'] !== [])
                        <fieldset class="fi-chips">
                            <legend>Estados da busca</legend>
                            <p class="fi-chips__acoes" hidden><button type="button" data-chips="todos">Marcar todos</button><button type="button" data-chips="nenhum">Limpar</button></p>
                            <div>
                                @foreach ($preco['ufs'] as $sigla => $v)
                                    <label><input type="checkbox" name="ufs[]" value="{{ $sigla }}" @checked($sigla === PrecosVitrine::UF_PADRAO)><span><strong>{{ $sigla }}</strong>{{ $reais($v['taxa'] + $v['busca']) }}</span></label>
                                @endforeach
                            </div>
                            <p>O valor de cada estado já soma a busca e a taxa do cartório.</p>
                        </fieldset>
                    @elseif (! $bens)
                        <label class="fi-custa__uf">{{ $pagina['rotulo_uf'] }}
                            <select name="uf" data-uf>
                                <option value="">Escolha</option>
                                @foreach ($ufs as $sigla => $nomeUf)<option value="{{ $sigla }}" @selected($sigla === PrecosVitrine::UF_PADRAO)>{{ $nomeUf }}</option>@endforeach
                            </select>
                        </label>
                    @endif
                    <p class="fi-custa__planos">Corretor ou imobiliária? Os planos dão crédito todo mês e desconto em cada ficha. <a class="fi-nowrap" href="{{ MarcaFicha::url('/planos') }}">Ver os planos</a></p>
                </div>
                <div class="fi-recibo">
                    <p class="fi-recibo__topo"><strong>Resumo do pedido</strong><span>Pago por Pix</span></p>
                    <dl aria-live="polite">
                        <div><dt>Ficha</dt><dd>{{ $reais($preco['base']) }}</dd><dd class="fi-recibo__nota">{{ $pagina['nota_base'] }}</dd></div>
                        @if ($bens)<div><dt data-preco="busca-rotulo">Busca por estado</dt><dd data-preco="busca">por estado</dd><dd class="fi-recibo__nota">Nos cartórios de cada estado marcado</dd></div>@endif
                        @if ($aluga)
                            <div><dt>Fiador, opcional</dt><dd>+ {{ $reais($preco['fiador']) }}</dd><dd class="fi-recibo__nota">A pessoa e a matrícula do imóvel dele, lida</dd></div>
                            <div><dt>Taxa do cartório</dt><dd>só com fiador</dd><dd class="fi-recibo__nota">Fixada por lei, repassada sem margem</dd></div>
                            <div class="fi-recibo__total"><dt>Total</dt><dd data-preco="total">{{ PrecosVitrine::brl($preco['base']) }} sem fiador</dd></div>
                        @else
                            <div><dt data-preco="taxa-rotulo">Taxa do cartório</dt><dd data-preco="taxa">por estado</dd><dd class="fi-recibo__nota">Fixada por lei, repassada sem margem</dd></div>
                            <div class="fi-recibo__total"><dt>Total</dt><dd data-preco="total">{{ PrecosVitrine::brl($preco['base']) }} + cartório</dd></div>
                        @endif
                    </dl>
                    <button class="fi-botao fi-botao--cheio" type="submit">Pedir este relatório</button>
                    <p class="fi-recibo__aviso">{{ $bens || $aluga ? 'O valor exato aparece antes do Pix.' : 'Usamos a maior taxa medida no estado. O valor exato do seu cartório aparece antes do Pix.' }}</p>
                </div>
            </form>
        </section>
    @endif

    <section class="fi-secao" aria-labelledby="titulo-duvidas">
        <div class="fi-largura fi-duas">
            <div>
                <h2 id="titulo-duvidas">Dúvidas</h2>
                @isset($pagina['nao_e'])
                    <h3 class="fi-nao__titulo">O que a ficha não é</h3>
                    <ul class="fi-nao">@foreach ($pagina['nao_e'] as $texto)<li>@include('ficha.partials.icone', ['nome' => 'x'])<span>{{ $texto }}</span></li>@endforeach</ul>
                @endisset
            </div>
            <div class="fi-duvidas">
                @foreach ($pagina['faq'] as [$pergunta, $resposta])
                    <details @if ($loop->first) open @endif><summary>{{ $pergunta }}@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>{{ $resposta }}</p></details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-outros">
        <div class="fi-largura">
            <h2 id="titulo-outros">Outras fichas</h2>
            <ul class="fi-outras">
                @foreach ($outros as $outro)
                    <li><a href="{{ MarcaFicha::url('/produtos/'.$outro['slug']) }}"><span>{{ PaginaFicha::de($outro['slug'])['momento'] }}</span><strong>{{ $outro['nome'] }}</strong><span class="fi-outras__preco">{{ isset($precos[$outro['slug']]) ? PrecosVitrine::brl($precos[$outro['slug']]['base']).(isset($precos[$outro['slug']]['fiador']) ? ' sem fiador' : ' + '.($outro['slug'] === 'imoveis-da-pessoa' ? 'por estado' : 'cartório')) : ($outro['disponivel'] ? '' : 'Em breve') }}</span></a></li>
                @endforeach
            </ul>
        </div>
    </section>

    @if ($vende)
        <div class="fi-barra">
            <p><span data-preco="barra-rotulo">A partir de</span><strong data-preco="total">{{ PrecosVitrine::brl($preco['base']) }} {{ $aluga ? 'sem fiador' : '+ cartório' }}</strong></p>
            <a class="fi-botao" href="{{ $pedir }}" data-pedir>{{ $pagina['verbo'] }}</a>
        </div>
        @include('ficha.partials.precos', ['precos' => [$slug => $preco + ['acao' => $pagina['acao']]]])
    @endif
@endsection
