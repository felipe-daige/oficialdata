@extends('ficha.layout')
@php
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PaginaFicha;
    use App\Support\Ficha\PrecosVitrine;
    use Illuminate\Support\Str;
    $slug = $produto['slug'];
    $vende = $preco !== null;
    $pedir = MarcaFicha::url('/produtos/'.$slug.'/pedir');
    // "Tenha em mãos" vem do texto corrido de PaginaFicha, um item por ponto e vírgula.
    $icones = ['verde' => 'certo-circulo', 'amarelo' => 'triangulo', 'info' => 'info', 'livro' => 'livro'];
    $emMaos = array_values(array_filter(array_map(fn ($i) => Str::ucfirst(trim($i)), explode(';', rtrim($pagina['em_maos'], '.')))));
@endphp

{{-- Página da ficha no desenho de 09/12/2026: direta, sem preço. O preço exato aparece no pedido, antes do Pix. --}}
@section('conteudo')
    <section class="fi-hero">
        <div class="fi-largura fi-hero__grade">
            <div class="fi-hero__texto">
                <p class="fi-trilha"><a href="{{ MarcaFicha::url('/') }}">Início</a> / <a href="{{ MarcaFicha::url('/') }}#fichas">Fichas</a></p>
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
                            <button class="fi-botao fi-botao--cheio" type="submit"><span>{{ $pagina['acao'] }}</span>@include('ficha.partials.icone', ['nome' => 'seta'])</button>
                        </div>
                        <p class="fi-cta__aviso">O preço exato aparece antes do Pix. Sem criar conta.</p>
                    </form>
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

    <section class="fi-secao fi-secao--menta" aria-labelledby="titulo-demo">
        <div class="fi-largura">
            @if (isset($pagina['tempo']))
                <h2 id="titulo-demo">Do sinal à escritura</h2>
                <p class="fi-secao__apoio">Quinze dias de exemplo, com um aviso no meio do caminho.</p>
                <ol class="fi-caminho fi-caminho--tempo">
                    @foreach ($pagina['tempo'] as [$dia, $passoTitulo, $passoTexto, $tom])
                        <li class="fi-tom--{{ $tom }}"><span class="fi-caminho__no">@include('ficha.partials.icone', ['nome' => $tom === 'amarelo' ? 'triangulo' : 'certo'])</span><span class="fi-datilo">{{ $dia }}</span><h3>{{ $passoTitulo }}</h3><p>{{ $passoTexto }}</p></li>
                    @endforeach
                </ol>
            @else
                <h2 id="titulo-demo">{{ $pagina['demo']['titulo'] }}</h2>
                <p class="fi-secao__apoio">{{ $pagina['demo']['apoio'] }}</p>
                <div class="fi-traducao">
                    <div class="fi-par fi-par--topo"><p class="fi-par__doc fi-datilo"><span>{{ $pagina['demo']['cabecalho'][0] }}</span><span>{{ $pagina['demo']['cabecalho'][1] }}</span></p><p class="fi-par__titulo">{{ $pagina['demo']['direita'] }}</p></div>
                    <ul>
                        @foreach ($pagina['demo']['linhas'] as [$doc, $tom, $notaTitulo, $notaTexto])
                            <li class="fi-par"><p class="fi-par__doc fi-datilo">{!! PaginaFicha::documento($doc) !!}</p><div class="fi-par__nota fi-tom--{{ $tom }}"><span class="fi-par__icone">@include('ficha.partials.icone', ['nome' => $icones[$tom]])</span><div><h3>{{ $notaTitulo }}</h3><p>{{ $notaTexto }}</p></div></div></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <p class="fi-secao__nota">Exemplo ilustrativo, com dados inventados.</p>
        </div>
    </section>

    <section class="fi-secao" aria-labelledby="titulo-vem">
        <div class="fi-largura">
            <h2 id="titulo-vem">O que vem na ficha</h2>
            @isset($pagina['itens'])
                <dl class="fi-vem">
                    @foreach ($pagina['itens'] as [$item, $texto])<div><dt>{{ $item }}</dt><dd>{{ $texto }}</dd></div>@endforeach
                </dl>
            @else
                <ul class="fi-vem fi-vem--lista">
                    {{-- Preço entre parênteses (ex.: o monitor opcional do vigia) fica para o pedido: a página não mostra preço. --}}
                    @foreach ($produto['recebe'] as $item)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ preg_replace('/\s*\(R\$[^)]*\)/u', '', $item) }}</span></li>@endforeach
                </ul>
            @endisset
        </div>
    </section>

    @include('ficha.partials.consultas-pessoa', ['slug' => $produto['slug']])

    @if ($pagina['semaforo'] ?? false)
        <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-regra">
            <div class="fi-largura">
                <h2 id="titulo-regra">Como ler o sinal</h2>
                <p class="fi-secao__apoio">O PDF mostra qual item acendeu cada cor.</p>
                <ul class="fi-regra">
                    <li class="fi-tom--vermelho"><p class="fi-carimbo"><strong>Vermelho</strong></p><p>Quem vende não é o dono da matrícula. Penhora, arresto, sequestro, indisponibilidade ou cláusula de inalienabilidade. Problema grave do vendedor nas consultas.</p><p class="fi-regra__fazer">Não pague o sinal sem falar com um advogado.</p></li>
                    <li class="fi-tom--amarelo"><p class="fi-carimbo"><strong>Amarelo</strong></p><p>Hipoteca, alienação fiduciária ou usufruto em vigor. Processo contra dono anterior já aberto quando ele vendeu. IPTU com débito. Fonte sem resposta.</p><p class="fi-regra__fazer">Esclareça ou negocie antes de pagar o sinal.</p></li>
                    <li class="fi-tom--verde"><p class="fi-carimbo"><strong>Verde</strong></p><p>Nada disso foi encontrado nas bases consultadas e na leitura da matrícula.</p><p class="fi-regra__fazer">Confira a lista do que pedir ao vendedor.</p></li>
                </ul>
            </div>
        </section>
    @else
        {{-- Fichas sem regra própria: a legenda simples; na busca de imóveis, indício e confirmação. --}}
        <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-regra">
            <div class="fi-largura">
                @if ($slug === 'imoveis-da-pessoa')
                    <h2 id="titulo-regra">Como ler o resultado</h2>
                    <ul class="fi-legenda">
                        <li class="fi-tom--info"><strong>Indício</strong><span>O CPF ou CNPJ aparece no cartório ou no cadastro.</span></li>
                        <li class="fi-tom--verde"><strong>Confirmação</strong><span>Só a matrícula confirma quem é o dono.</span></li>
                    </ul>
                @else
                    <h2 id="titulo-regra">Como ler o sinal</h2>
                    <ul class="fi-legenda">
                        <li class="fi-tom--verde"><strong>Verde</strong><span>Nada encontrado que atrapalhe o negócio.</span></li>
                        <li class="fi-tom--amarelo"><strong>Amarelo</strong><span>Algo para esclarecer ou negociar antes de assinar.</span></li>
                        <li class="fi-tom--vermelho"><strong>Vermelho</strong><span>Algo sério. Fale com um advogado antes de seguir.</span></li>
                    </ul>
                @endif
            </div>
        </section>
    @endif

    <section class="fi-secao fi-secao--menta" id="em-maos" aria-labelledby="titulo-maos">
        <div class="fi-largura fi-maos">
            <div>
                <h2 id="titulo-maos">Tenha em mãos</h2>
                <ul class="fi-maos__lista">
                    @foreach ($emMaos as $item)<li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $item }}</span></li>@endforeach
                </ul>
            </div>
            <div class="fi-maos__lado">
                <h3>Prazo</h3>
                <p>{{ $produto['prazo'] }}</p>
                @if ($vende)<a class="fi-botao" href="{{ $pedir }}">Pedir esta ficha</a>@endif
            </div>
        </div>
    </section>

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
                    <li><a href="{{ MarcaFicha::url('/produtos/'.$outro['slug']) }}"><span>{{ PaginaFicha::de($outro['slug'])['momento'] }}</span><strong>{{ $outro['nome'] }}</strong>@unless ($outro['disponivel'])<span class="fi-outras__preco">Em breve</span>@endunless</a></li>
                @endforeach
            </ul>
        </div>
    </section>
@endsection
