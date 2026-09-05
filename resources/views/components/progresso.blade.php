@props([
    /* 0..100, ou null para o modo indeterminado (percentual desconhecido) */
    'valor' => null,
    'rotulo' => '',
])
{{--
    Barra de progresso de tarefa longa: consulta em fila, emissão de certidão, importação de
    planilha, varredura de fontes.

    Determinada quando o percentual existe de verdade; indeterminada quando não existe. Fingir
    uma barra que anda sozinha até 90% e trava é pior que assumir a incerteza no formato do
    movimento — a pessoa aprende em dois usos que o número mente.

    `transform: scaleX` e não `width`: estas barras atualizam por polling de segundo em segundo,
    e animar largura reflui a página inteira a cada tique.

    Uso:
        <x-progresso :valor="$percentual" rotulo="Consultando 8 de 12 fontes" id="barra-consulta" />

    Pelo JS:  window.Motion.barra(document.getElementById('barra-consulta'), 0.62);
              window.Motion.barra(el, null);   // volta ao indeterminado
--}}
@php
    $indeterminado = $valor === null;
    $fracao = $indeterminado ? 0 : max(0, min(100, (float) $valor)) / 100;
@endphp
<div {{ $attributes->merge(['class' => 'space-y-1.5']) }}>
    @if ($rotulo !== '')
        <div class="flex items-center justify-between text-xs text-gray-600">
            <span>{{ $rotulo }}</span>
            @unless ($indeterminado)
                <span class="tabular-nums font-medium">{{ round($fracao * 100) }}%</span>
            @endunless
        </div>
    @endif

    <div class="motion-barra"
         @if ($indeterminado) data-motion-indeterminado="1" @endif
         role="progressbar"
         aria-valuemin="0"
         aria-valuemax="100"
         @unless ($indeterminado) aria-valuenow="{{ round($fracao * 100) }}" @endunless
         @if ($rotulo !== '') aria-label="{{ $rotulo }}" @endif>
        <span class="motion-barra__preenchimento" style="--motion-progresso: {{ $fracao }}"></span>
    </div>
</div>
