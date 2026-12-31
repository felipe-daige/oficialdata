{{-- Primeira página do PDF da Ficha ("Posso comprar?" e "Pronto para anunciar"): o laudo, escrito para quem compra
     ou para o corretor. A resposta, cada ponto com o que significa e o que fazer, e o que conferimos em perguntas.
     Os detalhes vêm nas páginas seguintes. Textos e cores: App\Support\Reports\LaudoImovel. Sem travessão. --}}
@php
    $laudoDados = compact('conferencia', 'leituraDados', 'vendedores', 'donos', 'donosSemDocumento', 'prefeitura', 'semResposta', 'semaforo', 'achadosMatricula', 'processosOnus', 'conferenciaCib', 'modo');
    $comoDono = $anunciar || $regular;
    $laudoPontos = \App\Support\Reports\LaudoImovel::pontos($laudoDados, $comoDono);
    $laudoSinal = \App\Support\Reports\LaudoImovel::sinal($semaforo, $laudoPontos, $comoDono, $regular);
    $laudoQuadros = \App\Support\Reports\LaudoImovel::quadros($laudoDados, $comoDono);
    $junto = fn ($x) => \App\Support\Reports\TextoPdf::junto((string) $x);
    $laudoCores = \App\Support\Reports\LaudoImovel::CORES;
    $laudoCor = $laudoCores[$laudoSinal['cor']];
    $laudoQuem = collect((array) ($conferencia['vendedores'] ?? []))->pluck('nome')->filter()
        ->map(fn ($n) => \App\Support\Reports\LaudoImovel::nome($n))->implode(', ') ?: \App\Support\Reports\LaudoImovel::nome($nome ?: $pedido->documentoFormatado());
@endphp
<p class="laudo-kicker">{{ $regular ? 'MEU IMÓVEL ESTÁ REGULAR?' : ($anunciar ? 'PRONTO PARA ANUNCIAR' : 'POSSO COMPRAR ESTE IMÓVEL?') }}</p>
<h1 class="laudo-nome">Matrícula {{ $imovel['matricula'] ?? '-' }}</h1>
@if(filled($leituraDados['imovel']['endereco'] ?? null))<p class="laudo-onde">{{ $junto($leituraDados['imovel']['endereco']) }}</p>@endif
<p class="laudo-onde">{{ $imovel['cartorio'] ?? '-' }}º Registro de Imóveis de {{ $imovel['municipio'] ?? '' }}/{{ $imovel['uf'] ?? '' }}</p>
<p class="laudo-meta">{{ $comoDono ? 'Dono' : 'Quem vende' }}: {{ $laudoQuem }}{!! mb_strlen($laudoQuem) > 48 ? '<br>' : ' · ' !!}Emitido em {{ $emitidoEm }}</p>

<div class="laudo-sinal" style="background-color: {{ $laudoCor['fundo'] }}; border-color: {{ $laudoCor['borda'] }};"><table class="laudo-sinal-t"><tr>
    <td class="laudo-sinal-icone"><div class="laudo-circulo" style="background-color: {{ $laudoCor['ponto'] }};">{{ $laudoSinal['cor'] === 'verde' ? '✓' : '!' }}</div></td>
    <td class="laudo-sinal-corpo">
        <p class="laudo-rotulo" style="color: {{ $laudoCor['texto'] }};">{{ mb_strtoupper($laudoSinal['rotulo']) }}</p>
        <p class="laudo-titulo" style="color: {{ $laudoCor['texto'] }};">{{ $laudoSinal['titulo'] }}</p>
        <p class="laudo-frase">{{ $junto($laudoSinal['frase']) }}</p>
    </td>
</tr></table></div>

