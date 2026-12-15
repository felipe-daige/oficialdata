@extends('ficha.layout', ['area' => 'pessoas'])
@php
    use App\Support\Ficha\FichaDaPessoa;
    use App\Support\Ficha\MarcaFicha;
    // Ficha da pessoa (canvas de 11/12/2026, topo C): a lista datilografada dos 5 temas, o detalhe de cada um, onde a
    // pessoa apareceu e, ao lado, o que pedir antes de assinar. O sinal (✕, !, ✓, –) lê sem cor.
    $tons = ['erro' => 'a-tom-vermelho', 'alerta' => 'a-tom-amarelo', 'ok' => 'a-tom-verde', 'vai' => 'a-tom-info', 'neutro' => 'a-tom-neutro'];
    $sinal = ['x' => '✕', 'atencao' => '!', 'ok' => '✓', '-' => '–'];
    $lido = ['x' => 'pesa', 'atencao' => 'olhar com atenção', 'ok' => 'nada consta', '-' => 'não consultado'];
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp

@section('conteudo')
    <a class="pp-voltar" href="{{ MarcaFicha::url('/app/pessoas') }}">@include('ficha.partials.icone', ['nome' => 'voltar'])Pessoas</a>

    <div class="pp-ficha">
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

            @if (! $p['conferida'])
                {{-- O Vigia e a busca de imóveis não devolvem o resultado por pessoa: dizer "não consultado" seria falso. --}}
                <p class="pp-secao">{{ $p['selo']['texto'] === 'Consultando' ? 'O resultado aparece aqui quando o pedido ficar pronto.' : 'Ainda não há um resumo desta pessoa aqui. Se ela entrou num relatório, o resultado está no PDF dele, em "Onde apareceu".' }}</p>
            @else
            <section class="pp-resumo" aria-labelledby="pp-resumo-titulo">
                <h2 id="pp-resumo-titulo" class="a-sr">O que conferimos</h2>
                <ul class="pp-temas a-datilo">
                    @foreach ($p['temas'] as $t)
                        <li class="pp-tema pp-tema--{{ $t['icone'] === '-' ? 'nada' : $t['icone'] }}">
                            <a href="#tema-{{ $t['tema'] }}">
                                <span class="pp-sinal" aria-hidden="true">{{ $sinal[$t['icone']] }}</span>
                                <span class="pp-tema__nome">{{ $t['rotulo'] }}</span>
                                <span class="pp-pontos" aria-hidden="true"></span>
                                <span class="pp-tema__resp">{{ $t['texto'] }}<span class="a-sr">, {{ $lido[$t['icone']] }}</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
            @endif

            @foreach (FichaDaPessoa::TEMAS as $tema => $rotulo)
                @continue(! $p['conferida'])
                <section class="pp-secao" id="tema-{{ $tema }}" aria-labelledby="pp-t-{{ $tema }}">
                    <h2 id="pp-t-{{ $tema }}">{{ $rotulo }}</h2>
                    @if ($tema === 'processos' && $p['processos'] !== [])
                        <ul class="pp-processos">
                            @foreach ($p['processos'] as $x)
                                <li>
                                    <p><strong>{{ $x['classe'] }}</strong>@if ($x['alcanca'])<span class="a-selo a-tom-vermelho">Pode alcançar o imóvel</span>@endif</p>
                                    <p class="a-fina"><span class="a-datilo">{{ $x['numero'] }}</span>@if ($x['tribunal']) · {{ $x['tribunal'] }}@endif @if ($x['desde']) · desde {{ $x['desde'] }}@endif</p>
                                </li>
                            @endforeach
                        </ul>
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
                    @if ($p['fontes'][$tema] === [])
                        <p class="a-fina">Não consultado nos pedidos desta pessoa.</p>
                    @else
                        <ul class="pp-fontes">
                            @foreach ($p['fontes'][$tema] as $f)
                                <li class="pp-tema--{{ $f['icone'] }}"><span class="pp-sinal a-datilo" aria-hidden="true">{{ $sinal[$f['icone']] }}</span><span>{{ $f['rotulo'] }}</span><span class="pp-fonte__resp">{{ $f['texto'] }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach

            <section class="pp-secao" aria-labelledby="pp-onde">
                <h2 id="pp-onde">Onde apareceu</h2>
                <ul class="pp-onde">
                    @foreach ($p['onde'] as $o)
                        <li>
                            <p class="a-rotulo a-rotulo--suave">{{ $o['papel'] }}@if ($o['produto']) · {{ $o['produto'] }}@endif</p>
                            @if ($o['imovel'] || $o['vinculo'] || $o['achado'])
                                <p>{{ $o['imovel'] }}@if ($o['imovel'] && $o['vinculo']), @endif{{ $o['vinculo'] }}@if ($o['achado'])<span class="pp-achado">Achado na matrícula</span>@endif</p>
                            @endif
                            <p class="a-fina">{{ $o['data'] }}@if ($o['link']) · <a href="{{ $o['link'] }}">abrir a ficha</a>@endif</p>
                        </li>
                    @endforeach
                </ul>
            </section>
        </article>

        <aside class="pp-lado">
            @if ($p['conferida'])
            <section class="pp-cartao" aria-labelledby="pp-antes">
                <h2 id="pp-antes">Antes de assinar</h2>
                @if ($p['antes'] === [])
                    <p class="a-fina">Nada além dos documentos de sempre.</p>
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
@endsection
