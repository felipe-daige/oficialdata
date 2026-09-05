{{-- Capa do relatório do lote. Espera $compraLabel, $lote, $resumo, $gerado_em, $emitente. --}}
<div class="secao">
    <div class="secao-body" style="padding: 10px 12px;">
        <div style="font-size:16px; font-weight:bold; color:#111827; line-height:1.2;">Relatório de Consulta Fiscal</div>
        <div style="font-size:10px; color:#6b7280; margin-top:1px;">{{ $compraLabel }}</div>
        <div style="font-size:9px; color:#374151; margin-top:6px;">Emitido por <strong>{{ $emitente }}</strong></div>

        <table class="lote-kv" style="margin-top:8px;">
            <tr>
                {{-- "Compra", não "Plano": à la carte (advocacia/imobiliária) não tem plano —
                     $compraLabel já resolve pro nome do plano OU pra lista de fontes compradas. --}}
                <td class="k">Compra</td><td class="v">{{ $compraLabel }}</td>
                <td class="k">Lote</td><td class="v mono">#{{ $lote->id }}</td>
                <td class="k">Emitido em</td><td class="v">{{ $gerado_em }}</td>
                <td class="k">Documentos</td><td class="v">{{ $resumo['total'] ?? 0 }}</td>
            </tr>
            @isset($preset)
                <tr><td class="k">Modelo</td><td class="v" colspan="7">{{ $preset->label }}</td></tr>
            @endisset
        </table>

        {{-- O rollup consultados/regulares/pendência/indeterminado/em emissão/sem fontes já
             aparece em "Regularidade das consultas" (barra + %) no Resumo Operacional — repetir
             aqui em caixinha era o mesmo número 2x, um deles sem percentual. --}}
        <div class="small muted" style="margin-top:10px;">Documento gerado por OficialData — uso restrito.</div>
    </div>
</div>
