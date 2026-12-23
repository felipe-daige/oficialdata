<div class="rodape apoio" style="padding-top: {{ $marcaCliente ? 8 : 16 }}px">
    <table>
        <tr>
            <td style="width: 216px">{{ $pagina['rodape'] ?? 'Emitido em '.$emitidoEm->format('d/m/Y \à\s H:i') }}</td>
            @if ($marcaCliente)
                <td style="text-align: center">
                    Gerado por <img src="{{ $logoOficial }}" alt="OficialData" style="height: 24px; vertical-align: middle; margin-left: 4px">
                </td>
            @endif
            <td style="text-align: right">Página {{ $paginaAtual }} de {{ $totalPaginas }}</td>
        </tr>
    </table>
</div>
