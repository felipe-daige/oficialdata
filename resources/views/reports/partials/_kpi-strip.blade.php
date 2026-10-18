@php
    // Até três indicadores por linha: valores em reais e rótulos extensos precisam de largura.
    $linhasIndicadores = array_chunk(array_values($itens), 3);
@endphp
<table style="width:100%;border-collapse:collapse;table-layout:fixed;">
    @foreach($linhasIndicadores as $linhaIndicadores)
    <tr>
        @foreach($linhaIndicadores as $kpi)
            <td style="width:33.33%;padding:8px 10px;vertical-align:top;word-wrap:break-word;{{ $loop->last ? '' : 'border-right:1px solid #e5e7eb;' }}">
                <div style="font-size:9pt;color:#475569;text-transform: none;letter-spacing: 0;margin-bottom:3px;">{{ $kpi['label'] }}</div>
                <div style="font-size:{{ ($compacto ?? false) ? '11pt' : '13pt' }};font-weight:bold;color:#111827;">{{ $kpi['valor'] }}</div>
            </td>
        @endforeach
    </tr>
    @endforeach
</table>
