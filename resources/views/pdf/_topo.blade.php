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
            @if ($marcaCliente && ! $marcaCliente['logo'])
                {{-- Sem logo, o nome (até 2 linhas) e o contato embaixo: na Peça Jurídica, a OAB. --}}
                <td class="marca" style="width: {{ $continuacao ? 280 : 320 }}px">
                    <div style="{{ $continuacao ? 'font-size: 13px; line-height: 16px; padding-right: 2px' : (mb_strlen($marcaCliente['nome']) > 24 ? 'font-size: 16px; line-height: 20px' : 'font-size: 20px; line-height: 24px; margin-top: -4px') }}">{{ $marcaCliente['nome'] }}</div>
                    @if (! $continuacao && filled($marcaCliente['contato']))
                        <div class="apoio" style="font-weight: 400">{{ $marcaCliente['contato'] }}</div>
                    @endif
                </td>
            @else
            <td class="marca">
                @if ($marcaCliente)
                    <img src="{{ $marcaCliente['logo'] ?? $logoOficial }}" alt="{{ $marcaCliente['nome'] ?? 'OficialData' }}"
                         style="height: {{ $altura }}px; max-width: 192px; margin-top: {{ $continuacao ? -6 : -9 }}px">
                @else
                    <img src="{{ $logoOficial }}" alt="OficialData" style="height: {{ $altura }}px; max-width: 192px; margin-top: {{ $continuacao ? -6 : -9 }}px">
                @endif
            </td>
            @endif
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
