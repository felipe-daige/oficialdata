@extends('ficha.layout', ['area' => 'pessoas'])
@php
    use App\Support\Ficha\MarcaFicha;
    // Ficha da pessoa (canvas de 11/12/2026, topo C): a lista datilografada dos 5 temas, o detalhe de cada um, onde a
    // pessoa apareceu e, ao lado, o que pedir antes de assinar. O sinal (✕, !, ✓, –) lê sem cor.
    // Desde 16/12/2026 cada tema tem o atalho dele (ver, consultar, acompanhar) e mostra quando está sendo consultado
    // (js/ficha-pessoa.js atualiza a página sozinha).
    $tons = ['erro' => 'a-tom-vermelho', 'alerta' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', 'vai' => 'a-tom-info', 'neutro' => 'a-tom-neutro'];
    $sinal = ['x' => '✕', 'atencao' => '!', 'ok' => '✓', '-' => '–'];
    $lido = ['x' => 'pesa', 'atencao' => 'olhar com atenção', 'ok' => 'nada consta', '-' => 'não consultado'];
    $selo = ['x' => 'a-tom-vermelho', 'atencao' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', '-' => 'a-tom-neutro'];
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $comDado = array_filter($p['temas'], fn ($t) => $t['consultado'] || $t['agora']);
    $semDado = array_filter($p['temas'], fn ($t) => ! $t['consultado'] && ! $t['agora']);
@endphp

@section('conteudo')
    <a class="pp-voltar" href="{{ MarcaFicha::url('/app/pessoas') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Pessoas</a>

    <div class="pp-ficha" data-pessoa data-marca="{{ $p['marca'] }}" @if ($p['consultando']) data-andamento="{{ MarcaFicha::url('/app/pessoas/'.$p['id'].'/andamento') }}" @endif>
        <article class="pp-folha">
            <header class="pp-topo">
                <div>
                    <p class="a-rotulo">{{ $p['tipo'] }}</p>
                    <h1>{{ $p['nome'] }}</h1>
                    <dl class="pp-dados">
                        <div><dt>{{ $p['pj'] ? 'CNPJ' : 'CPF' }}</dt><dd class="a-datilo">{{ $p['documento'] }}</dd></div>
                        @if ($p['nascimento'])<div><dt>Nascimento</dt><dd>{{ $p['nascimento'] }}</dd></div>@endif
                        @if ($p['conferida_em'])<div><dt>Conferido em</dt><dd>{{ $p['conferida_em'] }}</dd></div>@endif
                    </dl>
                </div>
                <span class="a-selo a-selo--pronto {{ $tons[$p['selo']['tom']] ?? 'a-tom-neutro' }}">{{ $p['selo']['texto'] }}</span>
            </header>

            <section class="pp-resumo" aria-labelledby="pp-resumo-titulo">
                <h2 id="pp-resumo-titulo" class="a-sr">O que conferimos</h2>
                <ul class="pp-temas a-datilo">
                    @foreach ($p['temas'] as $t)
                        <li class="pp-tema pp-tema--{{ $t['agora'] && ! $t['consultado'] ? 'agora' : ($t['icone'] === '-' ? 'nada' : $t['icone']) }}" data-tema="{{ $t['tema'] }}">
                            @if ($t['agora'])<span class="pp-gira" aria-hidden="true"></span>@else<span class="pp-sinal" aria-hidden="true">{{ $sinal[$t['icone']] }}</span>@endif
                            <span class="pp-tema__nome">{{ $t['rotulo'] }}</span>
                            <span class="pp-pontos" aria-hidden="true"></span>
                            <span class="pp-tema__resp">
                                @if ($t['agora'])
                                    {{ $t['consultado'] ? $t['texto'].', atualizando' : 'consultando' }}<span data-conta></span>
                                @else
                                    {{ $t['texto'] }}@if ($lido[$t['icone']] !== $t['texto'] && $t['texto'] !== 'veja no pedido')<span class="a-sr">, {{ $lido[$t['icone']] }}</span>@endif
                                @endif
                            </span>
                            @include('ficha.partials.pessoa-acao', ['t' => $t, 'curto' => true])
                        </li>
                    @endforeach
                </ul>
            </section>

            @foreach ($comDado as $t)
                @php
                    $tema = $t['tema'];
                    // O que pede atenção fica à vista; a lista longa do que está em ordem fica recolhida.
                    // Processos: uma casa por tribunal (pessoa-tribunais), não uma linha por sistema.
                    [$emOrdem, $olhar] = collect($tema === 'processos' && $p['tribunais']['total'] > 0 ? $p['tribunais']['outras'] : $p['fontes'][$tema])->partition(fn (array $f) => $f['icone'] === 'ok');
                    $variosPedidos = count($t['abrir']) > 1;
                @endphp
                <section class="pp-secao" id="tema-{{ $tema }}" aria-labelledby="pp-t-{{ $tema }}" data-tema="{{ $tema }}">
                    <header class="pp-secao__cab">
                        <h2 id="pp-t-{{ $tema }}">{{ $t['rotulo'] }}</h2>
                        @if ($t['consultado'])<span class="a-selo {{ $selo[$t['icone']] }}">{{ $t['texto'] }}</span>@endif
                        @unless ($t['agora'])@include('ficha.partials.pessoa-acao', ['t' => $t, 'curto' => false])@endunless
                    </header>
                    @if ($t['agora'])
                        <div class="pp-vivo" role="status">
                            <span class="pp-vivo__folha" aria-hidden="true"><i></i><i></i><i></i><i></i><b></b></span>
                            <div class="pp-vivo__texto">
                                <strong>Consultando agora</strong>
                                <span>{{ $t['agora']['produto'] }}<span data-conta-longa></span></span>
                                <span class="pp-vivo__barra" aria-hidden="true"><span data-barra></span></span>
                            </div>
                            <a class="pp-acao" href="{{ $t['agora']['link'] }}">Acompanhar @include('ficha.partials.icone', ['nome' => 'seta'])</a>
                        </div>
                        @unless ($t['consultado'])
                            <ul class="pp-espera" aria-hidden="true"><li></li><li></li><li></li></ul>
                        @endunless
                    @endif
                    @if ($tema === 'processos' && $p['processos'] !== [])
                        @foreach (array_chunk($p['processos'], 5) as $bloco => $lista)
                            @if ($bloco === 1)<details class="pp-recolhe"><summary>Ver mais {{ count($p['processos']) - 5 }} {{ count($p['processos']) === 6 ? 'processo' : 'processos' }}</summary>@endif
                            <ul class="pp-processos">
                                @foreach ($lista as $x)
                                    <li>
                                        <p><strong>{{ $x['classe'] }}</strong>@if ($x['alcanca'])<span class="a-selo a-tom-vermelho">Pode alcançar o imóvel</span>@endif</p>
                                        <p class="a-fina"><span class="a-datilo">{{ $x['numero'] }}</span>@if ($x['tribunal']) · {{ $x['tribunal'] }}@endif @if ($x['desde']) · desde {{ $x['desde'] }}@endif</p>
                                        @if ($variosPedidos && $x['link'])<a class="pp-linha-link" href="{{ $x['link'] }}">Abrir Resultado</a>@endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($bloco > 0 && $loop->last)</details>@endif
                        @endforeach
                    @endif
                    @if ($tema === 'protestos' && $p['protestos'] !== [])
                        <div class="pp-rola"><table class="pp-tabela">
                            <thead><tr><th scope="col">Cartório</th><th scope="col">Data</th><th scope="col">Valor</th></tr></thead>
                            <tbody>
                                @foreach ($p['protestos'] as $x)
                                    <tr><td>{{ $x['cartorio'] ?? '-' }}@if (! empty($x['cidade']))<span class="a-fina">{{ $x['cidade'] }}{{ ! empty($x['uf']) ? '/'.$x['uf'] : '' }}</span>@endif</td><td class="a-datilo">{{ $x['data'] ?? '-' }}</td><td class="a-datilo">{{ isset($x['valor']) ? $brl($x['valor']) : '-' }}</td></tr>
                                @endforeach
                            </tbody>
                            @if ($p['protestos_total'] > 0)<tfoot><tr><th scope="row" colspan="2">Total</th><td class="a-datilo">{{ $brl($p['protestos_total']) }}</td></tr></tfoot>@endif
                        </table></div>
                    @endif
                    @if ($tema === 'processos' && $p['tribunais']['total'] > 0)
                        @include('ficha.partials.pessoa-tribunais', ['tr' => $p['tribunais'], 'deNovo' => $t['consultar'][0] ?? null])
                    @endif
                    @foreach ([[$olhar, 'sem resposta ou para olhar'], [$emOrdem, 'sem nada']] as [$grupo, $resumo])
                        @continue($grupo->isEmpty())
                        @if ($grupo->count() > 6)<details class="pp-recolhe"><summary>{{ $grupo->count() }} fontes {{ $resumo }}</summary>@endif
                        <ul class="pp-fontes">
                            @foreach ($grupo as $f)
                                <li class="pp-tema--{{ $f['icone'] }}"><span class="pp-sinal a-datilo" aria-hidden="true">{{ $sinal[$f['icone']] }}</span><span>{{ $f['rotulo'] }}</span><span class="pp-fonte__resp">{{ $f['texto'] }}</span>@if ($variosPedidos && $f['link'])<a class="pp-linha-link" href="{{ $f['link'] }}" aria-label="Abrir o resultado de {{ $f['rotulo'] }}">Abrir</a>@endif</li>
                            @endforeach
                        </ul>
                        @if ($grupo->count() > 6)</details>@endif
                    @endforeach
                    @if ($t['consultado'] && $t['consultar'] !== [] && $tema === 'certidoes')
                        <p class="pp-falta">Ainda dá para tirar</p>
                        @include('ficha.partials.pessoa-consultar', ['itens' => $t['consultar']])
                    @endif
                </section>
            @endforeach

            @if ($semDado !== [])
                <section class="pp-secao" aria-labelledby="pp-sem-dado">
                    <h2 id="pp-sem-dado">{{ $comDado === [] ? 'O que dá para consultar' : 'Ainda não consultado' }}</h2>
                    <p class="a-fina pp-sem-dado">Nenhum pedido desta pessoa consultou estes assuntos. O formulário já abre com ela preenchida.</p>
                    <ul class="pp-opcoes">
                        @foreach ($semDado as $t)
                            @php
                                $uma = count($t['consultar']) === 1 ? $t['consultar'][0] : null;
                                $apoio = match (true) {
                                    $t['abrir'] !== [] => 'O resultado está no pedido: '.$t['abrir'][0]['produto'],
                                    $uma !== null => implode(' · ', array_filter([$uma['nome'] !== $t['rotulo'] ? $uma['nome'] : null, $uma['preco']])),
                                    $t['consultar'] === [] => 'Não está à venda agora.',
                                    default => count($t['consultar']).' certidões para tirar',
                                };
                            @endphp
                            <li id="tema-{{ $t['tema'] }}" data-tema="{{ $t['tema'] }}">
                                <div class="pp-opcoes__cab">
                                    <strong>{{ $t['rotulo'] }}</strong>
                                    <span>{{ $apoio }}</span>
                                </div>
                                @if ($t['abrir'] !== [] || $uma)
                                    @include('ficha.partials.pessoa-acao', ['t' => $t, 'curto' => true])
                                @elseif ($t['consultar'] !== [])
                                    @include('ficha.partials.pessoa-consultar', ['itens' => $t['consultar']])
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="pp-secao" aria-labelledby="pp-onde">
                <header class="pp-secao__cab"><h2 id="pp-onde">Onde apareceu</h2><span class="a-fina">{{ count($p['onde']) === 1 ? '1 pedido' : count($p['onde']).' pedidos' }}</span></header>
                <ul class="pp-onde">
                    @foreach ($p['onde'] as $o)
                        <li>
                            <span class="pp-onde__icone">@include('ficha.partials.icone', ['nome' => $o['icone']])</span>
                            <div class="pp-onde__pedido">
                                <strong>{{ $o['produto'] }}</strong>
                                <span>{{ $o['titulo'] }}@if ($o['lugar']), {{ $o['lugar'] }}@endif</span>
                            </div>
                            <dl class="pp-onde__dados">
                                <div><dt>Entrou como</dt><dd>@foreach ($o['papeis'] as $x)<span>{{ $x['nome'] }}@if ($x['vinculo']), {{ $x['vinculo'] }}@endif</span>@if ($x['achado'])<span class="pp-achado">Achado na matrícula</span>@endif @endforeach</dd></div>
                                <div><dt>Pedido em</dt><dd>{{ $o['data'] }}</dd></div>
                            </dl>
                            <span class="pp-onde__situacao"><span class="a-selo a-tom-{{ $o['tom'] }}">@if ($o['vivo'])<span class="pp-gira pp-gira--p" aria-hidden="true"></span>@endif{{ $o['situacao'] }}</span></span>
                            <a @class(['a-btn', 'pp-onde__abrir', 'a-btn--linha' => $o['rotulo'] !== 'Abrir Resultado']) href="{{ $o['link'] }}">{{ $o['rotulo'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        </article>

        <aside class="pp-lado">
            @if ($p['conferida'] || $p['consultando'])
            <section class="pp-cartao" aria-labelledby="pp-antes">
                <h2 id="pp-antes">Antes de assinar</h2>
                @if ($p['antes'] === [] && $p['consultando'])
                    <p class="a-fina">Ainda estamos consultando. A lista se completa sozinha quando a resposta chegar.</p>
                @elseif ($p['antes'] === [])
                    <p class="a-fina">Pelo que já foi consultado, nada além dos documentos de sempre.</p>
                @else
                    <ul class="pp-antes">@foreach ($p['antes'] as $item)<li>@include('ficha.partials.icone', ['nome' => 'documento']){{ $item }}</li>@endforeach</ul>
                @endif
            </section>
            @endif
            <a class="a-btn" href="{{ MarcaFicha::url('/app/certidoes?aba=consulta&pessoa='.$p['id']) }}">@include('ficha.partials.icone', ['nome' => 'documento'])Tirar uma certidão</a>
            <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/relatorios/posso-comprar/pedir?pessoa='.$p['id']) }}">@include('ficha.partials.icone', ['nome' => 'mais'])Usar numa ficha</a>
            <p class="a-fina pp-guarda">@include('ficha.partials.icone', ['nome' => 'cadeado'])<span><strong>Só você vê.</strong> {{ $p['guarda'] }}</span></p>
            <details class="pp-apagar">
                <summary>Apagar esta pessoa</summary>
                <p class="a-fina">Sai da sua conta o que foi guardado dela. Os pedidos e os PDFs continuam.</p>
                <form method="POST" action="{{ MarcaFicha::url('/app/pessoas/'.$p['id'].'/apagar') }}">@csrf<button class="a-btn a-btn--linha" type="submit">Sim, apagar</button></form>
            </details>
        </aside>
    </div>
    @include('ficha.partials.gaveta', ['fechar' => 'Fechar e voltar à pessoa'])
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-painel.js') }}?v={{ filemtime(public_path('js/ficha-painel.js')) }}" defer></script>
    <script src="{{ MarcaFicha::url('js/ficha-pessoa.js') }}?v={{ filemtime(public_path('js/ficha-pessoa.js')) }}" defer></script>
@endpush
