{{--
    Gráfico de colunas do console (empilhado quando há mais de uma série), desenhado no servidor.

    HTML e CSS, não SVG com viewBox: o texto dos eixos não encolhe junto com o gráfico no celular,
    e não há biblioteca de JS para religar a cada navegação do SPA. A dica de hover/teclado é o
    script inline de `analytics.blade.php`, que lê os `data-*` das colunas; a tabela recolhida no
    rodapé tem todos os valores, então nada depende da dica.

    Parâmetros:
      $id        prefixo único dos ids
      $titulo    título do gráfico
      $resumo    linha de apoio sob o título
      $baldes    lista do AdminAnalyticsService::serie()
      $series    [['chave' => 'assinaturas', 'rotulo' => 'Assinaturas', 'cor' => 1], ...] (de baixo para cima)
      $formato   'reais' | 'numero'
      $unidade   'dia' | 'semana' (para o rótulo de navegação)
      $detalhe   fn(array $balde): ?string, linha extra na dica e na tabela (opcional)
      $vazio     mensagem quando todas as colunas são zero
--}}
@php
    $detalhe ??= null;
    $reaisCompleto = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $reaisEixo = fn ($v) => $v >= 10000
        ? 'R$ '.number_format($v / 1000, fmod($v, 1000) == 0 ? 0 : 1, ',', '.').' mil'
        : 'R$ '.number_format($v, 0, ',', '.');
    $numero = fn ($v) => number_format((float) $v, 0, ',', '.');
    $valorFmt = $formato === 'reais' ? $reaisCompleto : $numero;
    $eixoFmt = $formato === 'reais' ? $reaisEixo : $numero;

    $n = count($baldes);
    $totais = array_map(fn ($b) => array_sum(array_map(fn ($s) => (float) $b[$s['chave']], $series)), $baldes);
    $escala = \App\Support\Admin\EscalaGrafico::para($totais ? max($totais) : 0, inteiro: $formato !== 'reais');
    $teto = $escala['teto'];
    $tudoZero = array_sum($totais) == 0;

    // Rótulos do eixo X: poucos, sempre incluindo a coluna mais recente. Em telas estreitas os
    // alternados somem (`ax-x--alt`), para dois rótulos nunca encostarem.
    $passo = match (true) { $n <= 8 => 1, $n <= 16 => 3, $n <= 45 => 7, default => 14 };
    $rotulados = array_values(array_filter(range(0, max(0, $n - 1)), fn ($i) => ($n - 1 - $i) % $passo === 0));
    $alternados = count($rotulados) > 4 ? array_flip(array_filter($rotulados, fn ($i) => intdiv($n - 1 - $i, $passo) % 2 === 1)) : [];

    $unidadePlural = $unidade === 'semana' ? 'semanas' : 'dias';
    $tituloDica = fn ($b) => $b['rotulo_longo'].($b['parcial'] ? ' · parcial, '.$b['dias'].' de 7 dias' : '');
@endphp

<figure class="ax-grafico" data-ax-grafico aria-labelledby="{{ $id }}-titulo">
    <div class="ax-grafico-cabeca">
        <figcaption>
            <h3 id="{{ $id }}-titulo">{{ $titulo }}</h3>
            <p>{{ $resumo }}</p>
        </figcaption>
        @if(count($series) > 1)
            <ul class="ax-legenda" aria-label="Legenda">
                @foreach($series as $serie)
                    <li><span class="ax-chave ax-cor-{{ $serie['cor'] }}" aria-hidden="true"></span>{{ $serie['rotulo'] }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    <div class="ax-plot @if($formato === 'reais') ax-plot--reais @endif">
        <div class="ax-eixo-y" aria-hidden="true">
            @foreach($escala['ticks'] as $tick)
                <span style="bottom: {{ round($tick / $teto * 100, 3) }}%">{{ $eixoFmt($tick) }}</span>
            @endforeach
        </div>

        <div class="ax-area" tabindex="0" role="group" data-ax-area
             aria-label="{{ $titulo }}. Use as setas para percorrer os {{ $unidadePlural }}."
             aria-describedby="{{ $id }}-tabela-resumo">
            @foreach($escala['ticks'] as $tick)
                <i class="ax-grade @if($loop->first) ax-grade--base @endif" style="bottom: {{ round($tick / $teto * 100, 3) }}%" aria-hidden="true"></i>
            @endforeach

            <div class="ax-colunas" style="grid-template-columns: repeat({{ max(1, $n) }}, minmax(0, 1fr))" aria-hidden="true">
                @foreach($baldes as $i => $balde)
                    @php
                        $linhas = array_map(fn ($s) => [$s['rotulo'], $valorFmt($balde[$s['chave']]), $s['cor']], $series);
                        $extra = $detalhe ? $detalhe($balde) : null;
                    @endphp
                    <div @class(['ax-coluna', 'ax-coluna--parcial' => $balde['parcial']]) data-ax-coluna
                         data-titulo="{{ $tituloDica($balde) }}"
                         data-total="{{ $valorFmt($totais[$i]) }}"
                         data-linhas="{{ count($series) > 1 ? json_encode($linhas, JSON_UNESCAPED_UNICODE) : '[]' }}"
                         @if($extra) data-extra="{{ $extra }}" @endif>
                        @if($totais[$i] > 0)
                            <span class="ax-barra" style="height: {{ round($totais[$i] / $teto * 100, 3) }}%">
                                @foreach($series as $serie)
                                    @if($balde[$serie['chave']] > 0)
                                        <span class="ax-cor-{{ $serie['cor'] }}" style="flex-grow: {{ (float) $balde[$serie['chave']] }}"></span>
                                    @endif
                                @endforeach
                            </span>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($tudoZero)
                <p class="ax-vazio">{{ $vazio }}</p>
            @endif

            <div class="ax-dica" data-ax-dica role="status" aria-live="polite" hidden></div>
        </div>

        <div class="ax-eixo-x" aria-hidden="true">
            @foreach($rotulados as $i)
                @php $centro = ($i + 0.5) / max(1, $n) * 100; @endphp
                <span @class(['ax-x--alt' => isset($alternados[$i])])
                      style="left: {{ round($centro, 3) }}%">{{ $baldes[$i]['rotulo'] }}</span>
            @endforeach
        </div>
    </div>

    <details class="ax-tabela">
        <summary id="{{ $id }}-tabela-resumo">Ver dados em tabela</summary>
        <div class="ax-tabela-rolagem">
            <table>
                <thead>
                    <tr>
                        <th scope="col">{{ $unidade === 'semana' ? 'Semana' : 'Dia' }}</th>
                        @if(count($series) > 1)
                            @foreach($series as $serie)<th scope="col">{{ $serie['rotulo'] }}</th>@endforeach
                        @endif
                        <th scope="col">{{ count($series) > 1 ? 'Total' : $series[0]['rotulo'] }}</th>
                        @if($detalhe)<th scope="col">Detalhe</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach(array_reverse($baldes, true) as $i => $balde)
                        <tr>
                            <th scope="row">{{ $tituloDica($balde) }}</th>
                            @if(count($series) > 1)
                                @foreach($series as $serie)<td>{{ $valorFmt($balde[$serie['chave']]) }}</td>@endforeach
                            @endif
                            <td>{{ $valorFmt($totais[$i]) }}</td>
                            @if($detalhe)<td>{{ $detalhe($balde) ?? '-' }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</figure>
