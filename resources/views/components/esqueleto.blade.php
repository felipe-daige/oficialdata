@props([
    /* forma: texto | tabela | cards | grafico | detalhe — o desenho do que vai chegar */
    'forma' => 'texto',
    /* quantas repetições da unidade da forma */
    'linhas' => 4,
])
{{--
    Esqueleto de bloco. Preenche o lugar de um conteúdo que ainda está em trânsito.

    Existe porque o esqueleto do `spa.js` desenha a PÁGINA inteira, e nem todo carregamento é
    navegação: gráfico do painel, tabela que pagina por XHR, aba que só busca quando é aberta.

    A forma tem que parecer o que vai chegar. Esqueleto genérico (três barras cinza para tudo)
    faz a tela saltar quando o conteúdo real assume, e o salto é justamente o que ele deveria
    evitar. Errar a forma custa mais que não ter esqueleto nenhum.

    Uso:
        <x-esqueleto forma="tabela" :linhas="6" />
        <x-esqueleto forma="grafico" />

    Quem substitui: o JS da tela troca o conteúdo e marca o container com
    `data-motion-estado="pronto"` — a saída é crossfade com blur, definida em `motion.css`.
--}}
<div {{ $attributes->merge(['class' => 'space-y-3']) }} aria-hidden="true" data-esqueleto="{{ $forma }}">
    @if ($forma === 'grafico')
        <span class="esqueleto esqueleto--titulo" style="--motion-indice: 0" data-motion-indice></span>
        <span class="esqueleto esqueleto--grafico" style="--motion-indice: 1" data-motion-indice></span>

    @elseif ($forma === 'cards')
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            @for ($i = 0; $i < $linhas; $i++)
                <span class="esqueleto esqueleto--tile" style="--motion-indice: {{ $i }}" data-motion-indice></span>
            @endfor
        </div>

    @elseif ($forma === 'tabela')
        <div class="flex gap-2">
            @for ($i = 0; $i < 4; $i++)
                <span class="esqueleto esqueleto--pilula" style="--motion-indice: {{ $i }}" data-motion-indice></span>
            @endfor
        </div>
        @for ($i = 0; $i < $linhas; $i++)
            {{-- Larguras alternadas: coluna de barras cinza com a borda direita reta lê como
                 caixa vazia, não como linha de tabela. --}}
            <div class="flex items-center gap-3" style="--motion-indice: {{ $i + 1 }}">
                <span class="esqueleto esqueleto--avatar" data-motion-indice></span>
                <span class="esqueleto esqueleto--texto flex-1" style="max-width: {{ [72, 58, 66, 51, 63][$i % 5] }}%" data-motion-indice></span>
                <span class="esqueleto esqueleto--pilula" data-motion-indice></span>
            </div>
        @endfor

    @elseif ($forma === 'detalhe')
        <span class="esqueleto esqueleto--titulo" data-motion-indice style="--motion-indice: 0"></span>
        <div class="grid lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 space-y-2">
                @for ($i = 0; $i < $linhas; $i++)
                    <span class="esqueleto esqueleto--linha" style="--motion-indice: {{ $i + 1 }}" data-motion-indice></span>
                @endfor
            </div>
            <div class="space-y-2">
                <span class="esqueleto esqueleto--tile" style="--motion-indice: 1" data-motion-indice></span>
                <span class="esqueleto esqueleto--tile" style="--motion-indice: 2" data-motion-indice></span>
            </div>
        </div>

    @else
        @for ($i = 0; $i < $linhas; $i++)
            <span class="esqueleto esqueleto--texto block" style="--motion-indice: {{ $i }}" data-motion-indice></span>
        @endfor
    @endif
</div>
