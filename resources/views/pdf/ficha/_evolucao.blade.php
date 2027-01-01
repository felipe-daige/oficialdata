@if (count($evolucao['meses'] ?? []) > 1)
    @php
        $meses = $evolucao['meses'];
        $emMeses = fn (string $mes) => (int) substr($mes, 0, 4) * 12 + (int) substr($mes, 5) - 1;
        $anoInicial = (int) substr(array_key_first($meses), 0, 4);
        $fimGrafico = max($emMeses(array_key_last($meses)), $emMeses(now('America/Sao_Paulo')->format('Y-m'))) + 1;
        $anoFinal = intdiv($fimGrafico - 1, 12);
        $xDivida = fn (int $mes) => round(6 + ($mes - $anoInicial * 12) / ($fimGrafico - $anoInicial * 12) * 670, 1);
        $yDivida = fn (float $valor) => round(118 - $valor / end($meses) * 94, 1);
        // Só M, L e Z absolutos: o desenhista de SVG do dompdf se perde com os outros.
        $degraus = $bolinhas = '';
        $altura = 118;
        foreach ($meses as $mes => $valor) {
            [$px, $py] = [$xDivida($emMeses($mes)), $yDivida($valor)];
            $degraus .= ($degraus === '' ? "M$px $py" : "L$px {$altura}L$px $py");
            $bolinhas .= '<circle cx="'.$px.'" cy="'.$py.'" r="4" fill="'.$tons['restricao'][0].'"/>';
            $altura = $py;
        }
        $degraus .= "L676 $altura";
        $primeiroX = $xDivida($emMeses(array_key_first($meses)));
        $svgDivida = '<svg xmlns="http://www.w3.org/2000/svg" width="682" height="124" viewBox="0 0 682 124">'
            .'<path d="'.$degraus.'L676 118L'.$primeiroX.' 118Z" fill="'.$tons['restricao'][1].'"/>'
            .'<path d="M0 118L682 118" stroke="#dce2ea" stroke-width="1" fill="none"/>'
            .'<path d="'.$degraus.'" stroke="'.$tons['restricao'][0].'" stroke-width="2.5" fill="none"/>'.$bolinhas.'</svg>';
        $passoAno = (int) ceil(($anoFinal - $anoInicial + 1) / 12);
    @endphp
    <div style="page-break-inside: avoid">
        @include('pdf._secao', ['titulo' => 'Como a Dívida Cresceu', 'icone' => 'historico', 'notaSecao' => 'Só em Aberto, com Valor e Data'])
        <div class="plano" style="width: 682px; height: 146px">
            <img src="data:image/svg+xml;base64,{{ base64_encode($svgDivida) }}" width="682" height="124" alt="" style="position: absolute; left: 0; top: 0">
            @if ($primeiroX < 420)
                <div class="legenda" style="left: {{ $primeiroX }}px; top: {{ $yDivida(reset($meses)) - 20 }}px">{{ $reais(reset($meses)) }}</div>
            @endif
            <div class="legenda" style="right: 6px; top: 2px; font-weight: 700; color: {{ $tons['restricao'][0] }}">{{ $reais(end($meses)) }}</div>
            @foreach (range($anoInicial, $anoFinal, $passoAno) as $ano)
                <div class="legenda" style="left: {{ min($xDivida($ano * 12), 650) }}px; top: 126px">{{ $ano }}</div>
            @endforeach
        </div>
        @if ($evolucao['fora'])
            <div class="apoio">{{ number_format($evolucao['fora'], 0, ',', '.') }} {{ $evolucao['fora'] === 1 ? 'dívida ficou' : 'dívidas ficaram' }} fora do gráfico, sem valor ou data.</div>
        @endif
    </div>
@endif
@if ($evolucao['efeitos'] ?? [])
    <div style="page-break-inside: avoid">
        @include('pdf._secao', ['titulo' => 'O Que Isso Muda', 'icone' => 'alerta', 'notaSecao' => null])
        <div class="quadro">
            @foreach ($evolucao['efeitos'] as $efeito)
                <div style="{{ $loop->first ? '' : 'margin-top: 8px' }}">{{ $efeito }}</div>
            @endforeach
        </div>
    </div>
@endif