@php $icone = fn (string $nome, string $cor = '#10422E') => \App\Support\Reports\IconePdf::uri($nome, $cor); @endphp
<h2 class="laudo-h"><img class="laudo-h-icone" src="{{ $icone('certo-circulo') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> O que conferimos</h2>
<table class="laudo-quadros">
@foreach(array_chunk($laudoQuadros, 2) as $linha)
    <tr>
    @foreach([0, 1] as $i)
        <td class="{{ $i === 1 ? 'ultimo' : '' }}">@isset($linha[$i])
            <div class="quadro"><table class="quadro-t"><tr>
                <td class="quadro-icone"><img src="{{ $icone($linha[$i]['icone'], '#56625B') }}" alt="" width="15" height="15" style="width: 4mm; height: 4mm;"></td>
                <td>
                    <p class="quadro-pergunta">{{ $linha[$i]['pergunta'] }}</p>
                    <p class="quadro-resposta" style="color: {{ $laudoCores[$linha[$i]['cor']]['texto'] }};"><span class="ponto" style="background-color: {{ $laudoCores[$linha[$i]['cor']]['ponto'] }};"></span>{{ $linha[$i]['resposta'] }}</p>
                </td>
            </tr></table></div>
        @endisset</td>
    @endforeach
    </tr>
@endforeach
</table>
<p class="laudo-fonte">Consultas em fontes oficiais. O resultado de cada uma está nas páginas seguintes.</p>

@if($laudoPontos !== [])
@foreach($laudoPontos as $p)
@php $c = $laudoCores[$p['cor']]; @endphp
@if($loop->first)<div class="laudo-junto">
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('lupa') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> O que achamos e o que fazer</h2>
@endif
<div class="laudo-card"><table class="laudo-card-t"><tr>
    <td class="laudo-card-icone"><div class="laudo-bola" style="background-color: {{ $c['fundo'] }};"><img src="{{ $icone($p['icone'], $c['ponto']) }}" alt="" width="19" height="19" style="width: 5mm; height: 5mm;"></div></td>
    <td class="laudo-card-corpo">
        <table class="laudo-card-topo"><tr>
            <td><p class="laudo-ponto-t">{{ $p['titulo'] }}</p></td>
            <td class="laudo-card-selo"><span class="pilula" style="background-color: {{ $c['fundo'] }}; color: {{ $c['texto'] }};">{{ $c['rotulo'] }}</span></td>
        </tr></table>
        @foreach(array_filter((array) $p['detalhe']) as $detalhePonto)<p class="laudo-ponto-d">{{ $detalhePonto }}</p>@endforeach
        @if($p['significa'])<p class="laudo-ponto-s">{{ $junto($p['significa']) }}</p>@endif
        @if($p['fazer'])
        <table class="laudo-fazer"><tr>
            <td class="laudo-fazer-icone"><img src="{{ $icone('seta') }}" alt="" width="13" height="13" style="width: 3.6mm; height: 3.6mm;"></td>
            <td><strong>O que fazer:</strong> {{ $junto($p['fazer']) }}</td>
        </tr></table>
        @endif
    </td>
</tr></table></div>
@if($loop->first)</div>
@endif
@endforeach
@endif

{{-- O título anda com o primeiro item: sozinho no pé da página, ele não diz nada. --}}
@foreach($checklist as $itemLista)
@php $it = \App\Support\Reports\LaudoImovel::itemDaLista($itemLista); @endphp
@if($loop->first)<div class="laudo-junto">
<h2 class="laudo-h laudo-h-pontos"><img class="laudo-h-icone" src="{{ $icone('lista') }}" alt="" width="17" height="17" style="width: 4.6mm; height: 4.6mm;"> {{ $regular ? 'Para deixar em ordem' : ($anunciar ? 'Antes de anunciar' : 'Antes de assinar') }}</h2>
<p class="laudo-apoio">{{ ($anunciar || $regular) ? 'O que ter em mãos e onde pedir. Marque conforme for juntando.' : 'O que pedir e a quem. Marque conforme for recebendo.' }}</p>
@endif
<table class="laudo-checklist"><tr>
    <td class="ck-caixa"><div class="laudo-caixa"></div></td>
    <td class="ck-texto"><p class="ck-item">{{ $it['titulo'] }}</p><p class="ck-porque">{{ $junto($it['apoio']) }}</p></td>
    <td class="ck-quem">@if($it['quem'])<span class="ck-tag">{{ $it['quem'] }}</span>@endif</td>
</tr></table>
@if($loop->first)</div>
@endif
@endforeach
