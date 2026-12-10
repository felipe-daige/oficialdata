@extends('ficha.layout')

@php
    use App\Support\Ficha\CoberturaFicha;
    use App\Support\Ficha\EscolhaFicha;
    use App\Support\Ficha\MarcaFicha;
    use App\Support\Ficha\PrecosVitrine;
    $venda = (bool) config('app.ficha_compra');
    $brl = fn (float $v) => PrecosVitrine::brl($v);
    // A escolha de ficha (desenho de 09/12/2026): grupos pelo andamento do negócio e a folha de exemplo.
    $escolha = EscolhaFicha::porGrupo($produtos);
    $bens = collect($produtos)->firstWhere('slug', EscolhaFicha::BENS);
    $estadosMatricula = count(CoberturaFicha::de('matricula')['atende']);
@endphp

@section('conteudo')
    <section class="fi-abre" id="topo">
        <div class="fi-largura fi-abre__grade">
            <div class="fi-abre__texto">
                <p class="fi-abre__selo"><span aria-hidden="true"></span>Matrícula e certidões para imobiliárias</p>
                {{-- Slogan (Felipe, 09/12/2026): "puxar a ficha" é como o corretor já fala, e repete o nome da marca. --}}
                <h1>Antes de captar, vender ou alugar, <span class="fi-abre__grifo">puxe a ficha</span>.</h1>
                <p class="fi-abre__apoio">Matrícula e quem assina, conferidos num PDF com sinal verde, amarelo ou vermelho e o que fazer antes do sinal.</p>
                <div class="fi-abre__acoes">
                    @if ($venda)
                        <a class="fi-botao fi-abre__principal" href="#fichas">Puxar uma ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                    @else
                        <a class="fi-botao fi-abre__principal" href="#fichas">Ver as fichas @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                    @endif
                    <a class="fi-abre__secundario" href="#como">Ver como funciona</a>
                </div>
                <ul class="fi-abre__selos">
                    @foreach (['Direto do cartório e dos tribunais', 'Matrícula nos '.$estadosMatricula.' estados', 'Pedido avulso por Pix', 'Sem mensalidade obrigatória'] as $selo)
                        <li>@include('ficha.partials.icone', ['nome' => 'certo'])<span>{{ $selo }}</span></li>
                    @endforeach
                </ul>
                @if ($venda)
                    <p class="fi-abre__nota"><a href="{{ MarcaFicha::url('/criar-conta') }}">Criar a conta</a> é grátis. Você só paga a ficha que pedir.</p>
                @else
                    <p class="fi-abre__nota">Os pedidos ainda não estão abertos.</p>
                @endif
            </div>

            {{-- Tela ilustrativa do sistema montando uma ficha: imóvel e vendedor lado a lado, fontes ao vivo. --}}
            <div class="fi-mock" aria-hidden="true">
                <div class="fi-mock__barra"><span></span><span></span><span></span><em>fichadoimovel.com.br / app / relatorios</em></div>
                <div class="fi-mock__corpo">
                    <div class="fi-mock__menu">
                        <b>ficha</b>
                        <i class="ativo">@include('ficha.partials.icone', ['nome' => 'lista'])Relatórios<u>3</u></i>
                        <i>@include('ficha.partials.icone', ['nome' => 'documento'])Certidões avulsas</i>
                        <i>@include('ficha.partials.icone', ['nome' => 'historico'])Histórico</i>
                        <i>@include('ficha.partials.icone', ['nome' => 'cartao'])Plano e crédito</i>
                        <i>@include('ficha.partials.icone', ['nome' => 'equipe'])Equipe</i>
                        <div class="fi-mock__credito"><small>Crédito do mês</small><strong>62% usado</strong><span><span></span></span></div>
                    </div>
                    <div class="fi-mock__conteudo">
                        <p class="fi-mock__topo"><small>Pedido · Posso comprar?</small><span class="fi-mock__aviso">Atenção: 1 ponto</span></p>
                        <div class="fi-mock__partes">
                            <p><small>Imóvel</small><strong>Matrícula 48.213</strong><span>4º RI de São Paulo</span></p>
                            <p><small>Vendedor</small><strong>Roberto A.</strong><span>CPF 287.***.***-22</span></p>
                        </div>
                        <ul class="fi-mock__fontes">
                            <li class="fi-mock__fontes-cab"><span>Fontes consultadas</span><span>6 de 7 prontas</span></li>
                            <li><span>Registro de imóveis</span><b class="fi-tom--verde">Sem ônus</b></li>
                            <li><span>Tribunal de Justiça de SP</span><b class="fi-tom--verde">Nada consta</b></li>
                            <li><span>Justiça Federal (TRF3)</span><b class="fi-tom--verde">Nada consta</b></li>
                            <li><span>Central de protestos</span><b class="fi-tom--amarelo">1 protesto</b></li>
                            <li><span>Dívida ativa da União</span><b class="fi-tom--verde">Nada consta</b></li>
                            <li><span>Débitos trabalhistas (CNDT)</span><b class="fi-tom--verde">Nada consta</b></li>
                            <li><span>IPTU na prefeitura</span><b>Consultando</b></li>
                        </ul>
                        <p class="fi-mock__pdf">@include('ficha.partials.icone', ['nome' => 'documento'])<span>Ficha pronta em PDF</span><small>Exemplo ilustrativo</small></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="fi-secao" id="fichas" aria-labelledby="titulo-fichas">
        <div class="fi-largura">
            <p class="fi-rotulo">Fichas</p>
            <h2 id="titulo-fichas">O que você vai fazer?</h2>
            <p class="fi-secao__apoio">Escolha o momento do negócio e veja a ficha que chega em PDF.</p>
            {{-- Rádio + :has() no CSS: troca o painel sem JavaScript. Sem :has(), todos os painéis aparecem.
                 O script do fim liga a animação da folha só quando a seção aparece (sem ele, nada anima). --}}
            <div class="fi-escolha" data-escolha>
                <div class="fi-escolha__lado">
                    <fieldset class="fi-escolha__opcoes">
                        <legend class="fi-sr">O que você vai fazer</legend>
                        @foreach ($escolha as $grupo => $opcoes)
                            <p class="fi-escolha__grupo" aria-hidden="true">{{ EscolhaFicha::GRUPOS[$grupo] }}</p>
                            <div class="fi-escolha__lista fi-escolha__lista--{{ $grupo }}">
                                @foreach ($opcoes as $slug => $p)
                                    <label class="fi-escolha__opcao">
                                        <input type="radio" name="ficha-escolha" value="{{ $slug }}" @checked($loop->parent->first && $loop->first)>
                                        <span class="fi-escolha__icone">@include('ficha.partials.icone', ['nome' => $p['icone']])</span>
                                        <span class="fi-escolha__textos"><strong>{{ $p['rotulo'] }}</strong><b>{{ $p['curto'] }}</b><small>{{ $p['nome'] }}</small>@unless ($p['disponivel'])<span class="fi-escolha__breve">Em breve</span>@endunless</span>
                                        @if ($p['disponivel'])<span class="fi-escolha__seta">@include('ficha.partials.icone', ['nome' => 'seta'])</span>@endif
                                    </label>
                                @endforeach
                            </div>
                        @endforeach
                    </fieldset>
                    @if ($bens)
                        <a class="fi-escolha__bens" href="{{ MarcaFicha::url('/produtos/'.EscolhaFicha::BENS) }}">
                            @include('ficha.partials.icone', ['nome' => 'lupa'])
                            <span><strong>{{ $bens['nome'] }}</strong><small>Busca por CPF ou CNPJ nos cartórios</small></span>
                            @include('ficha.partials.icone', ['nome' => 'seta'])
                        </a>
                    @endif
                </div>
                <div class="fi-escolha__paineis">
                    @foreach ($escolha as $opcoes)
                        @foreach ($opcoes as $slug => $p)
                            @php($folha = $p['folha'])
                            <article class="fi-escolha__painel" data-painel="{{ $slug }}">
                                <div class="fi-escolha__texto">
                                    @unless ($p['disponivel'])<p class="fi-escolha__chips"><span class="fi-selo fi-selo--neutro">Em breve</span></p>@endunless
                                    <h3>{{ $p['nome'] }}</h3>
                                    <p class="fi-escolha__pergunta">{{ $p['pergunta'] }}</p>
                                </div>
                                <figure class="fi-folha" aria-label="Exemplo ilustrativo da ficha {{ $p['nome'] }} em PDF">
                                    <p class="fi-folha__rotulo" aria-hidden="true">@include('ficha.partials.icone', ['nome' => 'documento'])O PDF que você recebe</p>
                                    <div class="fi-folha__papel"><div class="fi-folha__frente">
                                        <p class="fi-folha__topo"><strong>{{ MarcaFicha::NOME }}</strong><span>Exemplo ilustrativo</span></p>
                                        <span class="fi-folha__barra" aria-hidden="true"></span>
                                        <div class="fi-folha__corpo">
                                            <div class="fi-folha__cabeca">
                                                <div><p class="fi-folha__titulo">{{ $p['nome'] }}</p><p class="fi-folha__meta fi-datilo">{{ $folha['meta'] }}</p></div>
                                                <p class="fi-carimbo fi-tom--{{ $folha['tom'] }}"><strong>{{ $folha['carimbo'] }}</strong>{{ $folha['data'] }}</p>
                                            </div>
                                            <ul class="fi-folha__linhas">
                                                @foreach ($folha['linhas'] as [$tom, $linhaTitulo, $linhaTexto, $achado])
                                                    <li class="fi-tom--{{ $tom }}">@include('ficha.partials.icone', ['nome' => EscolhaFicha::ICONE_TOM[$tom]])<span><strong>{{ $linhaTitulo }}</strong><span class="fi-folha__texto">{{ $linhaTexto }}</span></span><em>{{ $achado }}</em></li>
                                                @endforeach
                                            </ul>
                                            <p class="fi-folha__caixa fi-tom--{{ $folha['caixa'][0] }}"><strong>{{ $folha['caixa'][1] }}</strong>{{ $folha['caixa'][2] }}</p>
                                        </div>
                                    </div></div>
                                </figure>
                                <div class="fi-escolha__acoes">
                                    @if ($venda && $p['disponivel'])
                                        <a class="fi-botao" href="{{ MarcaFicha::url('/produtos/'.$slug.'/pedir') }}">Pedir esta ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                                    @endif
                                    <a class="fi-link fi-escolha__mais" href="{{ MarcaFicha::url('/produtos/'.$slug) }}">Ver tudo sobre esta ficha</a>
                                </div>
                            </article>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="fi-secao fi-secao--menta" id="documentos" aria-labelledby="titulo-documentos">
        <div class="fi-largura">
            <p class="fi-rotulo">Consultas avulsas</p>
            <h2 id="titulo-documentos">Precisa só de um documento?</h2>
            <p class="fi-secao__apoio">Peça direto, sem ficha, e receba o documento oficial do cartório ou da prefeitura.</p>
            @include('ficha.partials.catalogo-avulsas')
            <p class="fi-secao__nota">O preço e a taxa do cartório aparecem antes do pagamento. Assinantes pagam menos em todo pedido.</p>
        </div>
    </section>

    <section class="fi-secao" id="como" aria-labelledby="titulo-como">
        <div class="fi-largura fi-como">
            <div class="fi-como__texto">
                <p class="fi-rotulo">Como funciona</p>
                <h2 id="titulo-como">Da matrícula ao PDF, em três passos.</h2>
                <ol class="fi-como__passos">
                    <li><h3>Escolha a ficha e o estado</h3><p>O preço da ficha e a taxa do cartório aparecem na hora, sem cadastro.</p></li>
                    <li><h3>Informe os dados e pague por Pix</h3><p>O número da matrícula e o CPF ou CNPJ de quem assina. O valor exato aparece antes do pagamento.</p></li>
                    <li><h3>Receba a ficha em PDF</h3><p>Acompanhe cada etapa pelo link do pedido. O PDF sai com o sinal de cada item e o que fazer antes de assinar.</p></li>
                </ol>
                <ul class="fi-como__cores">
                    <li class="fi-tom--verde"><strong>Verde</strong> nada que atrapalhe o negócio</li>
                    <li class="fi-tom--amarelo"><strong>Amarelo</strong> algo para esclarecer ou negociar</li>
                    <li class="fi-tom--vermelho"><strong>Vermelho</strong> algo sério, fale com um advogado</li>
                </ul>
            </div>
            <div class="fi-zap">
                <p class="fi-zap__selo"><span aria-hidden="true"></span>Pelo WhatsApp: em desenvolvimento</p>
                <div class="fi-zap__fone" aria-hidden="true">
                    <p class="fi-zap__cab"><b>f</b><span><strong>Ficha do Imóvel</strong><small>atende na hora</small></span></p>
                    <div class="fi-zap__conversa">
                        <p class="eu"><span class="fi-zap__foto"><i></i><i></i><i></i><i></i></span>Confere esta matrícula e o vendedor? CPF 287.***.***-22</p>
                        <p>Recebi. Matrícula 48.213, 4º Registro de Imóveis de São Paulo. O valor exato aparece antes do Pix.</p>
                        <p class="eu">Pode seguir.</p>
                        <p class="fi-zap__pdf">@include('ficha.partials.icone', ['nome' => 'documento'])<span><strong>Ficha-48213.pdf</strong><small class="fi-tom--amarelo">Atenção: 1 ponto para esclarecer</small></span></p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="fi-secao fi-secao--folha" aria-labelledby="titulo-diferenca">
        <div class="fi-largura">
            <h2 id="titulo-diferenca">Imóvel e pessoas no mesmo pedido.</h2>
            <ul class="fi-diferencas">
                <li><h3>Matrícula de qualquer estado</h3><p>Pedida direto ao cartório, nos {{ $estadosMatricula }} estados.</p></li>
                <li><h3>Matrícula explicada</h3><p>Quem é o dono e o que pesa sobre o imóvel, em português claro.</p></li>
                <li><h3>Quem assina, conferido</h3><p>Processos, protestos e dívidas de quem vende ou do dono, e o crédito do inquilino.</p></li>
                <li><h3>Sua marca no PDF <span class="fi-selo fi-selo--neutro">Em breve</span></h3><p>O cliente recebe a ficha com o nome e o logo da sua imobiliária.</p></li>
            </ul>
        </div>
    </section>

    @if ($venda && $planos->isNotEmpty())
        <section class="fi-secao fi-secao--menta" id="planos" aria-labelledby="titulo-planos">
            <div class="fi-largura">
                <h2 id="titulo-planos">Faz ficha toda semana? Assine e receba mais crédito.</h2>
                <p class="fi-secao__apoio">O crédito do mês paga qualquer ficha, e todo pedido sai com desconto. A taxa do cartório é sempre à parte.</p>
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
                <p class="fi-secao__nota">Sem fidelidade. O crédito que sobra passa para o mês seguinte. Em breve, todo plano inclui o PDF com a marca da sua imobiliária.</p>
            </div>
        </section>
    @endif

    <section class="fi-secao" id="perguntas" aria-labelledby="titulo-duvidas">
        <div class="fi-largura fi-duas">
            <div>
                <p class="fi-rotulo">Dúvidas</p>
                <h2 id="titulo-duvidas">Perguntas frequentes</h2>
                <p class="fi-secao__apoio">O que corretores e imobiliárias mais perguntam antes do primeiro pedido.</p>
            </div>
            <div class="fi-duvidas">
                @foreach ([
                    ['O que vem numa ficha?', 'Um PDF que junta a matrícula do imóvel e a situação de quem assina: processos, protestos e dívidas. Cada item tem sinal verde, amarelo ou vermelho e o que fazer antes de assinar.'],
                    ['Preciso do número da matrícula?', 'Para comprar ou anunciar, sim: ele está na cópia da matrícula que o vendedor ou a imobiliária tem. Para alugar, basta o CPF ou CNPJ do inquilino.'],
                    ['Quanto tempo leva?', 'O Posso alugar? costuma sair em minutos. Nas fichas com matrícula, depende do cartório. Você acompanha cada etapa pelo link do pedido.'],
                    ['Quanto custa e como pago?', 'Cada ficha tem preço fechado, mais a taxa do cartório quando há matrícula. O valor exato aparece antes do pagamento, por Pix. Assinantes usam o crédito do mês.'],
                    ['De onde vêm os dados?', 'Do registro de imóveis, dos tribunais, da central de protestos, da dívida ativa da União e das prefeituras atendidas.'],
                    ['A ficha substitui um advogado?', 'Não. Ela mostra o que consta nas fontes oficiais. Se o sinal der vermelho, leve o PDF a um advogado antes de pagar qualquer valor.'],
                    ['Posso mandar a ficha para o meu cliente?', 'Sim. O PDF sai pronto para encaminhar. Em breve, com a marca da sua imobiliária nos planos.'],
                    ['Dá para pedir pelo WhatsApp?', 'Ainda não. O pedido pela foto no WhatsApp está em desenvolvimento. Hoje o pedido é feito pelo site.'],
                ] as [$pergunta, $resposta])
                    <details @if ($loop->first) open @endif><summary>{{ $pergunta }}@include('ficha.partials.icone', ['nome' => 'mais'])</summary><p>{{ $resposta }}</p></details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="fi-hero fi-final" aria-labelledby="titulo-final">
        <div class="fi-largura">
            <div>
                <h2 id="titulo-final">Antes da chave, a <span class="fi-final__palavra"><span class="fi-sr">ficha</span>@include('ficha.partials.logo-palavra')</span>.</h2>
                <p class="fi-hero__apoio">{{ $venda ? 'Confira o próximo imóvel e quem assina antes do sinal. Criar a conta é grátis, sem cartão e sem compromisso.' : 'Os pedidos ainda não estão abertos. Veja o que cada ficha confere.' }}</p>
            </div>
            @if ($venda)
                <a class="fi-botao fi-botao--limao" href="#fichas">Puxar uma ficha @include('ficha.partials.icone', ['nome' => 'seta'])</a>
            @else
                <a class="fi-botao fi-botao--limao" href="#fichas">Ver as fichas @include('ficha.partials.icone', ['nome' => 'seta'])</a>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        // A folha de exemplo anima quando a escolha aparece na tela, não antes (rodaria fora da vista).
        // Sem suporte ou com movimento reduzido, ela fica parada e inteira.
        (function () {
            var escolha = document.querySelector('[data-escolha]');
            if (!escolha || !('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            escolha.classList.add('fi-escolha--espera');
            var observador = new IntersectionObserver(function (entradas) {
                if (!entradas[0].isIntersecting) return;
                escolha.classList.replace('fi-escolha--espera', 'fi-escolha--anima');
                observador.disconnect();
            }, { rootMargin: '0px 0px -25% 0px' });
            observador.observe(escolha);
        })();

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

