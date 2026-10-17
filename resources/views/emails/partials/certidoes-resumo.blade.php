{{-- Identidade, desfecho e próxima ação. Tabelas e estilos inline para clientes de e-mail. --}}
@foreach ($itens as $item)
@php
    $cor = match ($item['tom'] ?? 'neutro') {
        'sucesso' => '#047857',
        'atencao' => '#b45309',
        'prevista' => '#173e6b',
        default => '#475569',
    };
@endphp
<table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="table-layout: fixed; margin: 0 0 12px; border: 1px solid #d3d9e2; border-radius: 8px; border-collapse: separate; background-color: #ffffff;">
<tr><td style="padding: 16px 18px; border-left: 3px solid {{ $cor }}; border-radius: 7px; overflow-wrap: anywhere; word-break: break-word;">
<div style="font-size: 14px; font-weight: 600; line-height: 1.5; color: {{ $cor }};">{{ $item['rotulo'] }}</div>
<div style="margin-top: 5px; font-size: 16px; font-weight: 700; line-height: 1.5; color: #0f172a;">
@if (!empty($item['url']))
<a href="{{ $item['url'] }}" style="color: #0f172a; text-decoration: underline;">{{ $item['titulo'] }}</a>
@else
{{ $item['titulo'] }}
@endif
</div>
@if (!empty($item['descricao']))
<div style="margin-top: 7px; font-size: 14px; font-weight: 400; line-height: 1.6; color: #475569;">{{ $item['descricao'] }}</div>
@endif
</td></tr>
</table>
@endforeach
