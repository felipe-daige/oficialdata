<table style="width:100%;border-collapse:collapse;">
    <tr>
        @foreach($itens as $kpi)
            <td style="padding:6px 10px;vertical-align:top;{{ $loop->last ? '' : 'border-right:1px solid #e5e7eb;' }}">
                <div style="font-size:9pt;color:#475569;text-transform: none;letter-spacing: 0;margin-bottom:3px;">{{ $kpi['label'] }}</div>
                <div style="font-size:{{ ($compacto ?? false) ? '11pt' : '13pt' }};font-weight:bold;color:#111827;">{{ $kpi['valor'] }}</div>
            </td>
        @endforeach
    </tr>
</table>
