@extends('ficha.layout', ['area' => 'pessoas'])
@php
    use App\Support\Ficha\MarcaFicha;
    // Ficha da pessoa (canvas de 11/12/2026, topo C): a lista datilografada dos 5 temas, o detalhe de cada um, onde a
    // pessoa apareceu e, ao lado, o que pedir antes de assinar. O sinal (✕, !, ✓, –) lê sem cor.
    // Desde 16/12/2026 cada tema tem o atalho dele (ver, consultar, acompanhar) e mostra quando está sendo consultado
    // (js/ficha-pessoa.js atualiza a página sozinha).
    $tons = ['erro' => 'a-tom-vermelho', 'alerta' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', 'vai' => 'a-tom-info', 'neutro' => 'a-tom-neutro'];
    $iconesTema = [
        'processos' => 'balanca',
        'protestos' => 'recibo',
        'dividas' => 'dinheiro',
        'certidoes' => 'certificado',
        'sancoes' => 'escudo',
    ];
    $sinal = ['x' => '✕', 'atencao' => '!', 'ok' => '✓', '-' => '–'];
    $lido = ['x' => 'pesa', 'atencao' => 'olhar com atenção', 'ok' => 'nada consta', '-' => 'não consultado'];
    $selo = ['x' => 'a-tom-vermelho', 'atencao' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', '-' => 'a-tom-neutro'];
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $pedidosPorLink = array_column($p['onde'], null, 'link');
    $comDado = array_filter($p['temas'], fn ($t) => $t['consultado'] || $t['agora']);
    $semDado = array_filter($p['temas'], fn ($t) => ! $t['consultado'] && ! $t['agora']);
    $im = $p['imoveis'];
@endphp

@section('conteudo')
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    <a class="pp-voltar" href="{{ MarcaFicha::url('/app/pessoas') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Pessoas</a>

    <div class="pp-ficha" data-pessoa data-marca="{{ $p['marca'] }}" @if ($p['consultando'] || $im['agora']) data-andamento="{{ MarcaFicha::url('/app/pessoas/'.$p['id'].'/andamento') }}" @endif>
        <article class="pp-folha">
            <header class="pp-topo">
                <div>
                    <div class="pp-identidade">
                        <span class="pp-identidade__icone">
                            @include('ficha.partials.icone', ['nome' => $p['pj'] ? 'predio' : 'perfil'])
                        </span>
                        <div>
                            <p class="a-rotulo">{{ $p['tipo'] }}</p>
                            <h1>{{ $p['nome'] }}</h1>
                        </div>
                    </div>
                    <dl class="pp-dados">
                        <div><dt>{{ $p['pj'] ? 'CNPJ' : 'CPF' }}</dt><dd class="a-datilo">{{ $p['documento'] }}</dd></div>
                        @if ($p['nascimento'])<div><dt>Nascimento</dt><dd>{{ $p['nascimento'] }}</dd></div>@endif
                        @if ($p['conferida_em'])<div><dt>Conferido em</dt><dd>{{ $p['conferida_em'] }}</dd></div>@endif
                    </dl>
                    <div class="pp-acoes-pessoa">
                        <a class="pp-ir-pedidos" href="{{ MarcaFicha::url('/app/pessoas/'.$p['id'].'/editar') }}" data-relatorio data-titulo="Editar pessoa">Editar</a>
                        @if ($p['onde'])
                            <a class="pp-ir-pedidos" href="#pp-onde">@include('ficha.partials.icone', ['nome' => 'historico'])Ver pedidos e resultados ({{ count($p['onde']) }})</a>
                        @endif
                    </div>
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
                    {{-- Imóveis não é aprovação nem pendência: só diz quantos apareceram e quantos falta confirmar. --}}
                    <li class="pp-tema pp-tema--{{ $im['agora'] && $im['total'] === 0 ? 'agora' : ($im['confirmar'] > 0 ? 'atencao' : ($im['total'] > 0 ? 'ok' : 'nada')) }}">
                        @if ($im['agora'])<span class="pp-gira" aria-hidden="true"></span>@else<span class="pp-sinal" aria-hidden="true">{{ $im['confirmar'] > 0 ? '!' : ($im['total'] > 0 ? '✓' : '–') }}</span>@endif
                        <span class="pp-tema__nome">Imóveis</span>
                        <span class="pp-pontos" aria-hidden="true"></span>
                        <span class="pp-tema__resp">{{ $im['resumo'] }}</span>
                        @if ($im['total'] > 0 || ! $im['procurar'] || $im['agora'])
                            <a class="pp-acao" href="#tema-imoveis" aria-label="Ver imóveis">Ver</a>
                        @else
                            <a class="pp-acao pp-acao--pedir" href="{{ $im['procurar']['url'] }}" data-relatorio data-titulo="{{ $im['procurar']['nome'] }}" aria-label="Procurar imóveis nos cartórios">Consultar</a>
                        @endif
                    </li>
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
                        <div class="pp-secao__titulo">
                            <h2 id="pp-t-{{ $tema }}">
                                @include('ficha.partials.icone', ['nome' => $iconesTema[$tema]])
                                {{ $t['rotulo'] }}
                            </h2>
                            @if ($t['consultado'])<span class="a-selo {{ $selo[$t['icone']] }}">{{ $t['texto'] }}</span>@endif
                        </div>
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
                                <li class="pp-tema--{{ $f['icone'] }}"><span class="pp-sinal a-datilo" aria-hidden="true">{{ $sinal[$f['icone']] }}</span>
                                    <span class="pp-fonte__nome">
                                        @include('ficha.partials.orgaos', ['logos' => [\App\Support\Ficha\OrgaosFicha::daFonte($f['chave'], $f['rotulo'])], 'tam' => 'p'])
                                        <span>{{ $f['rotulo'] }}</span>
                                    </span>
                                    <span class="pp-fonte__resp">{{ $f['texto'] }}</span>@if ($variosPedidos && $f['link'])<a class="pp-linha-link" href="{{ $f['link'] }}" aria-label="Abrir o resultado de {{ $f['rotulo'] }}">Abrir</a>@endif</li>
                            @endforeach
                        </ul>
                        @if ($grupo->count() > 6)</details>@endif
                    @endforeach
                    @if ($t['consultado'] && $t['consultar'] !== [] && $tema === 'certidoes')
                        <p class="pp-falta">Ainda dá para tirar</p>
                        @include('ficha.partials.pessoa-consultar', ['itens' => $t['consultar']])
                    @endif
                    {{-- No celular o atalho do tema vem no pé, depois do dado, com a largura toda. --}}
                    @unless ($t['agora'])<div class="pp-secao__pe">@include('ficha.partials.pessoa-acao', ['t' => $t, 'curto' => false])</div>@endunless
                </section>
            @endforeach

            @include('ficha.partials.pessoa-imoveis')

            @if ($semDado !== [])
                @php
                    // Uma linha por consulta. Assuntos que levam ao mesmo formulário (dívidas e sanções no Posso comprar?) dividem a linha.
                    $ofertas = [];
                    foreach ($semDado as $t) {
                        $base = ['id' => 'tema-'.$t['tema'], 'temas' => [$t['rotulo']]];
                        if ($t['abrir'] !== []) {
                            $ofertas[] = $base + ['nome' => 'O resultado está no pedido: '.$t['abrir'][0]['produto'], 'url' => $t['abrir'][0]['link'], 'gaveta' => false, 'acao' => $t['abrir'][0]['rotulo'], 'icone' => 'documento'];
                        } elseif ($t['consultar'] === []) {
                            $ofertas[] = $base + ['nome' => 'Não está à venda agora', 'icone' => 'relogio'];
                        } else {
                            foreach ($t['consultar'] as $n => $c) {
                                $junto = collect($ofertas)->search(fn ($o) => ($o['url'] ?? null) === $c['url']);
                                if ($junto !== false) {
                                    $ofertas[$junto]['temas'][] = mb_strtolower($t['rotulo']);
                                    $ofertas[$junto]['ancoras'][] = 'tema-'.$t['tema'];
                                } else {
                                    $ofertas[] = ($n === 0 ? $base : ['temas' => [$t['rotulo']]]) + $c;
                                }
                            }
                        }
                    }
                    foreach ($ofertas as &$o) {
                        $o['tema'] = count($o['temas']) > 1 ? implode(', ', array_slice($o['temas'], 0, -1)).' e '.end($o['temas']) : $o['temas'][0];
                    }
                    unset($o);
                @endphp
                <section class="pp-secao" aria-labelledby="pp-sem-dado">
                    <header class="pp-secao__cab">
                        <div class="pp-secao__titulo"><h2 id="pp-sem-dado">{{ $comDado === [] ? 'O que dá para consultar' : 'Ainda não consultado' }}</h2></div>
                    </header>
                    <p class="a-fina pp-sem-dado">O formulário já abre com esta pessoa preenchida.</p>
                    @include('ficha.partials.pessoa-consultar', ['itens' => $ofertas])
                </section>
            @endif

            @include('ficha.partials.dados-da-pessoa')
            @if ($p['onde'])
            <section class="pp-secao" aria-labelledby="pp-onde">
                <header class="pp-secao__cab"><h2 id="pp-onde" tabindex="-1">Onde apareceu</h2><span class="a-fina">{{ count($p['onde']) === 1 ? '1 pedido' : count($p['onde']).' pedidos' }}</span></header>
                <ul class="pp-onde">
                    @foreach ($p['onde'] as $o)
                        <li @class(['pp-onde--vivo' => $o['vivo']]) data-pedido="{{ $o['id'] }}">
                            <span class="pp-onde__icone" aria-hidden="true">@include('ficha.partials.icone', ['nome' => $o['icone']])</span>
                            <div class="pp-onde__pedido">
                                <strong>{{ $o['produto'] }}</strong>
                                <span>{{ $o['titulo'] }}@if ($o['lugar']), {{ $o['lugar'] }}@endif</span>
                            </div>
                            <span class="pp-onde__situacao"><span class="a-selo a-tom-{{ $o['tom'] }}">@if ($o['vivo'])<span class="pp-gira pp-gira--p" aria-hidden="true"></span>@endif{{ $o['situacao'] }}</span></span>
                            <dl class="pp-onde__dados">
                                <div><dt>Entrou como</dt><dd>@foreach ($o['papeis'] as $x)<span>{{ $x['nome'] }}@if ($x['vinculo']), {{ $x['vinculo'] }}@endif</span>@if ($x['achado'])<span class="pp-achado">Achado na matrícula</span>@endif @endforeach</dd></div>
                                <div><dt>Pedido em</dt><dd>{{ $o['data'] }}</dd></div>
                            </dl>
                            @if ($o['vivo'])
                                <div class="pp-onde__vivo" role="status">
                                    <span class="pp-vivo__barra" data-sem-conta aria-hidden="true"><span data-barra-pedido></span></span>
                                    <span class="pp-onde__conta"><strong>Consultando agora</strong><span data-conta-pedido>. Os resultados aparecem aqui assim que chegam.</span></span>
                                </div>
                            @endif
                            <div class="pp-onde__acoes">
                                @include('ficha.partials.pessoa-reconsultar', ['pedido' => $o])
                                <a @class(['a-btn', 'pp-onde__abrir', 'a-btn--linha' => $o['rotulo'] !== 'Abrir Resultado']) href="{{ $o['link'] }}">@if ($o['rotulo'] === 'Abrir Resultado')@include('ficha.partials.icone', ['nome' => 'olho']) @endif{{ $o['rotulo'] }}</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
            @endif
        </article>

        <aside class="pp-lado">
            @if ($p['conferida'] || $p['consultando'])
                @php
                    $pesa = collect($p['antes'])->contains('tom', 'erro');
                    $estado = match (true) {
                        $pesa => ['tom' => 'erro', 'icone' => 'alerta', 'titulo' => 'Peça antes de assinar'],
                        $p['antes'] !== [] => ['tom' => 'alerta', 'icone' => 'info', 'titulo' => 'Quase lá'],
                        $p['consultando'] => ['tom' => 'vai', 'icone' => null, 'titulo' => 'Ainda consultando'],
                        default => ['tom' => 'ok', 'icone' => 'certo-circulo', 'titulo' => 'Nada pesou até agora'],
                    };
                @endphp
                <section class="pp-cartao pp-antes-cartao pp-antes--{{ $estado['tom'] }}" aria-labelledby="pp-antes">
                    <p class="a-rotulo">Antes de assinar</p>
                    <h2 id="pp-antes" class="pp-antes__estado">@if ($estado['icone'])@include('ficha.partials.icone', ['nome' => $estado['icone']])@else<span class="pp-gira" aria-hidden="true"></span>@endif{{ $estado['titulo'] }}</h2>
                    @if ($p['antes'] === [])
                        <p class="a-fina">{{ $p['consultando'] ? 'A lista se completa sozinha quando a resposta chegar.' : 'Pelo que já foi consultado, bastam os documentos de sempre.' }}</p>
                    @else
                        <ul class="pp-antes">
                            @foreach ($p['antes'] as $item)
                                <li class="pp-antes--{{ $item['tom'] }}">
                                    @include('ficha.partials.icone', ['nome' => $item['tom'] === 'erro' ? 'documento' : 'historico'])
                                    <div>
                                        <strong>{{ $item['titulo'] }}</strong>
                                        <span>{{ $item['texto'] }}</span>
                                        @if (! empty($item['acao']))
                                            <a class="pp-acao" href="{{ $item['acao']['url'] }}" @if ($item['acao']['gaveta']) data-relatorio data-titulo="{{ $item['acao']['nome'] }}" @endif>{{ $item['acao']['rotulo'] }}</a>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($p['consultando'])<p class="a-fina pp-antes__ainda"><span class="pp-gira pp-gira--p" aria-hidden="true"></span>Ainda consultando. A lista pode crescer.</p>@endif
                    @endif
                </section>
            @endif
            <section class="pp-cartao pp-mais" aria-labelledby="pp-mais">
                <h2 id="pp-mais">Pedir mais desta pessoa</h2>
                <a class="a-btn" href="{{ MarcaFicha::url('/app/consultas?pessoa='.$p['id']) }}">@include('ficha.partials.icone', ['nome' => 'documento'])Tirar uma certidão</a>
                <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/relatorios/posso-comprar/pedir?pessoa='.$p['id']) }}">@include('ficha.partials.icone', ['nome' => 'mais'])Usar numa ficha</a>
                <p class="a-fina pp-guarda">@include('ficha.partials.icone', ['nome' => 'cadeado'])<span><strong>Só você vê.</strong> {{ $p['guarda'] }}</span></p>
            </section>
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
