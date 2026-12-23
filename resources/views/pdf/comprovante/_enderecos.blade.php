@php
    $de = min(array_filter(array_column($enderecos, 'inicio')) ?: [0]);
    $ate = max(array_column($enderecos, 'fim'));
    $periodo = max(1, $ate - $de + 1);
@endphp
@include('pdf._secao', ['icone' => 'alfinete', 'titulo' => 'Endereços'])
<table class="lista">
    <thead>
        <tr>
            <th style="width: 28px">Nº</th>
            <th>Endereço</th>
            @if ($de)
                <th style="width: 200px">Período de {{ $de }} a {{ $ate }}</th>
            @endif
        </tr>
    </thead>
    @foreach ($enderecos as $endereco)
        <tr>
            <td class="ordem">{{ $loop->iteration }}</td>
            <td>{{ $endereco['endereco'] }}
                <div class="apoio">{{ $endereco['nota'] }}</div>
            </td>
            @if ($de)
                <td>
                    @if ($endereco['inicio'])
                        <div class="barra"><div style="margin-left: {{ 100 * ($endereco['inicio'] - $de) / $periodo }}%; width: {{ 100 * ($endereco['fim'] - $endereco['inicio'] + 1) / $periodo }}%"></div></div>
                        <div class="apoio" style="margin-top: 4px">
                            @if ($endereco['inicio'] === $endereco['fim'])
                                Visto em {{ $endereco['inicio'] }}
                            @else
                                De {{ $endereco['inicio'] }} a {{ $endereco['fim'] }}
                            @endif
                        </div>
                    @endif
                </td>
            @endif
        </tr>
    @endforeach
</table>
