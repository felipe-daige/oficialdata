@php
    $continuacao = $paginaAtual > 1;
    $altura = $continuacao ? 32 : 44;
    if ($marcaCliente && $marcaCliente['logo']) {
        $altura = min($altura, 192 * $marcaCliente['altura'] / $marcaCliente['largura']);
    }
@endphp
<div class="topo{{ $continuacao ? ' continuacao' : '' }}">
    <table>
        <tr>
            <td>
                <span class="titulo">{{ $titulo }}</span>@if ($continuacao)<span class="numero mono">Nº {{ $numero }}</span>@endif
                @unless ($continuacao)
                    <div class="numero mono">Nº {{ $numero }}</div>
                @endunless
            </td>
            <td class="marca">
                @if ($marcaCliente && ! $marcaCliente['logo'])
                    {{ $marcaCliente['nome'] }}
                @else
                    <img src="{{ $marcaCliente['logo'] ?? $logoOficial }}" alt="{{ $marcaCliente['nome'] ?? 'OficialData' }}"
                         style="height: {{ $altura }}px; max-width: 192px; margin-top: {{ $continuacao ? -6 : -9 }}px">
                @endif
            </td>
        </tr>
    </table>
</div>
@if ($continuacao && filled($lembrete ?? null))
    <div class="lembrete apoio">
        @if (is_array($lembrete))
            @foreach ($lembrete as $rotuloLembrete => $valorLembrete)<span style="display: inline-block; margin-right: 24px">{{ $rotuloLembrete }}: <strong style="color: #0e1a2b">{{ $valorLembrete }}</strong></span>@endforeach
        @else
            {{ $lembrete }}
        @endif
    </div>
@endif
