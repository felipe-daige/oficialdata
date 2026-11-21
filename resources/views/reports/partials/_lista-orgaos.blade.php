{{-- Lista canônica de órgãos em PDF: marca, serviço/recortes e preço ou estado comercial. --}}
@once
    @push('estilos')
        <style>
            .pdf-lista-orgaos { width:100%; border-collapse:collapse; }
            .pdf-lista-orgaos tr { page-break-inside:avoid; }
            .pdf-lista-orgaos td { padding:5px 0; vertical-align:middle; border-bottom:0.5pt solid #e2e6ec; }
            .pdf-lista-orgaos .marca { text-align:left; }
            .pdf-lista-orgaos .marca img { width:24px; height:24px; }
            .pdf-lista-orgaos .inicial { display:inline-block; width:24px; height:24px; line-height:24px;
                border-radius:4px; background:#eef2f7; color:#46576e; font-size:9pt;
                font-family:'InterSemi','Inter',sans-serif; }
            .pdf-lista-orgaos .corpo { padding-left:8px; padding-right:8px; }
            .pdf-lista-orgaos .nome { font-family:'InterSemi','Inter',sans-serif; font-size:10.5pt; line-height:1.35; color:#0f1a29; }
            .pdf-lista-orgaos .descricao { font-size:9pt; line-height:1.4; color:#475569; margin-top:1px; }
            .pdf-lista-orgaos .referencia { text-align:right; font-size:9pt; color:#475569; }
            .pdf-lista-orgaos .valor { white-space:nowrap; }
        </style>
    @endpush
@endonce
<table class="pdf-lista-orgaos">
    @foreach($itens as $item)
        <tr>
            {{-- Largura na célula: dompdf não respeita colgroup neste layout. --}}
            <td class="marca" width="28">
                @if($item['logo'])
                    <img src="{{ $item['logo'] }}" alt="">
                @else
                    <span class="inicial">{{ mb_substr($item['orgao'], 0, 2) }}</span>
                @endif
            </td>
            <td class="corpo">
                <div class="nome">{{ $item['nome'] }}</div>
                @foreach($item['descricoes'] as $descricao)
                    <div class="descricao">{{ $descricao }}</div>
                @endforeach
            </td>
            <td class="referencia" width="112">
                <div class="valor">{{ $item['referencia'] }}</div>
                @if(!empty($item['nota']))
                    <div class="descricao">{{ $item['nota'] }}</div>
                @endif
            </td>
        </tr>
    @endforeach
</table>
